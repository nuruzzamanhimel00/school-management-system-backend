<?php

use App\Http\Controllers\Api\V1\Admin\Results\GradeScaleController;
use App\Http\Controllers\Api\V1\Admin\Results\ResultController;
use App\Http\Controllers\Api\V1\ParentPanel\ResultController as ParentResultController;
use App\Http\Controllers\Api\V1\Student\ResultController as StudentResultController;
use App\Http\Controllers\Api\V1\Teacher\ResultController as TeacherResultController;
use Illuminate\Support\Facades\Route;

/*
 * Grade scales and results for every panel.
 * Required inside the `v1` group of routes/api.php. Contract: docs/api-spec.md §3D.4–3D.6.
 */

Route::middleware(['auth:sanctum', 'active', 'panel:admin', 'throttle:api'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('grade-scales', [GradeScaleController::class, 'index'])->middleware('can:results.grading.read')->name('grade-scales.index');
    Route::post('grade-scales', [GradeScaleController::class, 'store'])->middleware('can:results.grading.create')->name('grade-scales.store');
    Route::get('grade-scales/{id}', [GradeScaleController::class, 'show'])->whereNumber('id')->middleware('can:results.grading.read')->name('grade-scales.show');
    Route::put('grade-scales/{id}', [GradeScaleController::class, 'update'])->whereNumber('id')->middleware('can:results.grading.update')->name('grade-scales.update');
    Route::delete('grade-scales/{id}', [GradeScaleController::class, 'destroy'])->whereNumber('id')->middleware('can:results.grading.delete')->name('grade-scales.destroy');

    Route::get('results/exams', [ResultController::class, 'exams'])->middleware('can:results.processing.read')->name('results.exams');
    Route::get('results/records/{id}', [ResultController::class, 'record'])->whereNumber('id')->middleware('can:results.processing.read')->name('results.record');
    Route::get('results/students/{student}', [ResultController::class, 'student'])->whereNumber('student')->middleware('can:results.processing.read')->name('results.student');
    Route::get('results/{exam}/summary', [ResultController::class, 'summary'])->whereNumber('exam')->middleware('can:results.processing.read')->name('results.summary');
    Route::get('results/{exam}/merit-list', [ResultController::class, 'meritList'])->whereNumber('exam')->middleware('can:results.processing.read')->name('results.merit-list');
    Route::get('results/{exam}', [ResultController::class, 'index'])->whereNumber('exam')->middleware('can:results.processing.read')->name('results.index');
    Route::post('results/{exam}/process', [ResultController::class, 'process'])->whereNumber('exam')->middleware('can:results.processing.create')->name('results.process');
    Route::post('results/{exam}/approve', [ResultController::class, 'approve'])->whereNumber('exam')->middleware('can:results.processing.approve')->name('results.approve');
    Route::post('results/{exam}/publish', [ResultController::class, 'publish'])->whereNumber('exam')->middleware('can:results.processing.publish')->name('results.publish');
    Route::post('results/{exam}/reopen', [ResultController::class, 'reopen'])->whereNumber('exam')->middleware('can:results.processing.publish')->name('results.reopen');
});

Route::middleware(['auth:sanctum', 'active', 'panel:student', 'throttle:api'])->prefix('student')->name('student.')->group(function (): void {
    Route::get('results', [StudentResultController::class, 'index'])->name('results.index');
    Route::get('results/{id}', [StudentResultController::class, 'show'])->whereNumber('id')->name('results.show');
});

Route::middleware(['auth:sanctum', 'active', 'panel:parent', 'throttle:api'])->prefix('parent')->name('parent.')->group(function (): void {
    Route::get('children/{child}/results', [ParentResultController::class, 'index'])->whereNumber('child')->name('children.results.index');
    Route::get('children/{child}/results/{id}', [ParentResultController::class, 'show'])->whereNumber(['child', 'id'])->name('children.results.show');
});

Route::middleware(['auth:sanctum', 'active', 'panel:teacher', 'throttle:api'])->prefix('teacher')->name('teacher.')->group(function (): void {
    Route::get('results/exams', [TeacherResultController::class, 'exams'])->name('results.exams');
    Route::get('results', [TeacherResultController::class, 'index'])->name('results.index');
});
