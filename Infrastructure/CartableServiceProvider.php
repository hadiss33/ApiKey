<?php

namespace App\Services\Cartable\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * ریشه‌ی ترکیب سرویس کارتابل: ترجمه‌ها و روت‌های پنل داخل ماژول.
 * سرویس‌ها وابستگی بیرونی ندارند و کانتینر خودش آن‌ها را می‌سازد.
 * مایگریشن‌ها عمداً خودکار نیستند: php artisan migrate --path=app/Services/Cartable/Database/migrations
 */
class CartableServiceProvider extends ServiceProvider
{
    private const ROOT = __DIR__ . '/..';

    public function boot(): void
    {
        $this->callAfterResolving('translator', fn ($translator) => $translator->getLoader()->addPath(self::ROOT . '/lang'));

        Route::middleware('console_api')->prefix('api/v2/cartable')->group(self::ROOT . '/Presentation/routes.php');
    }
}
