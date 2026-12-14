<?php

namespace App\Services\OTA\Cache\Application\Services;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Application\Contracts\PoolableFeed;
use App\Services\OTA\Cache\Application\DTOs\FeedFailed;
use App\Services\OTA\Cache\Domain\IntervalPolicy;
use App\Services\OTA\Cache\Domain\NiraCap;
use App\Services\OTA\Cache\Infrastructure\Feeds\AirPlus\AirPlusFeed;
use App\Services\OTA\Cache\Infrastructure\Feeds\Nira\NiraClient;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use App\Services\OTA\Cache\Infrastructure\Persistence\Lookup;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\AirlineActiveRoute;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheSlot;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\SyncRun;
use App\Services\OTA\Cache\Infrastructure\Redis\CacheRedis;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Mapper\NiraResultMapper;
use App\Support\Performance\SearchMemo;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * خواندن کش هنگام جستجوی کاربر (BaseService::combineFlight).
 *
 * خروجی هر حساب دقیقاً همان {Data, Result} است که mapper فعلی تأمین‌کننده از پاسخ خام می‌سازد؛ کش فقط پاسخ خام را
 * به‌جای درخواست زنده می‌دهد.
 *
 * قاعده (خواست کاربر): جستجو با کش هرگز کندتر از قبل نشود.
 *   داده‌ی آماده و تازه ⇒ از کش.
 *   نبود/کهنه (سپهر/راویس) ⇒ همان درخواست قبلی، ولی «همه‌ی حساب‌ها هم‌زمان» (prefetch) و پاسخ مستقیم به جستجو؛
 *   ذخیره در کش بعد از ارسال پاسخ به کاربر. پس زمان = کندترین تأمین‌کننده، نه جمع همه.
 *   نیرا (قبل از کش در جستجو نبود) ⇒ بدون درخواست؛ slot با اولویت برای ورکر سررسید می‌شود.
 * دامنه‌های demo کش نمی‌شوند.
 */
final class CacheSearch
{
    /** سررسید قدیمی = جلوی صف dispatcher (مسیرهایی که کاربر همین الان خواسته) */
    public const WANTED = '2000-01-01 00:00:00';

    /** پاسخ‌های زنده‌ی همین جستجو: «حساب:مبدأ:مقصد:تاریخ» ⇒ همان آرایه‌ای که درخواست قبلی برمی‌گرداند */
    private static array $live = [];

    public function __construct(
        private readonly FeedRegistry $feeds,
        private readonly AccountRepository $accounts,
        private readonly CacheRedis $redis,
        private readonly Scheduler $scheduler,
        private readonly SlotRefresher $refresher,
        private readonly Lookup $lookup,
        private readonly IntervalPolicy $policy,
        private readonly NiraClient $niraClient,
    ) {
    }

    /**
     * پروازهای نیرای یک (مسیر، تاریخ) برای شعبه؛ هر عضو خروجی NiraResultMapper::flights یک حساب (ایرلاین) است.
     * فقط در Went/Return می‌رود، نه در Airlines (تصمیم کاربر 2026-12-08).
     *
     * @return list<array{Data: array, Result: mixed}>
     */
    public function nira(string $originIata, string $destinationIata, string $date, mixed $branch): array
    {
        if (! $this->feeds->enabled('nira') || config('database.default') === 'mysql_demo') {
            return [];
        }

        $tier = $this->scheduler->tier($date);
        $origin = $this->lookup->airportId($originIata);
        $destination = $this->lookup->airportId($destinationIata);
        $branchId = AccountRepository::numericBranch($branch);
        if ($tier === null || $origin === null || $destination === null || $branchId <= 0) {
            return [];
        }

        $accounts = $this->accounts->niraForBranch($branchId);
        if ($accounts->isEmpty()) {
            return [];
        }

        $this->recordSearch($origin, $destination, $date);

        $slots = CacheSlot::query()
            ->whereIn('application_interface_id', $accounts->pluck('id'))
            ->where('origin_airport_id', $origin)
            ->where('destination_airport_id', $destination)
            ->where('departure_date', $date)
            ->get()
            ->keyBy('application_interface_id');

        $ceiling = $this->policy->ceiling($tier->minutes);
        $floor = $this->policy->floor($tier->minutes);
        $out = [];

        foreach ($accounts as $account) {
            $slot = $slots->get($account->id);
            if ($slot === null) {
                if (Discovery::discoveredRecently((int) $account->id)) {
                    continue; // کشف تازه است و این مسیر/روز در آن نبود ⇒ پرواز ندارد
                }
                // کشف تازه نیست: فقط اگر ایرلاین این مسیر را دارد (airline_active_route) slot می‌سازیم؛
                // مستند NRS: AvailabilityFare را فقط برای مسیرهایی بزنید که ایرلاین پرواز دارد
                $iata = AccountRepository::iata($account);
                if ($iata === null || ! AirlineActiveRoute::query()->pair($iata, $originIata, $destinationIata)->exists()) {
                    continue;
                }
                CacheSlot::query()->firstOrCreate([
                    'application_interface_id' => $account->id,
                    'origin_airport_id' => $origin,
                    'destination_airport_id' => $destination,
                    'departure_date' => $date,
                ], ['next_due_at' => self::WANTED]);
                continue;
            }

            $raw = $this->loadRaw($slot, $tier, $ceiling, $floor);
            $data = $raw === null ? null : json_decode($raw, true);
            if (is_array($data)) {
                $out[] = $this->mapNira($account, $this->withCachedFares($account, $slot, $data), $branchId);
            }
        }

        return $out;
    }

    /** پاسخ خام آماده و تازه‌ی یک slot؛ null = ندارد (برای ورکر سررسید شد) */
    private function loadRaw(CacheSlot $slot, \App\Services\OTA\Cache\Domain\Tier $tier, int $ceiling, int $floor): ?string
    {
        $fresh = $slot->redis_key && $slot->fetched_at !== null && $slot->fetched_at->gt(now()->subMinutes($ceiling));
        $raw = $fresh ? $this->redis->get($slot->redis_key) : null;

        if ($raw === null) {
            $this->want($slot);

            return null;
        }

        if ($slot->fetched_at->lt(now()->subMinutes($tier->minutes)) && $this->redis->once("pull:{$slot->id}", $floor * 60)) {
            // داده از پیش‌فرض پله کهنه‌تر است و کسی دنبالش است ⇒ جلو انداختن (حداکثر یک بار در هر «کف»)
            CacheSlot::query()->whereKey($slot->id)->whereNotNull('next_due_at')->update(['next_due_at' => now()]);
        }

        return $raw;
    }

    private function want(CacheSlot $slot): void
    {
        if (! $this->redis->held("failed:{$slot->id}")) {
            CacheSlot::query()->whereKey($slot->id)->update(['next_due_at' => self::WANTED]);
        }
    }

    /**
     * پاسخ خام یک (مسیر، تاریخ) یک حساب برای تأمین‌کننده‌های مسیر به مسیر (سپهر/راویس).
     *
     * @param  \Closure(): bool  $mayCreate  slot نبود: برای ورکر ساخته شود؟ نه ⇒ «پروازی نیست» ($emptyRaw)
     * @return string|null  null = کش نمی‌تواند جواب بدهد (فراخوان باید همان درخواست زنده‌ی قبلی را بزند)
     */
    private function slotRaw(ApplicationInterface $account, string $originIata, string $destinationIata, string $date, \Closure $mayCreate, string $emptyRaw): ?string
    {
        $live = self::$live[self::liveKey((int) $account->id, strtoupper($originIata), strtoupper($destinationIata), $date)] ?? null;
        if ($live !== null) {
            return json_encode($live);
        }

        $tier = $this->scheduler->tier($date);
        $origin = $this->lookup->airportId($originIata);
        $destination = $this->lookup->airportId($destinationIata);
        if ($tier === null || $origin === null || $destination === null) {
            return null;
        }

        $this->recordSearch($origin, $destination, $date);

        $slot = CacheSlot::query()
            ->where('application_interface_id', $account->id)
            ->where('origin_airport_id', $origin)
            ->where('destination_airport_id', $destination)
            ->where('departure_date', $date)
            ->first();

        if ($slot === null) {
            if (! $mayCreate()) {
                return $emptyRaw;
            }
            CacheSlot::query()->firstOrCreate(
                [
                    'application_interface_id' => $account->id,
                    'origin_airport_id' => $origin,
                    'destination_airport_id' => $destination,
                    'departure_date' => $date,
                ],
                ['next_due_at' => self::WANTED]
            );

            return null;
        }

        return $this->loadRaw($slot, $tier, $this->policy->ceiling($tier->minutes), $this->policy->floor($tier->minutes));
    }

    /** یک بار در هر جستجو (prefetch و خواندن هر دو صدا می‌زنند) */
    private function recordSearch(int $origin, int $destination, string $date): void
    {
        SearchMemo::remember("search:{$origin}:{$destination}:{$date}", function () use ($origin, $destination, $date) {
            $this->redis->recordSearch($origin, $destination, $date);

            return true;
        });
    }

    /**
     * قبل از فراخوانی SepehrApi/RavisApi: درخواست‌هایی که کش ندارند هم‌زمان زده می‌شوند و sepehr()/ravis() همان پاسخ را
     * تحویل می‌دهند. هیچ نوشتنی در دیتابیس داخل درخواست کاربر انجام نمی‌شود (جز ساخت slot تازه).
     * هر خطایی نادیده است: آن تأمین‌کننده مثل قبل خودش درخواست می‌زند.
     *
     * @param  list<array{0:string, 1:string, 2:string}>  $legs  [مبدأ، مقصد، Y-m-d]؛ اولی = رفت
     * @param  mixed  $branch  همان مقداری که به SepehrApi/RavisApi داده می‌شود (مثل «b2c-2»)
     */
    public function prefetch(array $legs, mixed $branch): void
    {
        self::$live = [];

        try {
            if ($legs === [] || config('database.default') === 'mysql_demo') {
                return;
            }

            $jobs = [];
            foreach ($this->prefetchTargets($legs, $branch) as [$account, $origin, $destination, $date]) {
                $job = $this->missingSlot($account, $origin, $destination, $date);
                if ($job !== null) {
                    $jobs[(string) $job['slot']->id] = $job;
                }
            }
            if ($jobs === []) {
                return;
            }

            $responses = Http::pool(function (Pool $pool) use ($jobs) {
                foreach ($jobs as $key => $job) {
                    $job['feed']->pooledRequest($pool, 's' . $key, $job['account'], $job['origin'], $job['destination'], $job['slot']->date());
                }
            });

            foreach ($jobs as $key => &$job) {
                $job['response'] = $responses['s' . $key] ?? null;
                $answer = $this->asLiveAnswer($job);
                if ($answer !== null) {
                    self::$live[$job['key']] = $answer;
                }
            }
            unset($job);

            // ذخیره در کش بعد از رسیدن پاسخ به کاربر
            app()->terminating(fn () => $this->store($jobs));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * پاسخ را به همان چیزی تبدیل می‌کند که درخواست قبلی می‌داد. null = تأمین‌کننده خودش دوباره درخواست بزند
     * (فقط وقتی نسخه‌ی درخواست کش با قبلی فرق دارد، یعنی سپهر V18، و آن جواب نداده).
     */
    private function asLiveAnswer(array $job): ?array
    {
        $response = $job['response'];
        $sepehr = $job['feed']->service() === 'sepehr';

        // جواب نداد (timeout): دوباره منتظرش نمی‌مانیم
        if (! $response instanceof \Illuminate\Http\Client\Response) {
            return $sepehr ? ['CharterFlights' => [], 'WebserviceFlights' => []] : [];
        }

        if ($sepehr && (int) config('ota_cache.suppliers.sepehr.version', 12) === 18) {
            try {
                return json_decode($job['feed']->resultFrom($job['account'], $response, [])->raw, true);
            } catch (FeedFailed) {
                return null;
            }
        }

        $body = $response->successful() ? $response->json() : null;

        return is_array($body) ? $body : [];
    }

    private function store(array $jobs): void
    {
        foreach ($jobs as $job) {
            rescue(fn () => $this->refresher->refresh(
                $job['slot'],
                SyncRun::KIND_LIVE,
                $job['account'],
                fn (array $previous) => $job['feed']->resultFrom($job['account'], $job['response'], $previous)
            ));
        }
    }

    /** همان انتخاب حساب SepehrApi/RavisApi؛ تا درخواستی که قبلاً زده نمی‌شد زده نشود */
    private function prefetchTargets(array $legs, mixed $branch): iterable
    {
        $rows = fn (string $service, mixed $b) => ApplicationInterface::query()->where('object_type', 'colleague')
            ->where('status', 1)->where('type', 'api')->where('service', $service)->where('branch', $b)->orderBy('id')->get();
        $numeric = AccountRepository::numericBranch($branch);
        if ($numeric <= 0) {
            return;
        }

        if ($this->feeds->enabled('sepehr')) {
            // SepehrApi شعبه را همان‌طور که گرفته جستجو می‌کند («b2c-2» حسابی ندارد ⇒ حساب‌های مرکزی)
            $own = $rows('sepehr', $branch);
            $suppliers = $own->isEmpty() && $this->accounts->isBaseOnline($numeric) ? $rows('sepehr', 1) : $own;
            foreach ($suppliers as $row) {
                $account = ApplicationInterface::query()->where('object_type', 'colleague')->where('object', $row->object)
                    ->where('status', 1)->where('type', 'api')->where('service', 'sepehr')->first();
                [$o, $d, $date] = $legs[0];
                if ($account === null || ! $this->sepehrRouteActive($account, $o, $d, $date)) {
                    continue;
                }
                foreach ($legs as [$o, $d, $date]) {
                    if ($this->sepehrRouteActive($account, $o, $d, $date)) {
                        yield [$account, $o, $d, $date];
                    }
                }
            }
        }

        if ($this->feeds->enabled('ravis')) {
            $account = $rows('ravis', $numeric)->first()
                ?? ($this->accounts->isBaseOnline($numeric) ? $rows('ravis', 1)->first() : null);
            if ($account !== null) {
                foreach ($legs as [$o, $d, $date]) {
                    yield [$account, $o, $d, $date];
                }
            }
        }
    }

    /** slotی که داده‌ی تازه ندارد (در صورت نبود ساخته می‌شود)، وگرنه null */
    private function missingSlot(ApplicationInterface $account, string $originIata, string $destinationIata, string $date): ?array
    {
        $feed = $this->feeds->get((string) $account->service);
        $tier = $this->scheduler->tier($date);
        $origin = $this->lookup->airportId($originIata);
        $destination = $this->lookup->airportId($destinationIata);
        if (! $feed instanceof PoolableFeed || $tier === null || $origin === null || $destination === null) {
            return null;
        }

        $this->recordSearch($origin, $destination, $date);

        $slot = CacheSlot::query()->firstOrCreate([
            'application_interface_id' => $account->id,
            'origin_airport_id' => $origin,
            'destination_airport_id' => $destination,
            'departure_date' => $date,
        ], ['next_due_at' => $this->scheduler->initialDue($date)]);

        $fresh = $slot->redis_key && $slot->fetched_at !== null
            && $slot->fetched_at->gt(now()->subMinutes($this->policy->ceiling($tier->minutes)))
            && $this->redis->exists($slot->redis_key);
        if ($fresh) {
            return null;
        }

        $originIata = strtoupper($originIata);
        $destinationIata = strtoupper($destinationIata);

        return ['slot' => $slot, 'account' => $account, 'feed' => $feed, 'origin' => $originIata, 'destination' => $destinationIata,
            'key' => self::liveKey((int) $account->id, $originIata, $destinationIata, $date)];
    }

    private static function liveKey(int $account, string $origin, string $destination, string $date): string
    {
        return "{$account}:{$origin}:{$destination}:{$date}";
    }

    /**
     * پاسخ سپهر (دقیقاً همان JSON زنده‌ی SearchByRouteAndDate) یک حساب از کش؛ رفت‌وبرگشت = دو slot یک‌طرفه که ادغام می‌شوند.
     * null ⇒ فراخوان (SepehrApi::sendRequestFlight) همان درخواست زنده‌ی همیشگی را می‌زند. هرگز exception نمی‌دهد.
     *
     * @param  object  $row  ردیف application_interface (stdClass)
     * @param  array<string, mixed>  $params  Data همان درخواست (OriginIataCode, DestinationIataCode, DepartureDate, ReturningDate)
     * @return array<string, mixed>|null
     */
    public function sepehr(object $row, array $params): ?array
    {
        try {
            if (! $this->feeds->enabled('sepehr') || config('database.default') === 'mysql_demo') {
                return null;
            }
            $account = $this->accounts->findActive((int) $row->id);
            if ($account === null) {
                return null;
            }

            $origin = strtoupper((string) ($params['OriginIataCode'] ?? ''));
            $destination = strtoupper((string) ($params['DestinationIataCode'] ?? ''));
            $legs = [[$origin, $destination, (string) ($params['DepartureDate'] ?? '')]];
            if (! empty($params['ReturningDate'])) {
                $legs[] = [$destination, $origin, (string) $params['ReturningDate']];
            }

            $merged = ['CharterFlights' => [], 'WebserviceFlights' => []];
            foreach ($legs as [$from, $to, $date]) {
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                    return null;
                }
                $raw = $this->slotRaw($account, $from, $to, $date, fn () => $this->sepehrRouteActive($account, $from, $to, $date), '{"CharterFlights":[],"WebserviceFlights":[]}');
                $data = $raw === null ? null : json_decode($raw, true);
                if (! is_array($data)) {
                    return null;
                }
                array_push($merged['CharterFlights'], ...($data['CharterFlights'] ?? []));
                array_push($merged['WebserviceFlights'], ...($data['WebserviceFlights'] ?? []));
            }

            return $merged;
        } catch (\Throwable $e) {
            report($e); // خطای کش هرگز جستجو را نمی‌شکند؛ درخواست زنده‌ی قبلی زده می‌شود

            return null;
        }
    }

    /** مسیر/روز هفته برای colleague همین حساب در flight_active_route فعال است؟ (همان گیت قدیمی SepehrApi) */
    private function sepehrRouteActive(ApplicationInterface $account, string $origin, string $destination, string $date): bool
    {
        $originId = $this->lookup->airportId($origin);
        $destinationId = $this->lookup->airportId($destination);
        if ($account->object === null || $originId === null || $destinationId === null) {
            return false;
        }

        return \App\Services\OTA\Cache\Infrastructure\Persistence\Models\FlightActiveRoute::query()
            ->where('colleague', $account->object)
            ->where('origin', $originId)
            ->where('destination', $destinationId)
            ->where(strtolower(\Illuminate\Support\Carbon::parse($date)->englishDayOfWeek), true)
            ->exists();
    }

    /**
     * پاسخ راویس (همان آرایه‌ی JSON زنده‌ی ravisFlightList) از کش؛ فقط یک روز (Date1 = Date2، شمسی بدون خط تیره).
     * slot با اولین جستجو ساخته می‌شود. null ⇒ فراخوان همان درخواست زنده‌ی قبلی را می‌زند. هرگز exception نمی‌دهد.
     *
     * @param  object  $row  ردیف application_interface (stdClass)
     * @param  array<string, mixed>  $params  Data همان درخواست (Airport1, Airport2, Date1, Date2)
     * @return array<int, mixed>|null
     */
    public function ravis(object $row, array $params): ?array
    {
        try {
            if (! $this->feeds->enabled('ravis') || config('database.default') === 'mysql_demo') {
                return null;
            }
            $date1 = (string) ($params['Date1'] ?? '');
            if ($date1 === '' || $date1 !== (string) ($params['Date2'] ?? '') || ! preg_match('/^(\d{4})(\d{2})(\d{2})$/', $date1, $m)) {
                return null;
            }
            $account = $this->accounts->findActive((int) $row->id);
            if ($account === null) {
                return null;
            }

            $date = \Morilog\Jalali\Jalalian::fromFormat('Y-m-d', "{$m[1]}-{$m[2]}-{$m[3]}")->toCarbon()->toDateString();
            $raw = $this->slotRaw(
                $account,
                strtoupper((string) ($params['Airport1'] ?? '')),
                strtoupper((string) ($params['Airport2'] ?? '')),
                $date,
                fn () => true,
                '[]'
            );
            $data = $raw === null ? null : json_decode($raw, true);

            return is_array($data) ? $data : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
    /**
     * پاسخ سرویس چارتر خودمان از کش (همان آرایه‌ای که واسط از سرویس می‌گیرد)؛ null ⇒ واسط مثل قبل زنده می‌گیرد.
     * فقط جستجوی یک‌روزه‌ی یک مسیر. هرگز exception نمی‌دهد.
     *
     * @param  object  $row  ردیف application_interface واسط (stdClass)
     * @param  array<string, mixed>  $data  همان ورودی جستجوی واسط
     */
    public function airplus(object $row, array $data): ?array
    {
        try {
            [$account, $slot, $tier] = $this->airplusSlot($row, $data);
            if ($account === null) {
                return null;
            }
            if ($slot !== null) {
                $maxAge = min($this->policy->ceiling($tier->minutes), (int) config('ota_cache.suppliers.airplus.max_age_minutes', 5));
                if ($slot->redis_key && $slot->fetched_at !== null && $slot->fetched_at->gt(now()->subMinutes($maxAge))) {
                    $cached = json_decode((string) $this->redis->get($slot->redis_key), true);
                    if (is_array($cached) && isset($cached['items'])) {
                        return $cached + ['meta' => ['timestamp' => time()]];
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return null;
    }

    /** پاسخی که جستجوی کاربر همین الان زنده گرفت، بعد از ارسال پاسخ به کاربر در کش ذخیره می‌شود */
    public function airplusStore(object $row, array $data, mixed $response): void
    {
        try {
            [$account, , , $key] = $this->airplusSlot($row, $data);
            if ($account === null || ! is_array($response) || ! isset($response['items'])) {
                return;
            }
            $items = $response['items'];

            app()->terminating(fn () => rescue(function () use ($account, $key, $items) {
                $feed = $this->feeds->get('airplus')->withVariant($key['variant']);
                $slot = CacheSlot::query()->firstOrCreate($key);
                $this->refresher->refresh($slot, SyncRun::KIND_LIVE, $account, fn (array $previous) => $feed->resultFromItems($items, $previous));
            }));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @return array{0: ApplicationInterface|null, 1?: CacheSlot|null, 2?: \App\Services\OTA\Cache\Domain\Tier, 3?: array} */
    private function airplusSlot(object $row, array $data): array
    {
        $date = (string) ($data['datetime_start'] ?? '');
        $originIata = $data['origin'] ?? null;
        $destinationIata = $data['destination'] ?? null;
        if (! $this->feeds->enabled('airplus') || config('database.default') === 'mysql_demo' || ! AirPlusFeed::ready()
            || ! is_string($originIata) || ! is_string($destinationIata)
            || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date !== (string) ($data['datetime_end'] ?? $date)) {
            return [null];
        }

        $account = $this->accounts->findActive((int) $row->id);
        $tier = $this->scheduler->tier($date);
        $origin = $this->lookup->airportId($originIata);
        $destination = $this->lookup->airportId($destinationIata);
        if ($account === null || $tier === null || $origin === null || $destination === null) {
            return [null];
        }

        $this->recordSearch($origin, $destination, $date);
        $key = [
            'application_interface_id' => (int) $account->id,
            'origin_airport_id' => $origin,
            'destination_airport_id' => $destination,
            'departure_date' => $date,
            'variant' => AirPlusFeed::variantFor(request()->get('group')),
        ];

        return [$account, CacheSlot::query()->where($key)->first(), $tier, $key];
    }

    /** همان mapper زنده؛ FareJS هر کلاس از Redis (اگر نبود، زنده و ذخیره) */
    private function mapNira(ApplicationInterface $account, array $raw, int $branch): array
    {
        $row = AccountRepository::row($account);
        NiraResultMapper::$isHub = (int) $account->branch === 1;

        return NiraResultMapper::flights(
            $raw,
            $row,
            $branch,
            fn (array $flight, string $class, string $date) => $this->niraFare($account, $flight, $class, $date),
        );
    }

    private function niraFare(ApplicationInterface $account, array $flight, string $class, string $date): array
    {
        $fare = json_decode((string) $this->redis->get($this->fareKey($account, $flight, $class, $date)), true);

        return is_array($fare) && $fare !== []
            ? NiraResultMapper::fare($fare)
            : ['fare' => null, 'baggage' => null];
    }

    /** کلاسی که نرخش هنوز در کش نیست نشان داده نمی‌شود (گرفتن نرخ در جستجو آن را کند می‌کرد) */
    private function withCachedFares(ApplicationInterface $account, CacheSlot $slot, array $data): array
    {
        $missing = false;
        foreach ($data['AvailableFlights'] ?? [] as $i => $flight) {
            $date = explode(' ', (string) ($flight['DepartureDateTime'] ?? ''))[0];
            $classes = [];
            foreach ($flight['ClassesStatus'] ?? [] as $class) {
                // کلاس بدون قیمت (لغو/بسته) را mapper نرخ‌گیری نمی‌کند و می‌ماند
                if (! is_numeric($class['Price'] ?? null) || $this->redis->exists($this->fareKey($account, $flight, (string) ($class['FlightClass'] ?? ''), $date))) {
                    $classes[] = $class;
                } else {
                    $missing = true;
                }
            }
            $data['AvailableFlights'][$i]['ClassesStatus'] = $classes;
        }
        if ($missing) {
            $this->want($slot);
        }

        return $data;
    }

    private function fareKey(ApplicationInterface $account, array $flight, string $class, string $date): string
    {
        return CacheRedis::fareKey((int) $account->id, (string) ($flight['Origin'] ?? ''), (string) ($flight['Destination'] ?? ''), (string) ($flight['FlightNo'] ?? ''), $date, $class);
    }

    /**
     * بررسی زنده‌ی یک پرواز درست قبل از رزرو (مستند NRS صفحه ۷: ساعت پرواز بین Availability و Reserve چک شود).
     * کش فقط برای نمایش است و ممکن است دقایق/ساعت‌ها کهنه باشد.
     *
     * @return string|null  null = مشکلی نیست (یا بررسی ممکن نشد؛ خود ReservJS زنده است و رد می‌کند)، وگرنه پیام فارسی
     */
    public function verifyNiraLive(string $airline, string $origin, string $destination, string $flightNo, string $departureDateTime, string $class, mixed $branch): ?string
    {
        if (! $this->feeds->enabled('nira') || config('database.default') === 'mysql_demo') {
            return null; // خاموش یا دامنه‌ی demo (بدون کش): همان رفتار قبلی، مستقیم ReservJS
        }

        $branchId = AccountRepository::numericBranch($branch);
        $iata = strtoupper($airline);
        $account = $this->accounts->niraForBranch($branchId > 0 ? $branchId : 1)
            ->first(fn (ApplicationInterface $a) => AccountRepository::iata($a) === $iata);
        // حساب قطع (مدارشکن باز) ⇒ بیست ثانیه منتظر timeout نمی‌مانیم؛ خود ReservJS زنده است و رد می‌کند
        if ($account === null || $this->redis->breakerOpen((int) $account->id)) {
            return null;
        }

        $departure = \Illuminate\Support\Carbon::parse($departureDateTime);

        try {
            $raw = $this->niraClient->availability($account, $iata, $origin, $destination, $departure->toDateString());
        } catch (FeedFailed) {
            return null;
        } finally {
            $this->redis->budgetAdd((int) $account->id, 1);
        }

        foreach ($raw['AvailableFlights'] as $flight) {
            if ((string) ($flight['FlightNo'] ?? '') !== $flightNo) {
                continue;
            }
            if (\Illuminate\Support\Carbon::parse((string) ($flight['DepartureDateTime'] ?? ''))->format('Y-m-d H:i') !== $departure->format('Y-m-d H:i')) {
                return 'ساعت پرواز تغییر کرده است؛ لطفاً جستجو را دوباره انجام دهید.';
            }
            foreach ($flight['ClassesStatus'] ?? [] as $c) {
                if ((string) ($c['FlightClass'] ?? '') === $class) {
                    $cap = NiraCap::parse((string) ($c['Cap'] ?? ''));

                    return ($cap['status'] === NiraCap::OPEN && is_numeric($c['Price'] ?? null))
                        ? null
                        : 'ظرفیت این کلاس پروازی تکمیل شده است؛ لطفاً جستجو را دوباره انجام دهید.';
                }
            }

            return 'کلاس پروازی انتخاب‌شده دیگر موجود نیست؛ لطفاً جستجو را دوباره انجام دهید.';
        }

        return 'این پرواز دیگر موجود نیست؛ لطفاً جستجو را دوباره انجام دهید.';
    }
}
