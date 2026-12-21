<?php

namespace App\Services\Notify;

use App\Models\Official\Operators\Operator;

/** قانون دسترسی: اپراتور فعال و عضو شعبه (یا ادمینِ عضو شعبه‌ی مرکزی). */
class OperatorAccess
{
    public const HEAD_OFFICE = 1;

    public function find(int $operatorId, int $tenant): ?Operator
    {
        return Operator::query()
            ->whereKey($operatorId)
            ->where('status', 1)
            ->where(fn ($query) => $query
                ->whereHas('branches', fn ($q) => $q->where('branch', $tenant))
                ->orWhere(fn ($q) => $q->where('is_admin', 1)->whereHas('branches', fn ($b) => $b->where('branch', self::HEAD_OFFICE))))
            ->first();
    }

    /** مدیر فنی: ادمین فعال با دامنه‌ی شعبه‌ی مرکزی */
    public function isManager(int $operatorId, int $tenant): bool
    {
        return $tenant === self::HEAD_OFFICE
            && Operator::query()->whereKey($operatorId)->where('status', 1)->where('is_admin', 1)->exists();
    }
}
