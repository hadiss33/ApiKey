<?php

namespace App\Services\Mcp;

use App\Services\Mcp\Assistant\AiChatClient;
use App\Services\Mcp\Assistant\Http\OperatorChatController;
use App\Services\Mcp\Assistant\IrnotiChatClient;
use App\Services\Mcp\Http\McpController;
use App\Services\Mcp\Http\TokenController;
use App\Services\Mcp\Weather\MetNorwayProvider;
use App\Services\Mcp\Weather\WeatherProvider;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class McpServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // کلیدهای تعریف‌نشده در config/mcp.php از پیش‌فرض ماژول می‌آیند
        $this->mergeConfigFrom(__DIR__ . '/config.php', 'mcp');

        $this->app->bind(WeatherProvider::class, MetNorwayProvider::class);
        $this->app->bind(AiChatClient::class, IrnotiChatClient::class);
    }

    public function boot(): void
    {
        $this->callAfterResolving('translator', fn($translator) => $translator->getLoader()->addPath(__DIR__ . '/lang'));

        // مایگریشن عمداً خودکار نیست: php artisan migrate --path=app/Services/Mcp/Database/migrations

        // مدیریت توکن: اپراتور واردشده‌ی همان شعبه
        Route::middleware(['console_api', 'authWithJwt', 'operator.branch'])
            ->prefix('api/v2/mcp/tokens')
            ->controller(TokenController::class)
            ->group(function () {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::delete('{id}', 'destroy')->whereNumber('id');
            });

        // چت اپراتور پنل
        Route::middleware(['console_api', 'authWithJwt', 'operator.branch', 'throttle:12,1'])
            ->post('api/v2/mcp/chat', OperatorChatController::class);

        // سرور MCP: بدون دامنه/IP/JWT؛ احراز هویت فقط با توکن MCP داخل کنترلر
        Route::match(['GET', 'POST', 'DELETE'], 'api/v2/mcp', McpController::class);
    }
}
