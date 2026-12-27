<?php

namespace App\Services\Mcp;

/** آرگومان‌های مدل غیرقابل‌اعتمادند: کلید ناشناخته حذف، نوع و حدود اجباری. پیام‌ها برای مدل‌اند (انگلیسی). */
class ArgumentValidator
{
    private const MAX_STRING = 200;

    public function validate(array $params, array $raw): array
    {
        $out = [];

        foreach ($params as $name => $rule) {
            $value = $raw[$name] ?? null;

            if ($value === null || $value === '') {
                if (! empty($rule['required'])) {
                    throw new McpToolException("missing argument: {$name}");
                }

                continue;
            }

            if (! is_scalar($value)) {
                throw new McpToolException("argument {$name} must be a single value");
            }

            $out[$name] = $this->cast((string) $name, $rule, $value);

            if (isset($rule['enum']) && ! in_array($out[$name], $rule['enum'], false)) {
                throw new McpToolException("argument {$name} must be one of: " . implode(', ', $rule['enum']));
            }
        }

        return $out;
    }

    private function cast(string $name, array $rule, mixed $value): mixed
    {
        switch ($rule['type'] ?? 'string') {
            case 'integer':
            case 'number':
                $integer = ($rule['type'] === 'integer');
                $number = filter_var($value, $integer ? FILTER_VALIDATE_INT : FILTER_VALIDATE_FLOAT);

                if ($number === false || is_bool($value)) {
                    throw new McpToolException("argument {$name} must be " . ($integer ? 'an integer' : 'a number'));
                }

                if ((isset($rule['min']) && $number < $rule['min']) || (isset($rule['max']) && $number > $rule['max'])) {
                    throw new McpToolException("argument {$name} is out of range");
                }

                if (isset($rule['multiple_of']) && fmod((float) $number, (float) $rule['multiple_of']) !== 0.0) {
                    throw new McpToolException("argument {$name} must be a multiple of {$rule['multiple_of']}");
                }

                return $number;

            case 'boolean':
                if (! in_array($value, [true, false, 'true', 'false'], true)) {
                    throw new McpToolException("argument {$name} must be a boolean");
                }

                return $value === true || $value === 'true';

            case 'date':
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);

                if (! $date || $date->format('Y-m-d') !== (string) $value) {
                    throw new McpToolException("argument {$name} must be a date (YYYY-MM-DD)");
                }

                return (string) $value;

            default:
                $text = (string) $value;

                if (mb_strlen($text) > (int) ($rule['max_length'] ?? self::MAX_STRING)) {
                    throw new McpToolException("argument {$name} is too long");
                }

                return $text;
        }
    }
}
