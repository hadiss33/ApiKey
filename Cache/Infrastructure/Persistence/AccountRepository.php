<?php

namespace App\Services\OTA\Cache\Infrastructure\Persistence;

use App\Models\Office\Office;
use App\Models\Official\Panel\ApplicationInterface;
use Illuminate\Support\Collection;

/**
 * حساب‌های تأمین‌کننده از application_interface. هر ردیف یک حساب مستقل است (شبیه بودن مقدارها در دو شعبه مهم نیست).
 * ردیف تازه/غیرفعال خودکار دیده می‌شود چون هر بار از جدول خوانده می‌شود. رمز حساب فقط در حافظه است.
 */
final class AccountRepository
{
    /** @var array<int, int|null> */
    private array $baseOnline = [];

    /** @return Collection<int, ApplicationInterface> */
    public function active(string $service): Collection
    {
        return ApplicationInterface::query()
            ->where('type', 'api')
            ->where('service', $service)
            ->where('status', 1)
            ->orderBy('id')
            ->get();
    }

    public function findActive(int $id): ?ApplicationInterface
    {
        return ApplicationInterface::query()->whereKey($id)->where('type', 'api')->where('status', 1)->first();
    }

    /**
     * حساب‌های نیرای جستجوی شعبه: برای هر ایرلاین (data.iata) حساب همان شعبه؛ اگر نبود و شعبه base_online=1 است، حساب شعبه‌ی ۱
     * (همان قاعده‌ی «حساب مرکزی» NiraApi/RavisApi/SepehrApi).
     *
     * @return Collection<int, ApplicationInterface>
     */
    public function niraForBranch(int $branch): Collection
    {
        $useHub = $branch === 1 || $this->isBaseOnline($branch);

        $rows = ApplicationInterface::query()
            ->where('type', 'api')
            ->where('service', 'nira')
            ->where('status', 1)
            ->whereIn('branch', array_unique([$branch, 1]))
            ->orderBy('id')
            ->get();

        $byIata = [];
        foreach ($rows as $row) {
            $iata = self::iata($row);
            if ($iata === null) {
                continue;
            }
            if ((int) $row->branch === $branch) {
                // حساب خود شعبه اولویت دارد؛ از چند حساب یک ایرلاین، کمترین id (همان حسابی که خرید استفاده می‌کند)
                if (! isset($byIata[$iata]) || (int) $byIata[$iata]->branch !== $branch) {
                    $byIata[$iata] = $row;
                }
            } elseif ($useHub && ! isset($byIata[$iata])) {
                $byIata[$iata] = $row;
            }
        }

        return collect(array_values($byIata));
    }

    public function isBaseOnline(int $branch): bool
    {
        if (! array_key_exists($branch, $this->baseOnline)) {
            $value = Office::query()->whereKey($branch)->value('base_online');
            $this->baseOnline[$branch] = $value === null ? null : (int) $value;
        }

        return $this->baseOnline[$branch] === 1;
    }

    /** کد ایرلاین حساب نیرا (data.iata) */
    public static function iata(ApplicationInterface $account): ?string
    {
        $data = $account->data;
        if (is_string($data)) {
            $data = json_decode($data, true);
        }
        $iata = is_array($data) ? ($data['iata'] ?? null) : null;

        return is_string($iata) && $iata !== '' ? strtoupper($iata) : null;
    }

    /** ردیف خام (stdClass) همان شکلی که mapperهای قدیمی (DB::table) انتظار دارند */
    public static function row(ApplicationInterface $account): object
    {
        return (object) $account->getAttributes();
    }

    /** شعبه‌ی عددی از مقادیری مثل «b2c-2» / «b2b-2» / «b2e-2» / 2 */
    public static function numericBranch(mixed $branch): int
    {
        if (is_string($branch) && str_contains($branch, '-')) {
            $branch = substr($branch, strrpos($branch, '-') + 1);
        }

        return (int) $branch;
    }

    /** متن خطا بدون نام کاربری/رمز حساب (پیام ConnectionException آدرس کامل را با پارامترها دارد) */
    public static function redact(string $message, ApplicationInterface $account): string
    {
        foreach ([(string) $account->password, (string) $account->username] as $secret) {
            if ($secret !== '') {
                $message = str_replace([$secret, rawurlencode($secret), urlencode($secret)], '***', $message);
            }
        }

        return mb_substr($message, 0, 500);
    }
}
