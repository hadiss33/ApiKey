<?php

namespace App\Services\Cartable\Application;

use App\Services\Cartable\Domain\Actor;
use App\Services\Cartable\Domain\CartableException;
use App\Services\Cartable\Domain\Workflow;
use App\Services\Cartable\Infrastructure\Models\Feedback;
use App\Services\Cartable\Infrastructure\Models\SpamBlock;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** امتیاز نویسنده به نامه و بلاک ارسال بین سازمان‌ها (رونوشت بخشی از ثبت/ویرایش نامه است) */
class EngagementService
{
    public function __construct(
        private readonly LetterService $letters,
        private readonly DirectoryService $directory,
    ) {}

    /** فقط نویسنده و فقط بعد از بسته‌شدن نامه (تایید نهایی یا رد)؛ ثبت دوباره امتیاز قبلی را عوض می‌کند */
    public function feedback(Actor $actor, int $letterId, int $score): Feedback
    {
        $letter = $this->letters->findInBranch($actor, $letterId);

        if ($letter->requester_id !== $actor->id) {
            throw CartableException::forbidden('cartable.feedback.requester_only');
        }
        if ($letter->status === Workflow::ACTIVE) {
            throw CartableException::invalid('cartable.feedback.not_finished');
        }

        return Feedback::updateOrCreate(['letter_id' => $letter->id], [
            'operator_id' => $actor->id,
            'score' => $score,
            'ip' => getIp(),
            'browser' => Str::limit((string) getBrowser(), 490, ''),
        ]);
    }

    public function spamBlocks(Actor $actor, ?int $destinationId, ?bool $status, int $start, int $length): LengthAwarePaginator
    {
        $query = SpamBlock::query()
            ->with(['origin', 'destination'])
            ->whereHas('destination', fn (Builder $d) => $d->where('branch', $actor->branch))
            ->when($destinationId, fn (Builder $q) => $q->where('destination_id', $destinationId))
            ->when($status !== null, fn (Builder $q) => $q->where('status', $status))
            ->orderByDesc('id');

        return DirectoryService::paginate($query, $start, $length);
    }

    public function spamBlock(Actor $actor, int $id): SpamBlock
    {
        return SpamBlock::query()
            ->with(['origin', 'destination'])
            ->whereHas('destination', fn (Builder $d) => $d->where('branch', $actor->branch))
            ->find($id)
            ?? throw CartableException::notFound('cartable.spam.not_found');
    }

    public function createSpamBlock(Actor $actor, array $data): SpamBlock
    {
        [$origin, $destination] = $this->pair($actor, (int) $data['origin_id'], (int) $data['destination_id']);

        if (SpamBlock::query()->where('origin_id', $origin)->where('destination_id', $destination)->exists()) {
            throw CartableException::invalid('cartable.spam.duplicate');
        }

        return SpamBlock::create([
            'origin_id' => $origin,
            'destination_id' => $destination,
            'reason' => $data['reason'] ?? null,
            'status' => $data['status'] ?? true,
        ])->load(['origin', 'destination']);
    }

    public function updateSpamBlock(Actor $actor, int $id, array $data): SpamBlock
    {
        $block = $this->spamBlock($actor, $id);
        [$origin, $destination] = $this->pair($actor, (int) ($data['origin_id'] ?? $block->origin_id), (int) ($data['destination_id'] ?? $block->destination_id));

        $duplicate = SpamBlock::query()->where('origin_id', $origin)->where('destination_id', $destination)->whereKeyNot($block->id)->exists();
        if ($duplicate) {
            throw CartableException::invalid('cartable.spam.duplicate');
        }

        $block->update(['origin_id' => $origin, 'destination_id' => $destination] + array_intersect_key($data, array_flip(['reason', 'status'])));

        return $block->load(['origin', 'destination']);
    }

    public function deleteSpamBlock(Actor $actor, int $id): SpamBlock
    {
        $block = $this->spamBlock($actor, $id);
        $block->delete();

        return $block;
    }

    public function toggleSpamBlock(Actor $actor, int $id): SpamBlock
    {
        $block = $this->spamBlock($actor, $id);
        $block->update(['status' => ! $block->status]);

        return $block;
    }

    /** @return array{0: int, 1: int} هر دو سازمان در همین شعبه و متفاوت */
    private function pair(Actor $actor, int $origin, int $destination): array
    {
        if ($origin === $destination) {
            throw CartableException::invalid('cartable.spam.same_organization');
        }

        return [$this->directory->organization($actor, $origin)->id, $this->directory->organization($actor, $destination)->id];
    }
}
