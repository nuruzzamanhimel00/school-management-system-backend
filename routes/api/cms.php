<?php

// Required inside the `v1` group of routes/api.php. Contract: docs/api-spec.md §3F.11 (the public part is in public.php).

use App\Enums\CmsMenuLocation;
use App\Http\Controllers\Api\V1\Admin\Cms\CmsMenuController;
use App\Http\Controllers\Api\V1\Admin\Cms\CmsPageController;
use App\Http\Controllers\Api\V1\Admin\Cms\CmsResetController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'panel:admin', 'throttle:api'])->prefix('admin/cms')->name('admin.cms.')->group(function (): void {
    Route::get('pages', [CmsPageController::class, 'index'])->middleware('can:cms.pages.read')->name('pages.index');
    Route::get('pages/{slug}', [CmsPageController::class, 'show'])->where('slug', '[a-z0-9-]+')->middleware('can:cms.pages.read')->name('pages.show');
    Route::match(['put', 'post'], 'pages/{slug}', [CmsPageController::class, 'update'])->where('slug', '[a-z0-9-]+')->middleware('can:cms.pages.update')->name('pages.update');

    Route::get('menus/{location}', [CmsMenuController::class, 'show'])->whereIn('location', CmsMenuLocation::values())->middleware('can:cms.nav.read')->name('menus.show');
    Route::put('menus/{location}', [CmsMenuController::class, 'update'])->whereIn('location', CmsMenuLocation::values())->middleware('can:cms.nav.update')->name('menus.update');

    Route::post('reset', CmsResetController::class)->middleware('can:cms.pages.reset')->name('reset');
});
