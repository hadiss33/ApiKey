<?php

use App\Services\Cartable\Presentation\Controllers\DirectoryController;
use App\Services\Cartable\Presentation\Controllers\EngagementController;
use App\Services\Cartable\Presentation\Controllers\LetterController;
use App\Services\Cartable\Presentation\Controllers\WorkflowController;
use Illuminate\Support\Facades\Route;

/*
| کارتابل (prefix: api/v2/cartable، گروه console_api از CartableServiceProvider).
| همان آدرس‌هایی که فرانت از پروکسی قبلی (CartableMicroserviceController) صدا می‌زد.
| دسترسی و شعبه داخل سرویس‌ها بررسی می‌شود. نام روت‌ها قوانین اعتبارسنجی را انتخاب می‌کنند.
*/
Route::middleware(['authWithJwt'])->name('cartable.')->group(function () {
    // نامه‌ها
    Route::get('letters', [LetterController::class, 'index'])->name('letters.index');
    Route::post('letters', [LetterController::class, 'store'])->name('letters.store');
    Route::get('letters/{id}', [LetterController::class, 'show'])->whereNumber('id')->name('letters.show');
    Route::post('letters/{id}', [LetterController::class, 'update'])->whereNumber('id')->name('letters.update');
    Route::delete('letters/{id}', [LetterController::class, 'destroy'])->whereNumber('id')->name('letters.destroy');
    Route::post('letters/feedback/{id}', [EngagementController::class, 'feedback'])->whereNumber('id')->name('letters.feedback');

    // گردش نامه
    Route::post('letters/{id}/process', [WorkflowController::class, 'process'])->whereNumber('id')->name('letters.process');
    Route::post('letters/{id}/return_to', [WorkflowController::class, 'returnTo'])->whereNumber('id')->name('letters.return_to');

    // مراحل نامه
    Route::get('letter_steps', [WorkflowController::class, 'index'])->name('letter_steps.index');
    Route::post('letter_steps', [WorkflowController::class, 'store'])->name('letter_steps.store');
    Route::get('letter_steps/{id}', [WorkflowController::class, 'show'])->whereNumber('id')->name('letter_steps.show');
    Route::match(['put', 'patch'], 'letter_steps/{id}', [WorkflowController::class, 'update'])->whereNumber('id')->name('letter_steps.update');
    Route::delete('letter_steps/{id}', [WorkflowController::class, 'destroy'])->whereNumber('id')->name('letter_steps.destroy');

    // دسته‌ها
    Route::get('categories/mini-list', [DirectoryController::class, 'categoryMiniList'])->name('categories.mini_list');
    Route::get('categories', [DirectoryController::class, 'categories'])->name('categories.index');
    Route::post('categories', [DirectoryController::class, 'storeCategory'])->name('categories.store');
    Route::get('categories/{id}', [DirectoryController::class, 'showCategory'])->whereNumber('id')->name('categories.show');
    Route::match(['put', 'patch'], 'categories/{id}', [DirectoryController::class, 'updateCategory'])->whereNumber('id')->name('categories.update');
    Route::delete('categories/{id}', [DirectoryController::class, 'destroyCategory'])->whereNumber('id')->name('categories.destroy');

    // مراحل دسته
    Route::get('category_steps', [DirectoryController::class, 'categorySteps'])->name('category_steps.index');
    Route::post('category_steps', [DirectoryController::class, 'storeCategoryStep'])->name('category_steps.store');
    Route::get('category_steps/{id}', [DirectoryController::class, 'showCategoryStep'])->whereNumber('id')->name('category_steps.show');
    Route::match(['put', 'patch'], 'category_steps/{id}', [DirectoryController::class, 'updateCategoryStep'])->whereNumber('id')->name('category_steps.update');
    Route::delete('category_steps/{id}', [DirectoryController::class, 'destroyCategoryStep'])->whereNumber('id')->name('category_steps.destroy');

    // بلاک اسپم
    Route::get('spam_blocks', [EngagementController::class, 'index'])->name('spam_blocks.index');
    Route::post('spam_blocks', [EngagementController::class, 'store'])->name('spam_blocks.store');
    Route::get('spam_blocks/{id}', [EngagementController::class, 'show'])->whereNumber('id')->name('spam_blocks.show');
    Route::put('spam_blocks/{id}', [EngagementController::class, 'update'])->whereNumber('id')->name('spam_blocks.update');
    Route::delete('spam_blocks/{id}', [EngagementController::class, 'destroy'])->whereNumber('id')->name('spam_blocks.destroy');
    Route::post('spam_blocks/{id}/toggleStatus', [EngagementController::class, 'toggle'])->whereNumber('id')->name('spam_blocks.toggle');

    // سازمان‌ها
    Route::get('organizations/mini-list', [DirectoryController::class, 'organizationMiniList'])->name('organizations.mini_list');
    Route::get('organizations', [DirectoryController::class, 'organizations'])->name('organizations.index');
    Route::post('organizations', [DirectoryController::class, 'storeOrganization'])->name('organizations.store');
    Route::get('organizations/{id}', [DirectoryController::class, 'showOrganization'])->whereNumber('id')->name('organizations.show');
    Route::put('organizations/{id}', [DirectoryController::class, 'updateOrganization'])->whereNumber('id')->name('organizations.update');
    Route::delete('organizations/{id}', [DirectoryController::class, 'destroyOrganization'])->whereNumber('id')->name('organizations.destroy');
});
