<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Sales;

use App\Jobs\SendNotification;
use App\Lib\Helpers\Functions;
use App\Models\Office\Office;
use App\Models\Shared\Country;
use App\Services\OTA\Cache\Application\Services\CacheSearch;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Passenger;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Pnr;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\ReserveRequest;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors\NiraError;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors\NiraException;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors\NiraValidationException;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\NiraAccount;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\NiraAccountResolver;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\NiraBookingCommands;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\NiraQueries;
use RuntimeException;
use Throwable;

/**
 * فروش نیرا در روند خرید: lock = ساخت PNR، issue = صدور بلیت.
 * شکل ورودی و خروجی همان است که BaseService::reservation و ReferenceItemOnlineProcessor انتظار دارند.
 * فرض: همه‌ی آیتم‌های $items یک پرواز (یک گروه رزرو) هستند.
 */
final class NiraSales
{
    private const IRAN = 118;

    public function __construct(
        private readonly NiraAccountResolver $accounts,
        private readonly NiraQueries $queries,
        private readonly NiraBookingCommands $commands,
    ) {
    }

    /** @param array<array{online:array, passenger:array}> $items */
    public function lock(array $items, ?string $officeEmail, mixed $branch): array
    {
        $items = $this->bookable($items);
        if ($items === []) {
            return $this->lockFailed((string) __('nira.sales.not_bookable'));
        }

        $online = $items[0]['online'];
        $airline = (string) ($online['Airline']['iata'] ?? '');
        $account = $this->accounts->find($airline, $branch);
        if ($account === null) {
            return $this->lockFailed((string) __('nira.errors.invalid_account'));
        }

        $departure = (string) $online['DepartureDateTime'];
        $domestic = ($online['FlightRoute'] ?? null) === 'Internal';
        $request = new ReserveRequest(
            (string) $online['Origin']['Iata']['iata'],
            (string) $online['Destination']['Iata']['iata'],
            substr($departure, 0, 10),
            (string) $online['FlightNumber'],
            (string) $online['Classes']['CabinType']['iata'],
            $domestic,
            array_map(fn (array $item) => $this->passenger($item['passenger']), $items),
            $this->contacts($items[0]['passenger'], $officeEmail),
        );

        // داده‌ی جستجو از کش است؛ ساعت/کلاس یک بار زنده چک می‌شود
        try {
            $changed = app(CacheSearch::class)->verifyNiraLive($airline, $request->origin, $request->destination, $request->flightNo, $departure, $request->class, $account->branch);
            if ($changed !== null) {
                return $this->lockFailed($changed);
            }
        } catch (Throwable $e) {
            report($e); // بررسی زنده ناموفق ⇒ خود ReservJS زنده است
        }

        try {
            $pnr = $this->commands->reserve($account, $request, $this->foreignClasses($account, $domestic));
        } catch (NiraValidationException $e) {
            return $this->lockFailed(implode(' ', $e->userMessages()));
        } catch (NiraException $e) {
            report($e);
            if ($e->error === NiraError::OutcomeUnknown) {
                $this->alert($branch, 'reserve_unknown', ['airline' => $airline, 'flight' => $request->flightNo, 'date' => $request->departureDate]);
            }

            return $this->lockFailed($e->userMessage());
        }

        return [
            'Status' => true,
            'Time' => time(),
            'Service' => 'nira',
            'LockId' => $pnr,
            'LockDuration' => count($items) * 3,
            'DurationPerson' => count($items),
        ];
    }

    /**
     * صدور بلیت برای PNR قفل‌شده. ETIssue طبق مستند تکرارپذیر است (همان بلیت‌ها را برمی‌گرداند)،
     * پس بعد از پاسخ نرسیده اول RT و بعد یک تلاش دیگر؛ شکست نهایی به اپراتور هشدار می‌دهد.
     *
     * @param array{data:array, result:array} $ticket
     * @return array{Status:bool, Service:string, Book?:array, Code?:string, Message?:string}
     */
    public function issue(array $ticket, ?string $email, mixed $branch): array
    {
        $items = $this->bookable($ticket['result']);
        $pnr = (string) ($ticket['data']['LockId'] ?? '');
        if ($pnr === '' || $items === []) {
            return $this->issueFailed((string) ($ticket['data']['Message'] ?? __('nira.sales.not_bookable')));
        }

        $account = $this->accounts->find((string) $items[0]['online']['Airline']['iata'], $branch);
        if ($account === null) {
            return $this->issueFailed((string) __('nira.errors.invalid_account'));
        }

        [$tickets, $raw, $error] = $this->tickets($account, $pnr, $items, (string) $email);
        if ($tickets === []) {
            report($error ?? new NiraException(NiraError::Unknown, 'ETIssueJS', 'no ticket'));
            if ($error?->error === NiraError::NotEnoughCredit) {
                rescue(fn () => Functions::sendAirlineCreditMessages($account->id, '🚫 ' . $error->detail . "\nBranch : " . $account->branch . "\nAirline : " . $account->id));
            }
            $this->alert($branch, 'issue_failed', ['pnr' => $pnr, 'airline' => $account->airline, 'error' => $error?->userMessage() ?? '']);

            return $this->issueFailed((string) __('nira.sales.issue_failed', ['pnr' => $pnr]));
        }

        $rows = $this->rows($items, $pnr, $tickets);
        $missing = count(array_filter($rows, fn (array $row) => ! $row['Status']));
        if ($missing > 0) {
            $this->alert($branch, 'ticket_missing', ['pnr' => $pnr, 'airline' => $account->airline, 'count' => $missing]);
        }

        return ['Status' => true, 'Service' => 'nira', 'Book' => ['Data' => $rows, 'Result' => $raw]];
    }

    private function bookable(array $items): array
    {
        return array_values(array_filter($items, fn ($item) => is_array($item)
            && ($item['online']['Service'] ?? null) === 'nira'
            && ! empty($item['online']['Classes']['Reservable'])));
    }

    /** @return array{0:list<array{name:string, number:string}>, 1:array, 2:?NiraException} */
    private function tickets(NiraAccount $account, string $pnr, array $items, string $email): array
    {
        $total = null;
        $record = $this->record($account, $pnr);
        if ($record !== null) {
            if ($record->isTicketed()) {
                return $this->fromRecord($pnr, $record);
            }
            if ($record->status === 'CANCELLED') {
                return [[], [], new NiraException(NiraError::PnrCancelled, 'NRSRT.jsp')];
            }
            $total = $record->totalPrice ?: null;
            $this->watchPrice($pnr, $items, $total);
        }

        $error = null;
        $attempts = max(1, (int) config('nira.issue.attempts', 2));
        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $issued = $this->commands->issue($account, $pnr, $email, $total);

                return [$issued['tickets'], $issued['raw'], null];
            } catch (NiraException $e) {
                $error = $e;
            }

            // ممکن است صادر شده و فقط پاسخ نرسیده باشد
            $record = $this->record($account, $pnr);
            if ($record?->isTicketed()) {
                return $this->fromRecord($pnr, $record);
            }
            if ($error->error === NiraError::TotalPriceMismatch) {
                $total = $record?->totalPrice ?: null;
                continue;
            }
            if (! in_array($error->error, [NiraError::Transport, NiraError::UnexpectedResponse, NiraError::PnrAlreadyTicketed], true)) {
                break; // رد قطعی ایرلاین؛ تکرار فایده ندارد
            }
        }

        return [[], [], $error];
    }

    private function fromRecord(string $pnr, Pnr $record): array
    {
        $valid = array_values(array_filter($record->tickets, fn (array $t) => $t['status'] !== 'R'));

        return [
            array_map(fn (array $t) => ['name' => $t['name'], 'number' => $t['number']], $valid),
            ['PNR' => $pnr, 'Tickets' => $record->tickets],
            null,
        ];
    }

    private function record(NiraAccount $account, string $pnr): ?Pnr
    {
        try {
            return $this->queries->pnr($account, $pnr);
        } catch (NiraException $e) {
            report($e);

            return null;
        }
    }

    /**
     * ردیف هر مسافر به ترتیب آیتم‌ها (پردازشگر رفرنس به ترتیب مصرف می‌کند). بلیت با «نام» به مسافر وصل می‌شود؛
     * اگر نامی نخواند، باقی‌مانده‌ها مثل قبل به ترتیب معکوس پاسخ نیرا تخصیص داده می‌شوند.
     */
    private function rows(array $items, string $pnr, array $tickets): array
    {
        $numbers = [];
        $left = $tickets;
        foreach ($items as $index => $item) {
            foreach ($left as $key => $ticket) {
                if ($this->sameName($ticket['name'], $item['passenger'])) {
                    $numbers[$index] = $ticket['number'];
                    unset($left[$key]);
                    break;
                }
            }
        }
        $unmatched = array_diff(array_keys($items), array_keys($numbers));
        if ($unmatched !== [] && $left !== []) {
            report(new RuntimeException("Nira ticket names do not match passengers, PNR {$pnr}"));
            $left = array_reverse($left);
            foreach ($unmatched as $index) {
                if ($left === []) {
                    break;
                }
                $numbers[$index] = array_shift($left)['number'];
            }
        }

        $rows = [];
        foreach ($items as $index => $item) {
            $online = $item['online'];
            if (! isset($numbers[$index])) {
                $rows[] = ['Status' => false, 'Message' => (string) __('nira.sales.issue_failed', ['pnr' => $pnr])];
                continue;
            }
            $rows[] = [
                'Status' => true,
                'DepartureSegment' => [
                    'PNR' => ['Service' => $pnr, 'Original' => $pnr],
                    'Origin' => ['Iata' => $online['Origin']['Iata']['iata'], 'Terminal' => $online['Origin']['Terminal'] ?? false],
                    'Destination' => ['Iata' => $online['Destination']['Iata']['iata'], 'Terminal' => $online['Destination']['Terminal'] ?? false],
                    'FlightDateTime' => $online['DepartureDateTime'],
                    'LocalTicketNumber' => null,
                    'OriginalTicketNumber' => $numbers[$index],
                    'FlightNumber' => $online['FlightNumber'],
                    'Description' => trim(($online['Classes']['CancelationPolicy'] ?? '') . ' ' . ($online['Classes']['BookingPolicy'] ?? '')),
                ],
                'ReturningSegment' => false,
            ];
        }

        return $rows;
    }

    /** نام نیرا «LAST/FIRSTMR» */
    private function sameName(string $ticketName, array $passenger): bool
    {
        [$last, $first] = array_pad(explode('/', $ticketName, 2), 2, '');
        $clean = fn (string $v) => strtoupper((string) preg_replace('/[^A-Za-z]/', '', $v));
        $expected = $clean((string) ($passenger['name_en'] ?? ''));
        if ($expected === '' || $clean($last) !== $clean((string) ($passenger['lastname_en'] ?? ''))) {
            return false;
        }
        $given = $clean($first);

        return $given === $expected
            || (str_starts_with($given, $expected) && preg_match('/^(MR|MS|MRS|MISS|MSTR|CHD|INF)+$/', substr($given, strlen($expected))) === 1);
    }

    /** اگر جمع PNR از نرخ فروخته‌شده بیشتر شده باشد فقط ثبت می‌شود (پول مشتری گرفته شده است) */
    private function watchPrice(string $pnr, array $items, ?int $total): void
    {
        $expected = 0;
        foreach ($items as $item) {
            $birth = $this->date($item['passenger']['birthday'] ?? null);
            $years = $birth === null ? 30 : (int) date_create($birth)->diff(date_create(substr((string) $item['online']['DepartureDateTime'], 0, 10)))->y;
            $group = $years < 2 ? 'Infant' : ($years < 12 ? 'Child' : 'Adult');
            $price = (int) ($item['online']['Classes']['BaseData']['Financial'][$group]['TotalFare'] ?? 0);
            if ($price <= 0) {
                return;
            }
            $expected += $price;
        }
        if ($total !== null && $total > $expected) {
            report(new RuntimeException("Nira price increased before issue, PNR {$pnr}: sold {$expected}, airline {$total}"));
        }
    }

    private function passenger(array $p): Passenger
    {
        $countryId = (int) ($p['citizenship']['id'] ?? 0);
        $nationality = $countryId === self::IRAN ? 'IRN' : strtoupper((string) Country::query()->where('id', $countryId)->value('alpha3'));

        return new Passenger(
            str_replace(' ', '', (string) ($p['name_en'] ?? '')),
            str_replace(' ', '', (string) ($p['lastname_en'] ?? '')),
            ! empty($p['sex']) ? 'M' : 'F',
            (string) $this->date($p['birthday'] ?? null),
            $nationality,
            (string) Functions::convertToEnglish((string) ($p['national_code'] ?? '')) ?: null,
            str_replace(' ', '', (string) ($p['pass_code'] ?? '')) ?: null,
            $nationality ?: null,
            $this->date($p['pass_ex'] ?? null),
        );
    }

    private function date(mixed $value): ?string
    {
        return empty($value) ? null : Functions::convertToEnDate((string) $value);
    }

    /** @return list<string> */
    private function contacts(array $passenger, ?string $officeEmail): array
    {
        $mobile = (string) preg_replace('/(?!^\+)\D/', '', (string) Functions::convertToEnglish((string) ($passenger['phone_number'] ?? '')));
        $email = (string) (($passenger['email'] ?? '') ?: $officeEmail);

        return array_values(array_filter([
            preg_match('/^\+?\d{8,15}$/', $mobile) ? $mobile : null,
            filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
        ]));
    }

    /** @return list<string> کلاس‌های مخصوص اتباع؛ در دسترس نبودن فهرست فروش را متوقف نمی‌کند (خود نیرا رد می‌کند) */
    private function foreignClasses(NiraAccount $account, bool $domestic): array
    {
        if (! $domestic) {
            return [];
        }
        try {
            return $this->queries->foreignNationalClasses($account);
        } catch (NiraException) {
            return [];
        }
    }

    private function alert(mixed $branch, string $key, array $replace): void
    {
        rescue(function () use ($branch, $key, $replace) {
            $office = Office::query()->find((int) str_replace('b2c-', '', (string) $branch) ?: 1, ['id', 'support']);
            if ($office?->support) {
                SendNotification::dispatch([
                    'type' => 'alert',
                    'to' => (string) $office->support,
                    'body' => (string) __("nira.alert.{$key}", $replace),
                    'branch' => $office->id,
                ]);
            }
        });
    }

    private function lockFailed(string $message): array
    {
        return ['Status' => false, 'Time' => time(), 'Service' => 'nira', 'Code' => 1108, 'Message' => $message];
    }

    private function issueFailed(string $message): array
    {
        return ['Status' => false, 'Service' => 'nira', 'Code' => '1102', 'Message' => $message];
    }
}
