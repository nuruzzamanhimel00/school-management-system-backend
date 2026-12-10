<?php

use App\Http\Controllers\Api\V1\Admin\OnlineExams as AdminOnlineExams;
use App\Http\Controllers\Api\V1\StudentPanel\LiveClassController as StudentLiveClassController;
use App\Http\Controllers\Api\V1\StudentPanel\OnlineExamController as StudentOnlineExamController;
use App\Http\Controllers\Api\V1\Teacher;
use Illuminate\Support\Facades\Route;

/*
 * Question bank, online exams and live classes.
 * Required inside the `v1` group of routes/api.php. Contract: docs/api-spec.md §3F.1–3F.4.
 */

Route::middleware(['auth:sanctum', 'active', 'panel:admin', 'throttle:api'])->prefix('admin')->name('admin.')->group(function (): void {
    $bank = AdminOnlineExams\QuestionBankController::class;
    $exams = AdminOnlineExams\OnlineExamController::class;
    $live = AdminOnlineExams\LiveClassController::class;

    Route::get('question-bank/options', [$bank, 'options'])->middleware('can:online_exams.questions.read')->name('question-bank.options');
    Route::get('question-categories', [$bank, 'categories'])->middleware('can:online_exams.questions.read')->name('question-categories.index');
    Route::post('question-categories', [$bank, 'storeCategory'])->middleware('can:online_exams.questions.create')->name('question-categories.store');
    Route::put('question-categories/{id}', [$bank, 'updateCategory'])->whereNumber(['id'])->middleware('can:online_exams.questions.update')->name('question-categories.update');
    Route::delete('question-categories/{id}', [$bank, 'destroyCategory'])->whereNumber(['id'])->middleware('can:online_exams.questions.delete')->name('question-categories.destroy');
    Route::get('questions', [$bank, 'index'])->middleware('can:online_exams.questions.read')->name('questions.index');
    Route::post('questions', [$bank, 'store'])->middleware('can:online_exams.questions.create')->name('questions.store');
    Route::get('questions/{id}', [$bank, 'show'])->whereNumber(['id'])->middleware('can:online_exams.questions.read')->name('questions.show');
    Route::match(['put', 'patch'], 'questions/{id}', [$bank, 'update'])->whereNumber(['id'])->middleware('can:online_exams.questions.update')->name('questions.update');
    Route::delete('questions/{id}', [$bank, 'destroy'])->whereNumber(['id'])->middleware('can:online_exams.questions.delete')->name('questions.destroy');

    Route::get('online-exams', [$exams, 'index'])->middleware('can:online_exams.exams.read')->name('online-exams.index');
    Route::post('online-exams', [$exams, 'store'])->middleware('can:online_exams.exams.create')->name('online-exams.store');
    Route::get('online-exams/{id}', [$exams, 'show'])->whereNumber(['id'])->middleware('can:online_exams.exams.read')->name('online-exams.show');
    Route::match(['put', 'patch'], 'online-exams/{id}', [$exams, 'update'])->whereNumber(['id'])->middleware('can:online_exams.exams.update')->name('online-exams.update');
    Route::delete('online-exams/{id}', [$exams, 'destroy'])->whereNumber(['id'])->middleware('can:online_exams.exams.delete')->name('online-exams.destroy');
    Route::put('online-exams/{id}/questions', [$exams, 'questions'])->whereNumber(['id'])->middleware('can:online_exams.exams.update')->name('online-exams.questions');
    Route::post('online-exams/{id}/publish', [$exams, 'publish'])->whereNumber(['id'])->middleware('can:online_exams.exams.update')->name('online-exams.publish');
    Route::post('online-exams/{id}/unpublish', [$exams, 'unpublish'])->whereNumber(['id'])->middleware('can:online_exams.exams.update')->name('online-exams.unpublish');
    Route::post('online-exams/{id}/close', [$exams, 'close'])->whereNumber(['id'])->middleware('can:online_exams.exams.update')->name('online-exams.close');
    Route::get('online-exams/{id}/attempts', [$exams, 'attempts'])->whereNumber(['id'])->middleware('can:online_exams.exams.read')->name('online-exams.attempts.index');
    Route::get('online-exams/{id}/attempts/{attempt}', [$exams, 'attempt'])->whereNumber(['id', 'attempt'])->middleware('can:online_exams.exams.read')->name('online-exams.attempts.show');
    Route::put('online-exams/{id}/attempts/{attempt}/grade', [$exams, 'grade'])->whereNumber(['id', 'attempt'])->middleware('can:online_exams.exams.update')->name('online-exams.attempts.grade');

    Route::get('live-classes', [$live, 'index'])->middleware('can:online_exams.live_classes.read')->name('live-classes.index');
    Route::post('live-classes', [$live, 'store'])->middleware('can:online_exams.live_classes.create')->name('live-classes.store');
    Route::get('live-classes/{id}', [$live, 'show'])->whereNumber(['id'])->middleware('can:online_exams.live_classes.read')->name('live-classes.show');
    Route::match(['put', 'patch'], 'live-classes/{id}', [$live, 'update'])->whereNumber(['id'])->middleware('can:online_exams.live_classes.update')->name('live-classes.update');
    Route::delete('live-classes/{id}', [$live, 'destroy'])->whereNumber(['id'])->middleware('can:online_exams.live_classes.delete')->name('live-classes.destroy');
});

Route::middleware(['auth:sanctum', 'active', 'panel:teacher', 'throttle:api'])->prefix('teacher')->name('teacher.')->group(function (): void {
    $bank = Teacher\QuestionBankController::class;
    $exams = Teacher\OnlineExamController::class;
    $live = Teacher\LiveClassController::class;

    Route::get('question-bank/options', [$bank, 'options'])->name('question-bank.options');
    Route::get('question-categories', [$bank, 'categories'])->name('question-categories.index');
    Route::post('question-categories', [$bank, 'storeCategory'])->name('question-categories.store');
    Route::put('question-categories/{id}', [$bank, 'updateCategory'])->whereNumber(['id'])->name('question-categories.update');
    Route::delete('question-categories/{id}', [$bank, 'destroyCategory'])->whereNumber(['id'])->name('question-categories.destroy');
    Route::get('questions', [$bank, 'index'])->name('questions.index');
    Route::post('questions', [$bank, 'store'])->name('questions.store');
    Route::get('questions/{id}', [$bank, 'show'])->whereNumber(['id'])->name('questions.show');
    Route::match(['put', 'patch'], 'questions/{id}', [$bank, 'update'])->whereNumber(['id'])->name('questions.update');
    Route::delete('questions/{id}', [$bank, 'destroy'])->whereNumber(['id'])->name('questions.destroy');

    Route::get('online-exams', [$exams, 'index'])->name('online-exams.index');
    Route::post('online-exams', [$exams, 'store'])->name('online-exams.store');
    Route::get('online-exams/{id}', [$exams, 'show'])->whereNumber(['id'])->name('online-exams.show');
    Route::match(['put', 'patch'], 'online-exams/{id}', [$exams, 'update'])->whereNumber(['id'])->name('online-exams.update');
    Route::delete('online-exams/{id}', [$exams, 'destroy'])->whereNumber(['id'])->name('online-exams.destroy');
    Route::put('online-exams/{id}/questions', [$exams, 'questions'])->whereNumber(['id'])->name('online-exams.questions');
    Route::post('online-exams/{id}/publish', [$exams, 'publish'])->whereNumber(['id'])->name('online-exams.publish');
    Route::post('online-exams/{id}/unpublish', [$exams, 'unpublish'])->whereNumber(['id'])->name('online-exams.unpublish');
    Route::post('online-exams/{id}/close', [$exams, 'close'])->whereNumber(['id'])->name('online-exams.close');
    Route::get('online-exams/{id}/attempts', [$exams, 'attempts'])->whereNumber(['id'])->name('online-exams.attempts.index');
    Route::get('online-exams/{id}/attempts/{attempt}', [$exams, 'attempt'])->whereNumber(['id', 'attempt'])->name('online-exams.attempts.show');
    Route::put('online-exams/{id}/attempts/{attempt}/grade', [$exams, 'grade'])->whereNumber(['id', 'attempt'])->name('online-exams.attempts.grade');

    Route::get('live-classes', [$live, 'index'])->name('live-classes.index');
    Route::post('live-classes', [$live, 'store'])->name('live-classes.store');
    Route::get('live-classes/{id}', [$live, 'show'])->whereNumber(['id'])->name('live-classes.show');
    Route::match(['put', 'patch'], 'live-classes/{id}', [$live, 'update'])->whereNumber(['id'])->name('live-classes.update');
    Route::delete('live-classes/{id}', [$live, 'destroy'])->whereNumber(['id'])->name('live-classes.destroy');
});

Route::middleware(['auth:sanctum', 'active', 'panel:student', 'throttle:api'])->prefix('student')->name('student.')->group(function (): void {
    $exams = StudentOnlineExamController::class;

    Route::get('online-exams', [$exams, 'index'])->name('online-exams.index');
    Route::get('online-exams/{id}', [$exams, 'show'])->whereNumber(['id'])->name('online-exams.show');
    Route::post('online-exams/{id}/start', [$exams, 'start'])->whereNumber(['id'])->name('online-exams.start');
    Route::get('online-exams/{id}/paper', [$exams, 'paper'])->whereNumber(['id'])->name('online-exams.paper');
    Route::put('online-exams/{id}/answers', [$exams, 'answers'])->whereNumber(['id'])->name('online-exams.answers');
    Route::post('online-exams/{id}/submit', [$exams, 'submit'])->whereNumber(['id'])->name('online-exams.submit');
    Route::get('online-exams/{id}/result', [$exams, 'result'])->whereNumber(['id'])->name('online-exams.result');
    Route::get('live-classes', [StudentLiveClassController::class, 'index'])->name('live-classes.index');
});
