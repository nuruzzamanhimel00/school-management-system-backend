<?php

use App\Http\Controllers\Api\V1\Admin\Learning as AdminLearning;
use App\Http\Controllers\Api\V1\ParentPanel\HomeworkController as ParentHomeworkController;
use App\Http\Controllers\Api\V1\ParentPanel\LessonController as ParentLessonController;
use App\Http\Controllers\Api\V1\StudentPanel\HomeworkController as StudentHomeworkController;
use App\Http\Controllers\Api\V1\StudentPanel\LessonController as StudentLessonController;
use App\Http\Controllers\Api\V1\Teacher;
use Illuminate\Support\Facades\Route;

/*
 * Chapters, lessons and homework for every panel.
 * Required inside the `v1` group of routes/api.php. Contract: docs/api-spec.md §3C.
 */

Route::middleware(['auth:sanctum', 'active', 'panel:admin', 'throttle:api'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('chapters', [AdminLearning\ChapterController::class, 'index'])->middleware('can:lessons.lessons.read')->name('chapters.index');
    Route::post('chapters', [AdminLearning\ChapterController::class, 'store'])->middleware('can:lessons.lessons.create')->name('chapters.store');
    Route::put('chapters/{id}', [AdminLearning\ChapterController::class, 'update'])->whereNumber(['id'])->middleware('can:lessons.lessons.update')->name('chapters.update');
    Route::delete('chapters/{id}', [AdminLearning\ChapterController::class, 'destroy'])->whereNumber(['id'])->middleware('can:lessons.lessons.delete')->name('chapters.destroy');
    Route::post('chapters/{id}/topics', [AdminLearning\ChapterController::class, 'storeTopic'])->whereNumber(['id'])->middleware('can:lessons.lessons.create')->name('chapters.topics.store');
    Route::put('topics/{id}', [AdminLearning\ChapterController::class, 'updateTopic'])->whereNumber(['id'])->middleware('can:lessons.lessons.update')->name('topics.update');
    Route::delete('topics/{id}', [AdminLearning\ChapterController::class, 'destroyTopic'])->whereNumber(['id'])->middleware('can:lessons.lessons.delete')->name('topics.destroy');
    Route::get('lessons', [AdminLearning\LessonController::class, 'index'])->middleware('can:lessons.lessons.read')->name('lessons.index');
    Route::post('lessons', [AdminLearning\LessonController::class, 'store'])->middleware('can:lessons.lessons.create')->name('lessons.store');
    Route::get('lessons/{id}', [AdminLearning\LessonController::class, 'show'])->whereNumber(['id'])->middleware('can:lessons.lessons.read')->name('lessons.show');
    Route::match(['put', 'patch'], 'lessons/{id}', [AdminLearning\LessonController::class, 'update'])->whereNumber(['id'])->middleware('can:lessons.lessons.update')->name('lessons.update');
    Route::delete('lessons/{id}', [AdminLearning\LessonController::class, 'destroy'])->whereNumber(['id'])->middleware('can:lessons.lessons.delete')->name('lessons.destroy');
    Route::get('lessons/{id}/progress', [AdminLearning\LessonController::class, 'progress'])->whereNumber(['id'])->middleware('can:lessons.lessons.read')->name('lessons.progress');
    Route::post('lessons/{id}/materials', [AdminLearning\LessonController::class, 'storeMaterial'])->whereNumber(['id'])->middleware('can:lessons.lessons.update')->name('lessons.materials.store');
    Route::delete('lessons/{id}/materials/{material}', [AdminLearning\LessonController::class, 'destroyMaterial'])->whereNumber(['id', 'material'])->middleware('can:lessons.lessons.update')->name('lessons.materials.destroy');
    Route::get('lessons/{id}/materials/{material}/download', [AdminLearning\LessonController::class, 'downloadMaterial'])->whereNumber(['id', 'material'])->middleware('can:lessons.lessons.read')->name('lessons.materials.download');
    Route::get('homeworks', [AdminLearning\HomeworkController::class, 'index'])->middleware('can:lessons.homeworks.read')->name('homeworks.index');
    Route::post('homeworks', [AdminLearning\HomeworkController::class, 'store'])->middleware('can:lessons.homeworks.create')->name('homeworks.store');
    Route::get('homeworks/{id}', [AdminLearning\HomeworkController::class, 'show'])->whereNumber(['id'])->middleware('can:lessons.homeworks.read')->name('homeworks.show');
    Route::match(['put', 'patch'], 'homeworks/{id}', [AdminLearning\HomeworkController::class, 'update'])->whereNumber(['id'])->middleware('can:lessons.homeworks.update')->name('homeworks.update');
    Route::delete('homeworks/{id}', [AdminLearning\HomeworkController::class, 'destroy'])->whereNumber(['id'])->middleware('can:lessons.homeworks.delete')->name('homeworks.destroy');
    Route::post('homeworks/{id}/documents', [AdminLearning\HomeworkController::class, 'storeDocument'])->whereNumber(['id'])->middleware('can:lessons.homeworks.update')->name('homeworks.documents.store');
    Route::delete('homeworks/{id}/documents/{document}', [AdminLearning\HomeworkController::class, 'destroyDocument'])->whereNumber(['id', 'document'])->middleware('can:lessons.homeworks.update')->name('homeworks.documents.destroy');
    Route::get('homeworks/{id}/documents/{document}/download', [AdminLearning\HomeworkController::class, 'downloadDocument'])->whereNumber(['id', 'document'])->middleware('can:lessons.homeworks.read')->name('homeworks.documents.download');
    Route::get('homeworks/{id}/submissions', [AdminLearning\HomeworkController::class, 'submissions'])->whereNumber(['id'])->middleware('can:lessons.homeworks.read')->name('homeworks.submissions.index');
    Route::put('homeworks/{id}/submissions/{submission}', [AdminLearning\HomeworkController::class, 'grade'])->whereNumber(['id', 'submission'])->middleware('can:lessons.homeworks.update')->name('homeworks.submissions.grade');
    Route::get('homeworks/{id}/submissions/{submission}/documents/{document}/download', [AdminLearning\HomeworkController::class, 'downloadSubmissionDocument'])->whereNumber(['id', 'submission', 'document'])->middleware('can:lessons.homeworks.read')->name('homeworks.submissions.documents.download');
});

Route::middleware(['auth:sanctum', 'active', 'panel:teacher', 'throttle:api'])->prefix('teacher')->name('teacher.')->group(function (): void {
    Route::get('chapters', [Teacher\ChapterController::class, 'index'])->name('chapters.index');
    Route::post('chapters', [Teacher\ChapterController::class, 'store'])->name('chapters.store');
    Route::put('chapters/{id}', [Teacher\ChapterController::class, 'update'])->whereNumber(['id'])->name('chapters.update');
    Route::delete('chapters/{id}', [Teacher\ChapterController::class, 'destroy'])->whereNumber(['id'])->name('chapters.destroy');
    Route::post('chapters/{id}/topics', [Teacher\ChapterController::class, 'storeTopic'])->whereNumber(['id'])->name('chapters.topics.store');
    Route::put('topics/{id}', [Teacher\ChapterController::class, 'updateTopic'])->whereNumber(['id'])->name('topics.update');
    Route::delete('topics/{id}', [Teacher\ChapterController::class, 'destroyTopic'])->whereNumber(['id'])->name('topics.destroy');
    Route::get('lessons', [Teacher\LessonController::class, 'index'])->name('lessons.index');
    Route::post('lessons', [Teacher\LessonController::class, 'store'])->name('lessons.store');
    Route::get('lessons/{id}', [Teacher\LessonController::class, 'show'])->whereNumber(['id'])->name('lessons.show');
    Route::match(['put', 'patch'], 'lessons/{id}', [Teacher\LessonController::class, 'update'])->whereNumber(['id'])->name('lessons.update');
    Route::delete('lessons/{id}', [Teacher\LessonController::class, 'destroy'])->whereNumber(['id'])->name('lessons.destroy');
    Route::get('lessons/{id}/progress', [Teacher\LessonController::class, 'progress'])->whereNumber(['id'])->name('lessons.progress');
    Route::post('lessons/{id}/materials', [Teacher\LessonController::class, 'storeMaterial'])->whereNumber(['id'])->name('lessons.materials.store');
    Route::delete('lessons/{id}/materials/{material}', [Teacher\LessonController::class, 'destroyMaterial'])->whereNumber(['id', 'material'])->name('lessons.materials.destroy');
    Route::get('lessons/{id}/materials/{material}/download', [Teacher\LessonController::class, 'downloadMaterial'])->whereNumber(['id', 'material'])->name('lessons.materials.download');
    Route::get('homeworks', [Teacher\HomeworkController::class, 'index'])->name('homeworks.index');
    Route::post('homeworks', [Teacher\HomeworkController::class, 'store'])->name('homeworks.store');
    Route::get('homeworks/{id}', [Teacher\HomeworkController::class, 'show'])->whereNumber(['id'])->name('homeworks.show');
    Route::match(['put', 'patch'], 'homeworks/{id}', [Teacher\HomeworkController::class, 'update'])->whereNumber(['id'])->name('homeworks.update');
    Route::delete('homeworks/{id}', [Teacher\HomeworkController::class, 'destroy'])->whereNumber(['id'])->name('homeworks.destroy');
    Route::post('homeworks/{id}/documents', [Teacher\HomeworkController::class, 'storeDocument'])->whereNumber(['id'])->name('homeworks.documents.store');
    Route::delete('homeworks/{id}/documents/{document}', [Teacher\HomeworkController::class, 'destroyDocument'])->whereNumber(['id', 'document'])->name('homeworks.documents.destroy');
    Route::get('homeworks/{id}/documents/{document}/download', [Teacher\HomeworkController::class, 'downloadDocument'])->whereNumber(['id', 'document'])->name('homeworks.documents.download');
    Route::get('homeworks/{id}/submissions', [Teacher\HomeworkController::class, 'submissions'])->whereNumber(['id'])->name('homeworks.submissions.index');
    Route::put('homeworks/{id}/submissions/{submission}', [Teacher\HomeworkController::class, 'grade'])->whereNumber(['id', 'submission'])->name('homeworks.submissions.grade');
    Route::get('homeworks/{id}/submissions/{submission}/documents/{document}/download', [Teacher\HomeworkController::class, 'downloadSubmissionDocument'])->whereNumber(['id', 'submission', 'document'])->name('homeworks.submissions.documents.download');
});

Route::middleware(['auth:sanctum', 'active', 'panel:student', 'throttle:api'])->prefix('student')->name('student.')->group(function (): void {
    Route::get('lessons', [StudentLessonController::class, 'index'])->name('lessons.index');
    Route::get('lessons/{id}', [StudentLessonController::class, 'show'])->whereNumber('id')->name('lessons.show');
    Route::post('lessons/{id}/complete', [StudentLessonController::class, 'complete'])->whereNumber('id')->name('lessons.complete');
    Route::delete('lessons/{id}/complete', [StudentLessonController::class, 'uncomplete'])->whereNumber('id')->name('lessons.uncomplete');
    Route::get('lessons/{id}/materials/{material}/download', [StudentLessonController::class, 'download'])->whereNumber(['id', 'material'])->name('lessons.materials.download');
    Route::get('homeworks', [StudentHomeworkController::class, 'index'])->name('homeworks.index');
    Route::get('homeworks/{id}', [StudentHomeworkController::class, 'show'])->whereNumber('id')->name('homeworks.show');
    Route::post('homeworks/{id}/submit', [StudentHomeworkController::class, 'submit'])->whereNumber('id')->name('homeworks.submit');
    Route::get('homeworks/{id}/documents/{document}/download', [StudentHomeworkController::class, 'downloadDocument'])->whereNumber(['id', 'document'])->name('homeworks.documents.download');
    Route::get('homeworks/{id}/submission/documents/{document}/download', [StudentHomeworkController::class, 'downloadSubmissionDocument'])->whereNumber(['id', 'document'])->name('homeworks.submission.documents.download');
});

Route::middleware(['auth:sanctum', 'active', 'panel:parent', 'throttle:api'])->prefix('parent')->name('parent.')->group(function (): void {
    Route::get('children/{child}/lessons', [ParentLessonController::class, 'index'])->whereNumber('child')->name('children.lessons.index');
    Route::get('children/{child}/lessons/{id}', [ParentLessonController::class, 'show'])->whereNumber(['child', 'id'])->name('children.lessons.show');
    Route::get('children/{child}/lessons/{id}/materials/{material}/download', [ParentLessonController::class, 'download'])->whereNumber(['child', 'id', 'material'])->name('children.lessons.materials.download');
    Route::get('children/{child}/homeworks', [ParentHomeworkController::class, 'index'])->whereNumber('child')->name('children.homeworks.index');
    Route::get('children/{child}/homeworks/{id}', [ParentHomeworkController::class, 'show'])->whereNumber(['child', 'id'])->name('children.homeworks.show');
    Route::get('children/{child}/homeworks/{id}/documents/{document}/download', [ParentHomeworkController::class, 'downloadDocument'])->whereNumber(['child', 'id', 'document'])->name('children.homeworks.documents.download');
});
