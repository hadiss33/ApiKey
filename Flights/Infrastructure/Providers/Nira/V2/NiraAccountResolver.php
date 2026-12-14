<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use Illuminate\Support\Facades\DB;

/**
 * حساب نیرای یک ایرلاین برای فروش/استعلام: اول حساب خود شعبه، وگرنه حساب مرکزی
 * برای شعبه‌ای که base_online = 1 است (همان قاعده‌ی قبلی).
 */
final class NiraAccountResolver
{
    /** @param bool $activeOnly استعلام بلیت فروخته‌شده حساب غیرفعال را هم می‌پذیرد */
    public function find(string $airline, mixed $branch, bool $activeOnly = true): ?NiraAccount
    {
        $branch = AccountRepository::numericBranch($branch);
        $branch = $branch > 0 ? $branch : 1;

        $row = $this->row($airline, $branch, $activeOnly);
        if ($row === null && $branch !== 1 && (int) DB::table('offices')->where('id', $branch)->value('base_online') === 1) {
            $row = $this->row($airline, 1, $activeOnly);
        }

        return $row === null ? null : NiraAccount::fromModel($row);
    }

    private function row(string $airline, int $branch, bool $activeOnly): ?ApplicationInterface
    {
        return ApplicationInterface::query()
            ->where('type', 'api')->where('service', 'nira')->where('branch', $branch)
            ->when($activeOnly, fn ($query) => $query->where('status', 1))
            ->orderBy('id')
            ->get()
            ->first(fn (ApplicationInterface $row) => AccountRepository::iata($row) === strtoupper($airline));
    }
}
