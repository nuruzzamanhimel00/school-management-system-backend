<?php

// Required inside the `v1` group of routes/api.php. Contract: docs/api-spec.md §3F.8.
// No authentication: every route is rate limited and must also be listed in RouteGuardTest.

use App\Http\Controllers\Api\V1\PublicSite\AdmissionController;
use App\Http\Controllers\Api\V1\PublicSite\CmsController;
use App\Http\Controllers\Api\V1\PublicSite\ContactController;
use App\Http\Controllers\Api\V1\PublicSite\ContentController;
use Illuminate\Support\Facades\Route;

Route::prefix('public')->name('public.')->group(function (): void {
    Route::middleware('throttle:public')->group(function (): void {
        Route::get('site', [ContentController::class, 'site'])->name('site');
        Route::get('cms', [CmsController::class, 'show'])->name('cms');
        Route::get('teachers', [ContentController::class, 'teachers'])->name('teachers');
        Route::get('classes', [ContentController::class, 'classes'])->name('classes');

        Route::get('notices', [ContentController::class, 'notices'])->name('notices.index');
        Route::get('notices/{id}', [ContentController::class, 'notice'])->whereNumber('id')->name('notices.show');
        Route::get('notices/{id}/documents/{document}/download', [ContentController::class, 'noticeDocument'])
            ->whereNumber('id')->whereNumber('document')->name('notices.documents.download');

        Route::get('news', [ContentController::class, 'news'])->name('news.index');
        Route::get('news/{slug}', [ContentController::class, 'newsPost'])->name('news.show');

        Route::get('events', [ContentController::class, 'events'])->name('events.index');
        Route::get('events/{id}', [ContentController::class, 'event'])->whereNumber('id')->name('events.show');

        Route::get('gallery', [ContentController::class, 'gallery'])->name('gallery.index');
        Route::get('gallery/{id}', [ContentController::class, 'album'])->whereNumber('id')->name('gallery.show');

        Route::get('admission/circulars', [AdmissionController::class, 'circulars'])->name('admission.circulars');
        Route::get('admission/options', [AdmissionController::class, 'options'])->name('admission.options');
        Route::get('admission/applications/{applicationNo}', [AdmissionController::class, 'show'])->name('admission.applications.show');
    });

    Route::middleware('throttle:public-write')->group(function (): void {
        Route::post('admission/applications', [AdmissionController::class, 'store'])->name('admission.applications.store');
        Route::post('contact', [ContactController::class, 'store'])->name('contact');
    });
});
