<?php

namespace App\Services\OTA\Cache\Infrastructure\Persistence;

use App\Models\Airline;
use App\Models\Shared\Airport;

/**
 * تبدیل IATA ⇄ شناسه‌ی فرودگاه/ایرلاین با حافظه‌ی داخل پروسه (ورکر صف طولانی‌عمر است؛ داده‌ی پایه به‌ندرت عوض می‌شود).
 */
final class Lookup
{
    /** @var array<string, int|null> */
    private array $airportIds = [];

    /** @var array<int, string|null> */
    private array $airportIatas = [];

    /** @var array<string, int|null> */
    private array $airlineIds = [];

    public function airportId(string $iata): ?int
    {
        $iata = strtoupper(trim($iata));
        if ($iata === '') {
            return null;
        }

        if (! array_key_exists($iata, $this->airportIds)) {
            $id = Airport::query()->where('iata', $iata)->value('id');
            $this->airportIds[$iata] = $id === null ? null : (int) $id;
            if ($id !== null) {
                $this->airportIatas[(int) $id] = $iata;
            }
        }

        return $this->airportIds[$iata];
    }

    public function airportIata(int $id): ?string
    {
        if (! array_key_exists($id, $this->airportIatas)) {
            $iata = Airport::query()->whereKey($id)->value('iata');
            $this->airportIatas[$id] = $iata === null ? null : strtoupper((string) $iata);
        }

        return $this->airportIatas[$id];
    }

    public function airlineId(string $code): ?int
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return null;
        }

        if (! array_key_exists($code, $this->airlineIds)) {
            $id = Airline::query()->where('iata', $code)->orWhere('icao', $code)->value('id');
            $this->airlineIds[$code] = $id === null ? null : (int) $id;
        }

        return $this->airlineIds[$code];
    }
}
