<?php

namespace App\Services\OTA\Cache\Application\Services;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Application\Contracts\VariantFeed;
use App\Services\OTA\Cache\Application\DTOs\FeedFailed;
use App\Services\OTA\Cache\Application\DTOs\FeedResult;
use App\Services\OTA\Cache\Domain\NiraCap;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use App\Services\OTA\Cache\Infrastructure\Persistence\Lookup;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheFare;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheFlight;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheSlot;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\SyncRun;
use App\Services\OTA\Cache\Infrastructure\Redis\CacheRedis;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * به‌روزرسانی یک slot: درخواست به تأمین‌کننده ← پاسخ خام در Redis ← پرواز/کلاس تجزیه‌شده در MySQL ← آمار ← سررسید بعدی.
 * هم جاب صف (refresh) و هم جستجوی زنده‌ی کاربر وقتی کش نیست (live) از همین استفاده می‌کنند. هرگز exception بیرون نمی‌دهد.
 */
final class SlotRefresher
{
    /** مایگریشن ۰۰۰۰۰۴ اجرا شده؟ تا قبل از آن ذخیره‌ی کش نباید بشکند */
    private ?bool $hasCalendarColumns = null;

    public function __construct(
        private readonly FeedRegistry $feeds,
        private readonly AccountRepository $accounts,
        private readonly CacheRedis $redis,
        private readonly Scheduler $scheduler,
        private readonly RouteStats $stats,
        private readonly Lookup $lookup,
    ) {
    }

    /** @param  (\Closure(array): FeedResult)|null  $fetch  پاسخ از پیش گرفته‌شده (درخواست هم‌زمان)؛ ورودی: نرخ‌های قبلی */
    public function refresh(CacheSlot $slot, string $kind = SyncRun::KIND_REFRESH, ?ApplicationInterface $account = null, ?\Closure $fetch = null): bool
    {
        $account ??= $this->accounts->findActive($slot->application_interface_id);
        $feed = $account ? $this->feeds->get((string) $account->service) : null;
        if ($account === null || $feed === null) {
            // حساب غیرفعال/حذف‌شده: درخواستی زده نمی‌شود (dispatcher هم حساب غیرفعال را رد می‌کند) و داده تا پاکسازی می‌ماند.
            // سررسید null نمی‌شود، ۳۰ دقیقه عقب می‌رود: با فعال شدن دوباره‌ی حساب، slotها خودشان برمی‌گردند
            $slot->forceFill(['next_due_at' => now()->addMinutes(30)])->save();

            return false;
        }

        if ($feed instanceof VariantFeed) {
            $feed = $feed->withVariant((string) $slot->variant);
        }

        $service = $feed->service();
        $accountId = (int) $account->id;
        $origin = $this->lookup->airportIata($slot->origin_airport_id);
        $destination = $this->lookup->airportIata($slot->destination_airport_id);
        if ($origin === null || $destination === null) {
            $slot->forceFill(['next_due_at' => null])->save();

            return false;
        }

        if ($kind === SyncRun::KIND_REFRESH && $this->scheduler->budgetLeft($service, $accountId) <= 0) {
            $slot->forceFill(['next_due_at' => now()->addMinutes(30)])->save(); // بودجه‌ی امروز تمام؛ بعداً

            return false;
        }

        $started = microtime(true);
        $previous = $this->previousFares($slot);

        try {
            $result = $fetch ? $fetch($previous) : $feed->refresh($account, $origin, $destination, $slot->date(), $previous);
        } catch (Throwable $e) {
            $requests = $e instanceof FeedFailed ? $e->requests : 1;
            $message = $e instanceof FeedFailed ? $e->getMessage() : AccountRepository::redact($e->getMessage(), $account);
            $this->fail($slot, $account, $service, $kind, $requests, $message, $started);

            return false;
        }

        $this->redis->breakerReset($accountId);
        $this->redis->release("failed:{$slot->id}");
        $this->redis->budgetAdd($accountId, $result->requests);

        $key = CacheRedis::rawKey($accountId, $slot->origin_airport_id, $slot->destination_airport_id, $slot->date(), (string) $slot->variant);
        $this->redis->put($key, $result->raw, CacheRedis::ttlUntilEndOf($slot->date()));

        $hash = md5($result->raw);
        [$lastDeparture, $priceChanges, $minSeats, $hasOpen] = $this->persist($slot, $result);

        $slot->forceFill([
            'redis_key' => $key,
            'unchanged_count' => $slot->hash === $hash ? $slot->unchanged_count + 1 : 0,
            'hash' => $hash,
            'fetched_at' => now(),
            'min_seats' => $minSeats,
            'has_open' => $hasOpen,
            'flight_count' => count($result->flights),
        ]);

        $feed->recordRouteResult($account, $origin, $destination, count($result->flights) > 0);
        $route = $feed->routeState($account, $origin, $destination);
        $slot->next_due_at = $this->scheduler->nextDue($slot, $service, $accountId, $lastDeparture, $route);
        $slot->save();
        rescue(fn () => \App\Support\Pricing\FlightMinPriceCache::touch($origin, $destination), report: false);

        $this->stats->recordRefresh($slot->origin_airport_id, $slot->destination_airport_id, $slot->date(), $priceChanges);
        // دریافت یک‌جا (requests = 0) خلاصه‌ی خودش را ثبت می‌کند؛ برای هر slot ردیف لاگ ساخته نمی‌شود
        if ($result->requests > 0) {
            $this->run($accountId, $kind, $slot->id, $result->requests, true, null, $started);
        }

        return true;
    }

    /** @return array<string, array{price:int|null, checked_at:Carbon|null}> */
    private function previousFares(CacheSlot $slot): array
    {
        $out = [];
        $flights = $this->slotFlights($slot)->with('fares')->get();
        foreach ($flights as $flight) {
            foreach ($flight->fares as $fare) {
                $out[$flight->flight_no . '|' . $flight->departure_at->format('Y-m-d H:i') . '|' . $fare->class_code] = [
                    'price' => $fare->availability_price,
                    'checked_at' => $fare->fare_checked_at,
                ];
            }
        }

        return $out;
    }

    /**
     * @return array{0: Carbon|null, 1: int, 2: int|null, 3: bool}  آخرین زمان حرکت، تعداد تغییر قیمت، کمترین صندلی باز، کلاس باز دارد؟
     */
    private function persist(CacheSlot $slot, FeedResult $result): array
    {
        $now = now();
        $seen = [];
        $lastDeparture = null;
        $priceChanges = 0;
        $minSeats = null;
        $hasOpen = false;

        foreach ($result->flights as $parsed) {
            $departureAt = Carbon::parse($parsed['departure_at']);
            $lastDeparture = $lastDeparture === null || $departureAt->gt($lastDeparture) ? $departureAt : $lastDeparture;

            $flight = CacheFlight::query()->firstOrNew([
                'application_interface_id' => $slot->application_interface_id,
                'flight_no' => $parsed['flight_no'],
                'departure_at' => $departureAt->format('Y-m-d H:i:s'),
                'origin_airport_id' => $slot->origin_airport_id,
                'destination_airport_id' => $slot->destination_airport_id,
            ] + ((string) $slot->variant !== '' ? ['variant' => $slot->variant] : []));
            $flight->forceFill([
                'departure_date' => $slot->date(),
                'airline_id' => $parsed['airline'] ? $this->lookup->airlineId($parsed['airline']) : null,
                'is_open' => true,
                'first_seen_at' => $flight->exists ? $flight->first_seen_at : $now,
                'last_seen_at' => $now,
                'closed_at' => null,
            ] + ($this->hasCalendarColumns() ? ['flight_type' => $parsed['type'] ?? null] : []))->save();
            $seen[] = $flight->id;

            $codes = [];
            foreach ($parsed['classes'] as $class) {
                $codes[] = $class['code'];
                $priceChanges += $class['price_changed'] ? 1 : 0;
                if ($class['status'] === NiraCap::OPEN) {
                    $hasOpen = true;
                    if ($class['seats'] !== null) {
                        $minSeats = $minSeats === null ? $class['seats'] : min($minSeats, $class['seats']);
                    }
                }

                CacheFare::query()->firstOrNew(['flight_id' => $flight->id, 'class_code' => $class['code']])->forceFill(
                    [
                        'cap_raw' => $class['cap_raw'],
                        'seats' => $class['seats'],
                        'status' => $class['status'],
                        'availability_price' => $class['availability_price'],
                        'adult_payable' => $class['adult'],
                        'child_payable' => $class['child'],
                        'infant_payable' => $class['infant'],
                        'fare_checked_at' => $class['fare_checked_at'],
                    ] + ($this->hasCalendarColumns() ? [
                        'adult_total' => $class['total'] ?? null,
                        'commission_pct' => max(0, (int) ($class['commission_pct'] ?? 0)),
                        'restricted' => (bool) ($class['restricted'] ?? false),
                    ] : [])
                )->save();
            }

            // کلاسی که دیگر نیامد
            CacheFare::query()->where('flight_id', $flight->id)->whereNotIn('class_code', $codes ?: [''])->delete();
        }

        // پروازی که در این پاسخ نیامد بسته می‌شود (حذف فقط در پاکسازی شبانه)
        $this->slotFlights($slot)
            ->where('is_open', true)
            ->when($seen !== [], fn ($q) => $q->whereNotIn('id', $seen))
            ->update(['is_open' => false, 'closed_at' => $now]);

        return [$lastDeparture, $priceChanges, $minSeats, $hasOpen];
    }

    private function hasCalendarColumns(): bool
    {
        return $this->hasCalendarColumns ??= Schema::hasColumn('ota_cache_fares', 'adult_total');
    }

    private function slotFlights(CacheSlot $slot)
    {
        return CacheFlight::query()
            ->when((string) $slot->variant !== '', fn ($q) => $q->where('variant', $slot->variant))
            ->where('application_interface_id', $slot->application_interface_id)
            ->where('origin_airport_id', $slot->origin_airport_id)
            ->where('destination_airport_id', $slot->destination_airport_id)
            ->where('departure_date', $slot->date());
    }

    private function fail(CacheSlot $slot, ApplicationInterface $account, string $service, string $kind, int $requests, string $message, float $started): void
    {
        $accountId = (int) $account->id;
        $this->redis->once("failed:{$slot->id}", 30); // جستجوها تا ۳۰ ثانیه دوباره منتظر همین درخواست نمی‌مانند
        $this->redis->budgetAdd($accountId, $requests);
        $opened = $this->redis->breakerFail(
            $accountId,
            (int) config('ota_cache.breaker.failures', 5),
            (int) config('ota_cache.breaker.minutes', 30)
        );

        // تلاش دوباره بعد از «کف» پله
        $tier = $this->scheduler->tier($slot->date());
        $retry = $tier ? max(2, (int) ceil($tier->minutes * (float) config('ota_cache.factors.floor_ratio', 0.5))) : null;
        if ($kind === SyncRun::KIND_REFRESH) {
            $slot->forceFill(['next_due_at' => $retry ? now()->addMinutes($retry) : null])->save();
        }

        $this->run($accountId, $kind, $slot->id, $requests, false, $message, $started);

        if ($opened) {
            // فقط هنگام باز شدن قطع‌کن به SystemLog گزارش می‌شود (نه هر خطا)؛ پیام بدون اطلاعات حساب
            report(new RuntimeException("OTA cache: {$service} account {$accountId} paused after repeated failures: {$message}"));
        }
    }

    private function run(int $accountId, string $kind, ?int $slotId, int $requests, bool $ok, ?string $error, float $started): void
    {
        SyncRun::query()->create([
            'application_interface_id' => $accountId,
            'kind' => $kind,
            'slot_id' => $slotId,
            'requests' => min(65535, $requests),
            'ok' => $ok,
            'error' => $error === null ? null : mb_substr($error, 0, 500),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);
    }
}
