<?php

// Required inside the `v1` group of routes/api.php. Contract: docs/api-spec.md §3F.7.

use App\Enums\WebsiteSectionKey;
use App\Http\Controllers\Api\V1\Admin\Website\AdmissionCircularController;
use App\Http\Controllers\Api\V1\Admin\Website\ContactMessageController;
use App\Http\Controllers\Api\V1\Admin\Website\GalleryController;
use App\Http\Controllers\Api\V1\Admin\Website\NewsController;
use App\Http\Controllers\Api\V1\Admin\Website\SectionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'panel:admin', 'throttle:api'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('website/sections', [SectionController::class, 'index'])->middleware('can:website.content.read')->name('website.sections.index');
    Route::get('website/sections/{key}', [SectionController::class, 'show'])
        ->whereIn('key', WebsiteSectionKey::values())->middleware('can:website.content.read')->name('website.sections.show');
    Route::match(['put', 'post'], 'website/sections/{key}', [SectionController::class, 'update'])
        ->whereIn('key', WebsiteSectionKey::values())->middleware('can:website.content.update')->name('website.sections.update');

    Route::get('news', [NewsController::class, 'index'])->middleware('can:website.news.read')->name('news.index');
    Route::get('news/{id}', [NewsController::class, 'show'])->whereNumber('id')->middleware('can:website.news.read')->name('news.show');
    Route::post('news', [NewsController::class, 'store'])->middleware('can:website.news.create')->name('news.store');
    Route::match(['put', 'post'], 'news/{id}', [NewsController::class, 'update'])->whereNumber('id')->middleware('can:website.news.update')->name('news.update');
    Route::delete('news/{id}', [NewsController::class, 'destroy'])->whereNumber('id')->middleware('can:website.news.delete')->name('news.destroy');
    Route::post('news/{id}/publish', [NewsController::class, 'publish'])->whereNumber('id')->middleware('can:website.news.update')->name('news.publish');
    Route::post('news/{id}/unpublish', [NewsController::class, 'unpublish'])->whereNumber('id')->middleware('can:website.news.update')->name('news.unpublish');

    Route::get('gallery/albums', [GalleryController::class, 'index'])->middleware('can:website.gallery.read')->name('gallery.albums.index');
    Route::get('gallery/albums/{id}', [GalleryController::class, 'show'])->whereNumber('id')->middleware('can:website.gallery.read')->name('gallery.albums.show');
    Route::post('gallery/albums', [GalleryController::class, 'store'])->middleware('can:website.gallery.create')->name('gallery.albums.store');
    Route::put('gallery/albums/{id}', [GalleryController::class, 'update'])->whereNumber('id')->middleware('can:website.gallery.update')->name('gallery.albums.update');
    Route::delete('gallery/albums/{id}', [GalleryController::class, 'destroy'])->whereNumber('id')->middleware('can:website.gallery.delete')->name('gallery.albums.destroy');
    Route::post('gallery/albums/{id}/photos', [GalleryController::class, 'addPhotos'])->whereNumber('id')->middleware('can:website.gallery.update')->name('gallery.albums.photos.store');
    Route::delete('gallery/albums/{id}/photos/{photo}', [GalleryController::class, 'deletePhoto'])
        ->whereNumber('id')->whereNumber('photo')->middleware('can:website.gallery.delete')->name('gallery.albums.photos.destroy');

    Route::get('contact-messages', [ContactMessageController::class, 'index'])->middleware('can:website.messages.read')->name('contact-messages.index');
    Route::get('contact-messages/{id}', [ContactMessageController::class, 'show'])->whereNumber('id')->middleware('can:website.messages.read')->name('contact-messages.show');
    Route::put('contact-messages/{id}/status', [ContactMessageController::class, 'status'])->whereNumber('id')->middleware('can:website.messages.update')->name('contact-messages.status');
    Route::delete('contact-messages/{id}', [ContactMessageController::class, 'destroy'])->whereNumber('id')->middleware('can:website.messages.delete')->name('contact-messages.destroy');

    Route::get('admission-circulars', [AdmissionCircularController::class, 'index'])->middleware('can:website.circulars.read')->name('admission-circulars.index');
    Route::get('admission-circulars/{id}', [AdmissionCircularController::class, 'show'])->whereNumber('id')->middleware('can:website.circulars.read')->name('admission-circulars.show');
    Route::post('admission-circulars', [AdmissionCircularController::class, 'store'])->middleware('can:website.circulars.create')->name('admission-circulars.store');
    Route::put('admission-circulars/{id}', [AdmissionCircularController::class, 'update'])->whereNumber('id')->middleware('can:website.circulars.update')->name('admission-circulars.update');
    Route::delete('admission-circulars/{id}', [AdmissionCircularController::class, 'destroy'])->whereNumber('id')->middleware('can:website.circulars.delete')->name('admission-circulars.destroy');
});
