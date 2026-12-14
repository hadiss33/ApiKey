<?php

namespace App\Services\OTA\Cache\Application\DTOs;

use RuntimeException;

/** شکست درخواست تأمین‌کننده؛ requests تعداد درخواست‌هایی است که تا لحظه‌ی شکست زده شد (برای بودجه). پیام بدون اطلاعات حساب. */
final class FeedFailed extends RuntimeException
{
    public function __construct(string $message, public readonly int $requests = 1)
    {
        parent::__construct($message);
    }
}
