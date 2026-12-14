<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors;

use RuntimeException;

/** داده‌ی رزرو قواعد نیرا را رعایت نمی‌کند؛ هیچ درخواستی به ایرلاین نرفته است. */
final class NiraValidationException extends RuntimeException
{
    /** @param list<array{rule:string, passenger:int|null}> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Nira reservation data invalid: ' . implode(', ', array_map(
            fn (array $e) => $e['rule'] . ($e['passenger'] === null ? '' : '#' . $e['passenger']),
            $errors,
        )));
    }

    /** @return list<string> */
    public function userMessages(): array
    {
        return array_map(
            fn (array $e) => __('nira.rules.' . $e['rule'], ['passenger' => $e['passenger'] ?? '']),
            $this->errors,
        );
    }
}
