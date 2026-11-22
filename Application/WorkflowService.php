<?php

namespace App\Services\Cartable\Application;

use App\Services\Cartable\Domain\Actor;
use App\Services\Cartable\Domain\CartableException;
use App\Services\Cartable\Domain\Workflow;
use App\Services\Cartable\Infrastructure\Models\Letter;
use App\Services\Cartable\Infrastructure\Models\LetterStep;
use App\Services\Cartable\Infrastructure\Models\Organization;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** گردش مراحل نامه: تایید/رد، بازگشت، و افزودن/ویرایش/حذف مرحله‌ی دستی */
class WorkflowService
{
    public function __construct(
        private readonly LetterService $letters,
        private readonly DirectoryService $directory,
    ) {}

    /** تایید یا رد مرحله‌ی جاری فقط توسط مسئول همان مرحله؛ ردیف مرحله قفل می‌شود تا دو تایید هم‌زمان ثبت نشود */
    public function process(Actor $actor, int $letterId, int $action, ?string $description): Letter
    {
        $letter = $this->letters->findInBranch($actor, $letterId, ['category', 'currentStep.categoryStep']);

        if ($letter->category?->is_executable) {
            throw CartableException::invalid('cartable.workflow.executable');
        }

        $step = $letter->currentStep ?? throw CartableException::invalid('cartable.workflow.no_active_step');
        $this->assertOpen($letter, $step);

        // مرحله‌ی دستی بدون مسئول را اولین پردازش‌کننده برمی‌دارد (رفتار airplus)
        if ($step->manual && $step->approved_by === null) {
            $step->approved_by = $actor->id;
        }

        if (! $this->isResponsible($actor, $step)) {
            throw CartableException::forbidden('cartable.workflow.not_responsible');
        }

        $letter->getConnection()->transaction(function () use ($actor, $letter, $step, $action, $description) {
            $locked = LetterStep::query()->lockForUpdate()->find($step->id);
            if ($locked->status !== Workflow::ACTIVE) {
                throw CartableException::invalid('cartable.workflow.already_processed');
            }

            $locked->update([
                'status' => $action === Workflow::REJECT ? Workflow::REJECTED : Workflow::DONE,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'ip' => getIp(),
                'browser' => Str::limit((string) getBrowser(), 490, ''),
            ] + ($description !== null && $description !== '' ? ['description' => $description] : []));

            if ($action === Workflow::REJECT) {
                $letter->update(['status' => Workflow::REJECTED]);

                return;
            }

            // مرحله‌ی بعد = اولین شماره‌ی بزرگ‌تر (نه دقیقاً +۱، تا حذف یک مرحله گردش را قفل نکند)
            $next = LetterStep::query()->where('letter_id', $letter->id)->where('step', '>', $locked->step)->orderBy('step')->orderBy('id')->first();

            $letter->update($next
                ? ['current_step_id' => $next->id, 'status' => Workflow::ACTIVE]
                : ['status' => Workflow::DONE]);
        });

        return $letter->fresh(LetterService::WITH);
    }

    /** بازگشت به یک مرحله‌ی قبلی (توسط مسئول مرحله‌ی جاری یا نویسنده)؛ مراحل بین مقصد و جاری دوباره باز می‌شوند */
    public function returnTo(Actor $actor, int $letterId, int $target, ?string $description): Letter
    {
        $letter = $this->letters->findInBranch($actor, $letterId, ['currentStep.categoryStep']);
        $current = $letter->currentStep ?? throw CartableException::invalid('cartable.workflow.no_active_step');

        if ($letter->requester_id !== $actor->id && ! $this->isResponsible($actor, $current)) {
            throw CartableException::forbidden('cartable.workflow.not_responsible');
        }

        if (! Workflow::canReturnTo($target, $current->step, $letter->status)) {
            throw CartableException::invalid('cartable.workflow.invalid_target');
        }

        $targetStep = LetterStep::query()->where('letter_id', $letter->id)->where('step', $target)->orderBy('id')->first()
            ?? throw CartableException::notFound('cartable.workflow.target_not_found');

        $letter->getConnection()->transaction(function () use ($letter, $current, $targetStep, $description) {
            $reopen = LetterStep::query()->where('letter_id', $letter->id)->whereBetween('step', [$targetStep->step, $current->step]);

            // مسئولِ مرحله‌ی دستی در approved_by است؛ فقط در مراحل خودکار پاک می‌شود (airplus آن را هم پاک می‌کرد)
            (clone $reopen)->update(['status' => Workflow::ACTIVE, 'approved_at' => null]);
            (clone $reopen)->where('manual', false)->update(['approved_by' => null]);

            if ($description !== null && $description !== '') {
                $targetStep->update(['description' => $description]);
            }

            $letter->update(['current_step_id' => $targetStep->id, 'status' => Workflow::ACTIVE]);
        });

        return $letter->fresh(LetterService::WITH);
    }

    // ---------------------------------------------------------------- مراحل نامه

    public function steps(Actor $actor, ?int $letterId, int $start, int $length): LengthAwarePaginator
    {
        $query = LetterStep::query()
            ->with(['categoryStep', 'letter'])
            ->whereHas('letter', fn (Builder $l) => $l->where('branch', $actor->branch)->visibleTo($actor))
            ->when($letterId, fn (Builder $q) => $q->where('letter_id', $letterId)->orderBy('step'), fn (Builder $q) => $q->orderByDesc('id'));

        return DirectoryService::paginate($query, $start, $length);
    }

    public function step(Actor $actor, int $id): LetterStep
    {
        $step = LetterStep::query()->with(['categoryStep', 'letter'])->find($id);

        if (! $step || ! $step->letter || $step->letter->branch !== $actor->branch) {
            throw CartableException::notFound('cartable.step.not_found');
        }

        $this->letters->assertVisible($actor, $step->letter);

        return $step;
    }

    /** درج مرحله‌ی دستی بعد از مرحله‌ی جاری (پیش‌فرض: بلافاصله بعد از آن)؛ مراحل بعدی یک شماره جلو می‌روند */
    public function addStep(Actor $actor, array $data): LetterStep
    {
        $letter = $this->letters->findInBranch($actor, (int) $data['letter_id'], ['category', 'currentStep.categoryStep']);
        $this->assertManageable($actor, $letter);

        $current = $letter->currentStep;
        $position = isset($data['step']) ? (int) $data['step'] : ($current ? $current->step + 1 : 1);
        if ($current && $position <= $current->step) {
            throw CartableException::invalid('cartable.step.position_passed');
        }

        $this->directory->assertReceiver($actor, 'operator', (int) $data['approved_by']);

        $categoryStepId = null;
        if (! empty($data['category_step_id'])) {
            $categoryStepId = $letter->category?->steps()->whereKey($data['category_step_id'])->value('id')
                ?? throw CartableException::invalid('cartable.category_step.not_found');
        }

        $step = $letter->getConnection()->transaction(function () use ($letter, $position, $data, $categoryStepId) {
            LetterStep::query()->where('letter_id', $letter->id)->where('step', '>=', $position)->increment('step');

            return $letter->steps()->create([
                'category_step_id' => $categoryStepId,
                'step' => $position,
                'description' => $data['description'] ?? null,
                'manual' => true,
                'approved_by' => (int) $data['approved_by'],
                'status' => Workflow::ACTIVE,
            ]);
        });

        return $step->setRelation('letter', $letter);
    }

    /** فقط توضیح و (برای مرحله‌ی دستی) مسئول مرحله، و فقط پیش از پردازش؛ وضعیت فقط از process/return_to عوض می‌شود */
    public function updateStep(Actor $actor, int $id, array $data): LetterStep
    {
        $step = $this->step($actor, $id);
        $this->assertManageable($actor, $step->letter->load('currentStep.categoryStep'));

        if ($step->status !== Workflow::ACTIVE || $step->approved_at !== null) {
            throw CartableException::invalid('cartable.step.not_editable');
        }

        $changes = array_intersect_key($data, array_flip(['description']));
        if ($step->manual && isset($data['approved_by'])) {
            $this->directory->assertReceiver($actor, 'operator', (int) $data['approved_by']);
            $changes['approved_by'] = (int) $data['approved_by'];
        }

        $step->update($changes);

        return $step;
    }

    /** حذف فقط مرحله‌ای که هنوز نرسیده (نه مرحله‌ی جاری و نه پردازش‌شده) */
    public function deleteStep(Actor $actor, int $id): LetterStep
    {
        $step = $this->step($actor, $id);
        $letter = $step->letter->load('currentStep.categoryStep');
        $this->assertManageable($actor, $letter);

        if ($step->id === $letter->current_step_id || $step->approved_at !== null || ($letter->currentStep && $step->step < $letter->currentStep->step)) {
            throw CartableException::invalid('cartable.step.not_deletable');
        }

        $step->delete();

        return $step;
    }

    // ---------------------------------------------------------------- کمکی

    private function isResponsible(Actor $actor, LetterStep $step): bool
    {
        [$type, $id] = $step->receiver();
        $owner = $type === 'organization' && $id ? Organization::withTrashed()->whereKey($id)->value('operator_id') : null;

        return Workflow::isResponsible($actor, $type, $id, $owner !== null ? (int) $owner : null);
    }

    private function assertOpen(Letter $letter, LetterStep $step): void
    {
        if ($letter->status === Workflow::REJECTED || $step->status === Workflow::REJECTED) {
            throw CartableException::invalid('cartable.workflow.rejected');
        }
        if ($letter->status === Workflow::DONE || $step->status !== Workflow::ACTIVE) {
            throw CartableException::invalid('cartable.workflow.already_processed');
        }
    }

    /** تغییر مراحل: نامه‌ی در جریان و غیراجرایی، توسط نویسنده یا مسئول مرحله‌ی جاری */
    private function assertManageable(Actor $actor, Letter $letter): void
    {
        if ($letter->status !== Workflow::ACTIVE || $letter->category?->is_executable) {
            throw CartableException::invalid('cartable.letter.not_editable');
        }

        if ($letter->requester_id !== $actor->id && ! ($letter->currentStep && $this->isResponsible($actor, $letter->currentStep))) {
            throw CartableException::forbidden('cartable.workflow.not_responsible');
        }
    }
}
