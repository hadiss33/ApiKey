<?php

namespace App\Services\Cartable\Application;

use App\Models\Media;
use App\Services\Cartable\Domain\Actor;
use App\Services\Cartable\Domain\CartableException;
use App\Services\Cartable\Domain\Workflow;
use App\Services\Cartable\Infrastructure\Models\CarbonCopy;
use App\Services\Cartable\Infrastructure\Models\Letter;
use App\Services\Cartable\Infrastructure\Models\SpamBlock;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** ثبت، ویرایش، حذف و نمایش نامه؛ پیوست‌ها در جدول عمومی media روی دیسک storage-2 */
class LetterService
{
    public const DISK = 'storage-2';

    /** رابطه‌هایی که خروجی نامه لازم دارد (یک کوئری برای هر رابطه، نه برای هر نامه) */
    public const WITH = ['category', 'origin', 'destination', 'steps.categoryStep', 'currentStep.categoryStep', 'ccs', 'feedback', 'attachments'];

    public function __construct(private readonly DirectoryService $directory) {}

    public function list(Actor $actor, ?int $type, int $start, int $length): LengthAwarePaginator
    {
        $query = Letter::query()
            ->with(self::WITH)
            ->where('branch', $actor->branch)
            ->where('status', Workflow::statusForListType($type))
            ->visibleTo($actor)
            ->whereDoesntHave('spamBlocks')
            ->orderByDesc('id');

        return DirectoryService::paginate($query, $start, $length);
    }

    /** نمایش نامه برای کسی که در آن نقش دارد؛ اولین بازدید گیرنده‌ی رونوشت ثبت می‌شود */
    public function show(Actor $actor, int $id): Letter
    {
        $letter = $this->findInBranch($actor, $id, self::WITH);
        $this->assertVisible($actor, $letter);

        $seen = CarbonCopy::query()
            ->where('letter_id', $letter->id)
            ->where('receiver_type', $actor->type)
            ->where('receiver_id', $actor->id)
            ->whereNull('seen_at')
            ->update(['seen_at' => now(), 'ip' => getIp(), 'browser' => Str::limit((string) getBrowser(), 490, '')]);

        return $seen ? $letter->load('ccs') : $letter;
    }

    /** @param  UploadedFile[]  $files */
    public function create(Actor $actor, array $data, array $files = []): Letter
    {
        $category = $this->directory->category($actor, (int) $data['category_id']);
        $originId = isset($data['origin_id']) ? $this->directory->organization($actor, (int) $data['origin_id'])->id : null;
        [$destinationId, $destinationUrl] = $this->destination($actor, $data['destination_id'] ?? null);

        if ($originId && $destinationId && SpamBlock::isActive($originId, $destinationId)) {
            throw CartableException::invalid('cartable.letter.blocked');
        }

        $categorySteps = $category->is_executable ? collect() : $category->steps()->get();
        if (! $category->is_executable && $categorySteps->isEmpty()) {
            throw CartableException::invalid('cartable.category.no_steps');
        }

        $ccs = $this->carbonCopies($actor, $data['ccs'] ?? []);

        $letter = (new Letter)->getConnection()->transaction(function () use ($actor, $data, $category, $categorySteps, $originId, $destinationId, $destinationUrl, $ccs) {
            $letter = Letter::create([
                'branch' => $actor->branch,
                'subject' => $data['subject'],
                'body' => $data['body'],
                'requester_id' => $actor->id,
                'category_id' => $category->id,
                'origin_id' => $originId,
                'destination_id' => $destinationId,
                'destination_url' => $destinationUrl,
                'status' => $category->is_executable ? Workflow::DONE : Workflow::ACTIVE,
                'ip' => getIp(),
                'browser' => Str::limit((string) getBrowser(), 490, ''),
            ]);

            // نامه‌ی اجرایی: یک مرحله‌ی بسته‌شده‌ی فقط‌نمایشی؛ بقیه: کپی مراحل دسته با شماره‌گذاری پیوسته از ۱
            $steps = $category->is_executable
                ? [['step' => 1, 'status' => Workflow::DONE]]
                : $categorySteps->values()->map(fn ($s, $i) => ['category_step_id' => $s->id, 'step' => $i + 1, 'description' => $s->title_step])->all();

            $first = null;
            foreach ($steps as $row) {
                $created = $letter->steps()->create($row);
                $first ??= $created;
            }

            $letter->update(['current_step_id' => $first->id]);

            if ($ccs !== []) {
                $letter->ccs()->createMany($ccs);
            }

            return $letter;
        });

        // بعد از commit تا شکست تراکنش فایل یتیم روی دیسک نگذارد
        $this->storeAttachments($actor, $letter, $files);

        return $letter->load(self::WITH);
    }

    /** فقط نویسنده و فقط تا وقتی نامه در جریان است؛ دسته و وضعیت از اینجا عوض نمی‌شوند (گردش کار جداست) */
    public function update(Actor $actor, int $id, array $data, array $files = []): Letter
    {
        $letter = $this->findInBranch($actor, $id);

        if ($letter->requester_id !== $actor->id) {
            throw CartableException::forbidden('cartable.letter.requester_only');
        }
        if ($letter->status !== Workflow::ACTIVE) {
            throw CartableException::invalid('cartable.letter.not_editable');
        }

        $changes = array_intersect_key($data, array_flip(['subject', 'body']));
        if (array_key_exists('destination_id', $data)) {
            [$changes['destination_id'], $changes['destination_url']] = $this->destination($actor, $data['destination_id']);
        }

        $ccs = array_key_exists('ccs', $data) ? $this->carbonCopies($actor, $data['ccs'] ?? []) : null;

        $letter->getConnection()->transaction(function () use ($letter, $changes, $ccs) {
            if ($changes !== []) {
                $letter->update($changes + ['ip' => getIp(), 'browser' => Str::limit((string) getBrowser(), 490, '')]);
            }

            if ($ccs !== null) {
                $letter->ccs()->delete();
                $letter->ccs()->createMany($ccs);
            }
        });

        $this->removeAttachments($letter, $data['remove_files'] ?? []);
        $this->storeAttachments($actor, $letter, $files);

        return $letter->load(self::WITH);
    }

    public function delete(Actor $actor, int $id): Letter
    {
        $letter = $this->findInBranch($actor, $id, self::WITH);

        if ($letter->requester_id !== $actor->id) {
            throw CartableException::forbidden('cartable.letter.requester_only');
        }

        $letter->delete();

        return $letter;
    }

    public function findInBranch(Actor $actor, int $id, array $with = []): Letter
    {
        return Letter::query()->with($with)->where('branch', $actor->branch)->find($id)
            ?? throw CartableException::notFound('cartable.letter.not_found');
    }

    public function assertVisible(Actor $actor, Letter $letter): void
    {
        if (! Letter::query()->whereKey($letter->id)->visibleTo($actor)->exists()) {
            throw CartableException::forbidden('cartable.letter.no_access');
        }
    }

    /** @return array{0: ?int, 1: ?string} مقصد عددی = سازمان همین شعبه؛ غیرعددی = آدرس/متن آزاد */
    private function destination(Actor $actor, mixed $input): array
    {
        if ($input === null || $input === '') {
            return [null, null];
        }

        return is_numeric($input)
            ? [$this->directory->organization($actor, (int) $input)->id, null]
            : [null, (string) $input];
    }

    private function carbonCopies(Actor $actor, array $ccs): array
    {
        $rows = [];
        foreach ($ccs as $cc) {
            $type = $cc['receiver_type'] ?? 'operator';
            $this->directory->assertReceiver($actor, $type, (int) $cc['receiver_id']);
            $rows[] = ['receiver_type' => $type, 'receiver_id' => (int) $cc['receiver_id'], 'type' => $cc['type'] ?? null, 'title' => $cc['title'] ?? null];
        }

        return $rows;
    }

    /** @param  UploadedFile[]  $files */
    private function storeAttachments(Actor $actor, Letter $letter, array $files): void
    {
        foreach ($files as $file) {
            $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->extension());
            $path = Storage::disk(self::DISK)->putFileAs(
                'uploads/' . $actor->branch . '/cartable/' . now()->format('Y/m'),
                $file,
                Str::uuid() . '.' . $extension,
            );

            if ($path === false) {
                throw new RuntimeException('Cartable: attachment upload failed');
            }

            Media::create([
                'name' => Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 250, ''),
                'type' => 'default',
                'path' => $path,
                'size' => $file->getSize(),
                'extension' => $extension,
                'branch' => $actor->branch,
                'status' => 1,
                'operator_id' => $actor->id,
                'related_id' => $letter->id,
                'related_category' => Letter::MEDIA_CATEGORY,
            ]);
        }
    }

    private function removeAttachments(Letter $letter, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        foreach ($letter->attachments()->whereIn('id', $ids)->get() as $media) {
            Storage::disk(self::DISK)->delete($media->path);
            $media->delete();
        }
    }
}
