<?php

namespace App\Services\Mcp\Assistant;

/** پیام = کلید lang؛ کد = وضعیت HTTP */
class AssistantException extends \RuntimeException
{
    public function __construct(string $key, int $status = 503)
    {
        parent::__construct($key, $status);
    }
}
