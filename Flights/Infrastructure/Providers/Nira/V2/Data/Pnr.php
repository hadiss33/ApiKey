<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data;

/** خروجی RT */
final class Pnr
{
    /**
     * @param list<array<string, mixed>> $segments
     * @param list<array{first:string, last:string, type:string}> $passengers
     * @param list<array{name:string, number:string, status:string}> $tickets
     */
    public function __construct(
        public readonly string $status,
        public readonly array $segments,
        public readonly array $passengers,
        public readonly array $tickets,
        public readonly ?int $totalPrice,
    ) {
    }

    /**
     * برای همه‌ی مسافرها بلیط معتبر دارد. شماره‌ی بلیط در PNR لغوشده هم می‌ماند، پس وضعیت هم لازم است
     * (روی سرویس واقعی دیده شد: Status=CANCELLED و ETStatus=R = استردادشده).
     */
    public function isTicketed(): bool
    {
        $valid = array_filter($this->tickets, fn (array $ticket) => $ticket['status'] !== 'R');

        return $this->status === 'ACTIVE' && $valid !== [] && count($valid) >= count($this->passengers);
    }
}
