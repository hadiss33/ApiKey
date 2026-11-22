<?php

namespace App\Services\Cartable\Infrastructure;

use App\Models\Office\Office;
use App\Models\Official\Operators\Operator;
use App\Services\Cartable\Infrastructure\Models\Letter;
use App\Services\Cartable\Infrastructure\Models\LetterStep;
use App\Services\Cartable\Infrastructure\Models\Organization;

/**
 * اطلاعات نمایشی اپراتورها، سازمان‌ها و شعبه‌های یک صفحه از نامه‌ها با یک کوئری برای هر نوع.
 * (پروکسی قبلی برای هر فیلد یک کوئری و برای هر سازمان یک درخواست HTTP می‌زد.)
 * شکل اپراتور همان خروجی StaticController::getOperators است که فرانت از قبل می‌شناسد.
 */
final class People
{
    /** @var array<int, array> */
    private array $operators = [];

    /** @var array<int, array> */
    private array $organizations = [];

    /** @var array<int, array> */
    private array $offices = [];

    /** @param  iterable<Letter>  $letters  با steps.categoryStep و ccs بارگذاری‌شده */
    public static function forLetters(iterable $letters): self
    {
        $operatorIds = $organizationIds = $branchIds = [];

        foreach ($letters as $letter) {
            $operatorIds[] = $letter->requester_id;
            $branchIds[] = $letter->branch;
            self::collectSteps($letter->steps, $operatorIds, $organizationIds);

            foreach ($letter->ccs as $cc) {
                $cc->receiver_type === 'organization' ? $organizationIds[] = $cc->receiver_id : $operatorIds[] = $cc->receiver_id;
            }
        }

        return self::load($operatorIds, $organizationIds, $branchIds);
    }

    /** @param  iterable<LetterStep>  $steps  با categoryStep بارگذاری‌شده */
    public static function forSteps(iterable $steps): self
    {
        $operatorIds = $organizationIds = [];
        self::collectSteps($steps, $operatorIds, $organizationIds);

        return self::load($operatorIds, $organizationIds, []);
    }

    private static function collectSteps(iterable $steps, array &$operatorIds, array &$organizationIds): void
    {
        foreach ($steps as $step) {
            $operatorIds[] = $step->approved_by;
            [$type, $id] = $step->receiver();
            $type === 'organization' ? $organizationIds[] = $id : $operatorIds[] = $id;
        }
    }

    private static function load(array $operatorIds, array $organizationIds, array $branchIds): self
    {
        $people = new self;
        $people->loadOperators($operatorIds);
        $people->loadOrganizations($organizationIds);
        $people->loadOffices($branchIds);

        return $people;
    }

    public function operator(?int $id): ?array
    {
        return $id === null ? null : ($this->operators[$id] ?? null);
    }

    public function office(?int $id): ?array
    {
        return $id === null ? null : ($this->offices[$id] ?? null);
    }

    /** گیرنده‌ی مرحله یا رونوشت؛ همکار فقط با شناسه (جدول همکاران در این پنل استفاده نمی‌شود) */
    public function receiver(?string $type, ?int $id): ?array
    {
        return match ($type) {
            'operator' => $this->operator($id),
            'organization' => $id === null ? null : ($this->organizations[$id] ?? null),
            'colleague' => ['id' => $id, 'type' => 'colleague'],
            default => null,
        };
    }

    private function loadOperators(array $ids): void
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return;
        }

        $rows = Operator::query()
            ->whereIn('id', $ids)
            ->get(['id', 'personnel_id', 'sex', 'first_name', 'last_name', 'telegram', 'mobile', 'group', 'avatar', 'position']);

        foreach ($rows as $op) {
            $this->operators[$op->id] = [
                'id' => $op->id,
                'text' => $op->personnel_id . ' - ' . $op->first_name . ' ' . $op->last_name,
                'query' => [
                    'id' => $op->id,
                    'sex' => $op->sex,
                    'first_name' => $op->first_name,
                    'last_name' => $op->last_name,
                    'telegram' => $op->telegram ?? false,
                    'mobile' => $op->mobile ?? false,
                    'group' => $op->group,
                    'avatar' => $op->avatar,
                    'position' => $op->position,
                    'personnel_id' => $op->personnel_id,
                ],
            ];
        }
    }

    private function loadOrganizations(array $ids): void
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return;
        }

        foreach (Organization::withTrashed()->whereIn('id', $ids)->get() as $org) {
            $this->organizations[$org->id] = $org->toApi();
        }
    }

    private function loadOffices(array $ids): void
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return;
        }

        foreach (Office::query()->whereIn('id', $ids)->where('status', 1)->get(['id', 'title_fa', 'logo']) as $office) {
            $this->offices[$office->id] = ['title_fa' => $office->title_fa, 'logo' => $office->logo];
        }
    }
}
