<?php

namespace App\Services\OTA\Cache\Domain;

/**
 * فرمول فاصله‌ی به‌روزرسانی بعدی یک slot. خالص، بدون Laravel.
 *
 * فاصله = پیش‌فرض پله × تقاضا × کمبود × نوسان × پاسخ خالی × شب × ضریب دستی مسیر
 *         ← محدود به [کف، سقف] ← × فشار بودجه (اگر مصرف از زمان روز جلوتر است)
 */
final class IntervalPolicy
{
    /** @param  array<string, mixed>  $factors  همان config ota_cache.factors */
    public function __construct(private readonly array $factors)
    {
    }

    /**
     * @param  int|null  $searches  جستجوی ۲۴ ساعت اخیر؛ null یعنی ضریب تقاضا اعمال نمی‌شود (تأمین‌کننده‌ی bulk)
     * @param  bool  $scarcityApplies  ضریب کمبود صندلی اعمال شود؟
     * @param  bool  $hasOpen  کلاس باز دارد؟
     * @param  int|null  $minSeats  کمترین صندلی کلاس باز (null = نامعلوم)
     */
    public function minutes(
        int $base,
        ?int $searches,
        bool $scarcityApplies,
        bool $hasOpen,
        ?int $minSeats,
        int $unchanged,
        int $emptyStreak,
        bool $night,
        float $routeFactor,
        float $budgetPressure,
        int $supplierFloor = 0,
    ): int {
        $f = $this->factors;
        $m = (float) $base;

        if ($searches !== null) {
            $m *= $this->demandFactor($searches);
        }

        if ($scarcityApplies) {
            if (! $hasOpen) {
                $m *= (float) $f['no_open'];
            } elseif ($minSeats !== null && $minSeats <= (int) $f['scarce_seats']) {
                $m *= (float) $f['scarce'];
            }
        }

        $max = (float) $f['unchanged_max'];
        $step = (float) $f['unchanged_step'];
        $m *= min($max, 1 + $step * max(0, $unchanged));
        $m *= min($max, 1 + $step * max(0, $emptyStreak));

        if ($night) {
            $m *= (float) $f['night'];
        }

        $m *= max(0.0, $routeFactor);

        $floor = max((float) $f['floor_min'], $base * (float) $f['floor_ratio'], (float) $supplierFloor);
        $ceiling = max($floor, min((float) $f['ceiling_max'], $base * (float) $f['ceiling_ratio']));
        $m = min(max($m, $floor), $ceiling);

        // فشار بودجه بعد از محدودسازی؛ حداکثر تا ceiling_max (روزی یک بار)
        $m *= max(1.0, $budgetPressure);

        return (int) ceil(min($m, max($ceiling, (float) $f['ceiling_max'])));
    }

    public function floor(int $base, int $supplierFloor = 0): int
    {
        $f = $this->factors;

        return (int) ceil(max((float) $f['floor_min'], $base * (float) $f['floor_ratio'], (float) $supplierFloor));
    }

    public function ceiling(int $base): int
    {
        $f = $this->factors;

        return (int) ceil(max($this->floor($base), min((float) $f['ceiling_max'], $base * (float) $f['ceiling_ratio'])));
    }

    public function demandFactor(int $searches): float
    {
        $factor = 1.0;
        foreach ($this->factors['demand'] as [$min, $value]) {
            if ($searches >= $min) {
                $factor = (float) $value;
            }
        }

        return $factor;
    }

    public function isNight(int $hour): bool
    {
        return $hour >= (int) $this->factors['night_from'] && $hour < (int) $this->factors['night_to'];
    }
}
