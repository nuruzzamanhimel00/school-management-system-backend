<?php

use App\Http\Controllers\Api\V1\Admin\Exams as AdminExams;
use App\Http\Controllers\Api\V1\ParentPanel\ExamController as ParentExamController;
use App\Http\Controllers\Api\V1\StudentPanel\ExamController as StudentExamController;
use App\Http\Controllers\Api\V1\Teacher;
use Illuminate\Support\Facades\Route;

/*
 * Exam setup, marks entry and exam routine for every panel.
 * Required inside the `v1` group of routes/api.php. Contract: docs/api-spec.md §3D.1–3D.3.
 */

Route::middleware(['auth:sanctum', 'active', 'panel:admin', 'throttle:api'])->prefix('admin')->name('admin.')->group(function (): void {
    // Exam types
    Route::get('options/exam-types', [AdminExams\ExamTypeController::class, 'options'])->middleware('can:exams.setup.read')->name('options.exam-types');
    Route::get('exam-types', [AdminExams\ExamTypeController::class, 'index'])->middleware('can:exams.setup.read')->name('exam-types.index');
    Route::post('exam-types', [AdminExams\ExamTypeController::class, 'store'])->middleware('can:exams.setup.create')->name('exam-types.store');
    Route::get('exam-types/{id}', [AdminExams\ExamTypeController::class, 'show'])->whereNumber('id')->middleware('can:exams.setup.read')->name('exam-types.show');
    Route::match(['put', 'patch'], 'exam-types/{id}', [AdminExams\ExamTypeController::class, 'update'])->whereNumber('id')->middleware('can:exams.setup.update')->name('exam-types.update');
    Route::delete('exam-types/{id}', [AdminExams\ExamTypeController::class, 'destroy'])->whereNumber('id')->middleware('can:exams.setup.delete')->name('exam-types.destroy');

    // Exams
    Route::get('options/exams', [AdminExams\ExamController::class, 'options'])->middleware('can:exams.setup.read')->name('options.exams');
    Route::get('exams', [AdminExams\ExamController::class, 'index'])->middleware('can:exams.setup.read')->name('exams.index');
    Route::post('exams', [AdminExams\ExamController::class, 'store'])->middleware('can:exams.setup.create')->name('exams.store');
    Route::get('exams/{id}', [AdminExams\ExamController::class, 'show'])->whereNumber('id')->middleware('can:exams.setup.read')->name('exams.show');
    Route::match(['put', 'patch'], 'exams/{id}', [AdminExams\ExamController::class, 'update'])->whereNumber('id')->middleware('can:exams.setup.update')->name('exams.update');
    Route::delete('exams/{id}', [AdminExams\ExamController::class, 'destroy'])->whereNumber('id')->middleware('can:exams.setup.delete')->name('exams.destroy');
    Route::post('exams/{id}/status', [AdminExams\ExamController::class, 'status'])->whereNumber('id')->middleware('can:exams.setup.update')->name('exams.status');
    Route::post('exams/{id}/email-schedule', [AdminExams\ExamController::class, 'emailSchedule'])->whereNumber('id')->middleware('can:exams.setup.update')->name('exams.email-schedule');

    // Papers
    Route::get('exams/{id}/subjects', [AdminExams\ExamSubjectController::class, 'index'])->whereNumber('id')->middleware('can:exams.setup.read')->name('exams.subjects.index');
    Route::get('exams/{id}/subjects/defaults', [AdminExams\ExamSubjectController::class, 'defaults'])->whereNumber('id')->middleware('can:exams.setup.read')->name('exams.subjects.defaults');
    Route::put('exams/{id}/subjects', [AdminExams\ExamSubjectController::class, 'update'])->whereNumber('id')->middleware('can:exams.setup.update')->name('exams.subjects.update');

    // Seat plan
    Route::get('exams/{id}/seat-plan', [AdminExams\SeatPlanController::class, 'index'])->whereNumber('id')->middleware('can:exams.setup.read')->name('exams.seat-plan.index');
    Route::post('exams/{id}/seat-plan/generate', [AdminExams\SeatPlanController::class, 'generate'])->whereNumber('id')->middleware('can:exams.setup.update')->name('exams.seat-plan.generate');
    Route::delete('exams/{id}/seat-plan', [AdminExams\SeatPlanController::class, 'destroy'])->whereNumber('id')->middleware('can:exams.setup.update')->name('exams.seat-plan.destroy');

    // Invigilators
    Route::get('exams/{id}/invigilators', [AdminExams\InvigilatorController::class, 'index'])->whereNumber('id')->middleware('can:exams.setup.read')->name('exams.invigilators.index');
    Route::post('exams/{id}/invigilators', [AdminExams\InvigilatorController::class, 'store'])->whereNumber('id')->middleware('can:exams.setup.update')->name('exams.invigilators.store');
    Route::delete('exams/{id}/invigilators/{invigilator}', [AdminExams\InvigilatorController::class, 'destroy'])->whereNumber(['id', 'invigilator'])->middleware('can:exams.setup.update')->name('exams.invigilators.destroy');

    // Marks
    Route::get('marks/exams', [AdminExams\MarkController::class, 'exams'])->middleware('can:exams.marks.read')->name('marks.exams');
    Route::get('marks/papers', [AdminExams\MarkController::class, 'papers'])->middleware('can:exams.marks.read')->name('marks.papers');
    Route::get('marks/grid', [AdminExams\MarkController::class, 'grid'])->middleware('can:exams.marks.read')->name('marks.grid');
    Route::put('marks', [AdminExams\MarkController::class, 'save'])->middleware('can:exams.marks.update')->name('marks.save');
    Route::post('marks/verify', [AdminExams\MarkController::class, 'verify'])->middleware('can:exams.marks.verify')->name('marks.verify');
    Route::post('marks/approve', [AdminExams\MarkController::class, 'approve'])->middleware('can:exams.marks.approve')->name('marks.approve');
    Route::post('marks/reopen', [AdminExams\MarkController::class, 'reopen'])->middleware('can:exams.marks.approve')->name('marks.reopen');
});

Route::middleware(['auth:sanctum', 'active', 'panel:teacher', 'throttle:api'])->prefix('teacher')->name('teacher.')->group(function (): void {
    Route::get('marks/exams', [Teacher\MarkController::class, 'exams'])->name('marks.exams');
    Route::get('marks/papers', [Teacher\MarkController::class, 'papers'])->name('marks.papers');
    Route::get('marks/grid', [Teacher\MarkController::class, 'grid'])->name('marks.grid');
    Route::put('marks', [Teacher\MarkController::class, 'save'])->name('marks.save');
    Route::get('exams', [Teacher\ExamController::class, 'index'])->name('exams.index');
});

Route::middleware(['auth:sanctum', 'active', 'panel:student', 'throttle:api'])->prefix('student')->name('student.')->group(function (): void {
    Route::get('exams', [StudentExamController::class, 'index'])->name('exams.index');
});

Route::middleware(['auth:sanctum', 'active', 'panel:parent', 'throttle:api'])->prefix('parent')->name('parent.')->group(function (): void {
    Route::get('children/{child}/exams', [ParentExamController::class, 'index'])->whereNumber('child')->name('children.exams.index');
});
