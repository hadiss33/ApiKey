<?php

namespace App\Services\Mcp\Tools;

use App\Services\Mcp\McpIdentity;
use App\Services\Mcp\McpToolException;
use App\Services\Mcp\Weather\WeatherProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;

class WeatherTool implements ToolHandler
{
    /** پیش‌بینی سرویس حدود ۹ روز آینده است */
    private const HORIZON_DAYS = 8;

    public function __construct(private readonly WeatherProvider $weather) {}

    public function handle(array $args, McpIdentity $who): array
    {
        $from = Carbon::createFromFormat('Y-m-d', $args['from'])->startOfDay();
        $to = isset($args['to']) ? Carbon::createFromFormat('Y-m-d', $args['to'])->startOfDay() : $from->copy();
        $last = now()->startOfDay()->addDays(self::HORIZON_DAYS);

        if ($from->lt(now()->startOfDay()) || $from->gt($last) || $to->lt($from)) {
            throw new McpToolException('weather is only forecast from today to 8 days ahead');
        }

        try {
            $days = $this->weather->forecast($args['city'], $from->toDateString(), $to->min($last)->toDateString());
        } catch (RequestException|ConnectionException $e) {
            logger()->warning('MCP weather request failed', ['error' => class_basename($e)]);

            throw new McpToolException('the weather service is not available now');
        }

        if (! $days) {
            throw new McpToolException('city not found');
        }

        return ['city' => $args['city'], 'days' => $days, 'source' => 'MET Norway (CC BY 4.0)'];
    }
}
