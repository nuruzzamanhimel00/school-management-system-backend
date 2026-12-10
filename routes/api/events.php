<?php

use App\Http\Controllers\Api\V1\Admin\Events\EventController;
use App\Http\Controllers\Api\V1\Events\SchoolEventController;
use Illuminate\Support\Facades\Route;

/*
 * School events (spec §18). The panel paths are `school-events` because `events` there already returns
 * the academic calendar.
 * Required inside the `v1` group of routes/api.php. Contract: docs/api-spec.md §3E.8.
 */

Route::middleware(['auth:sanctum', 'active', 'panel:admin', 'throttle:api'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('events', [EventController::class, 'index'])->middleware('can:events.events.read')->name('events.index');
    Route::post('events', [EventController::class, 'store'])->middleware('can:events.events.create')->name('events.store');
    Route::get('events/{id}', [EventController::class, 'show'])->whereNumber('id')->middleware('can:events.events.read')->name('events.show');
    Route::match(['put', 'post'], 'events/{id}', [EventController::class, 'update'])->whereNumber('id')->middleware('can:events.events.update')->name('events.update');
    Route::delete('events/{id}', [EventController::class, 'destroy'])->whereNumber('id')->middleware('can:events.events.delete')->name('events.destroy');
    Route::post('events/{id}/publish', [EventController::class, 'publish'])->whereNumber('id')->middleware('can:events.events.update')->name('events.publish');
    Route::post('events/{id}/unpublish', [EventController::class, 'unpublish'])->whereNumber('id')->middleware('can:events.events.update')->name('events.unpublish');
    Route::post('events/{id}/announce', [EventController::class, 'announce'])->whereNumber('id')->middleware(['can:events.events.update', 'can:communication.notices.create'])->name('events.announce');
});

foreach (['student', 'teacher', 'parent'] as $panel) {
    Route::middleware(['auth:sanctum', 'active', "panel:$panel", 'throttle:api'])->prefix($panel)->name("$panel.")->group(function (): void {
        Route::get('school-events', [SchoolEventController::class, 'index'])->name('school-events.index');
        Route::get('school-events/{id}', [SchoolEventController::class, 'show'])->whereNumber('id')->name('school-events.show');
    });
}
