<?php

use App\Services\Notify\Http\Controllers\NotifyReportController;
use App\Services\Notify\Http\Controllers\NotifyTypeController;
use Illuminate\Support\Facades\Route;

/* prefix: api/v2/notify */
Route::middleware(['authWithJwt', 'operator.branch'])->group(function () {
    // مدیر فنی: تعریف گزارش‌ها
    Route::apiResource('types', NotifyTypeController::class)
        ->except('update')
        ->parameters(['types' => 'id'])
        ->whereNumber('id')
        ->names('notify.types');
    Route::put('types/{id}', [NotifyTypeController::class, 'update'])->whereNumber('id');

    // اپراتور: گزارش‌های خودش
    Route::get('reports', [NotifyReportController::class, 'index']);
    Route::put('reports/{id}', [NotifyReportController::class, 'update'])->whereNumber('id');
    Route::post('reports/{id}/send', [NotifyReportController::class, 'send'])->whereNumber('id');
});
