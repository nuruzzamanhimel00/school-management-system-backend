<?php

use App\Http\Controllers\Api\V1\Admin\Reports\ReportController;
use App\Http\Controllers\Api\V1\Pdf\AdminPdfController;
use App\Http\Controllers\Api\V1\Pdf\ParentPdfController;
use App\Http\Controllers\Api\V1\Pdf\StudentPdfController;
use App\Http\Controllers\Api\V1\Pdf\TeacherPdfController;
use Illuminate\Support\Facades\Route;

/*
 * PDF documents and PDF/Excel reports.
 * Required inside the `v1` group of routes/api.php. Contract: docs/api-spec.md §3F.5, §3F.6.
 * Each PDF has the same permission and ownership rule as the JSON endpoint beside it.
 */

Route::middleware(['auth:sanctum', 'active', 'panel:admin', 'throttle:api'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('results/records/{id}/pdf', [AdminPdfController::class, 'marksheet'])->whereNumber('id')->middleware('can:results.processing.read')->name('results.record.pdf');
    Route::get('certificates/{id}/pdf', [AdminPdfController::class, 'certificate'])->whereNumber('id')->middleware('can:certificates.issued.read')->name('certificates.pdf');
    Route::get('payments/{id}/receipt/pdf', [AdminPdfController::class, 'receipt'])->whereNumber('id')->middleware('can:fees.payments.read')->name('payments.receipt.pdf');
    Route::get('invoices/{id}/pdf', [AdminPdfController::class, 'invoice'])->whereNumber('id')->middleware('can:fees.invoices.read')->name('invoices.pdf');
    Route::get('salary-sheets/{id}/pdf', [AdminPdfController::class, 'payslip'])->whereNumber('id')->middleware('can:salary.sheets.read')->name('salary-sheets.pdf');
    Route::get('id-cards/students/pdf', [AdminPdfController::class, 'studentCards'])->middleware('can:certificates.id_cards.read')->name('id-cards.students.pdf');
    Route::get('id-cards/teachers/pdf', [AdminPdfController::class, 'teacherCards'])->middleware('can:certificates.id_cards.read')->name('id-cards.teachers.pdf');

    // The catalogue lists only what the user may run; every role that has a report permission also has the dashboard one.
    Route::get('reports', [ReportController::class, 'index'])->middleware('can:dashboard.overview.read')->name('reports.index');

    foreach (['students', 'attendance', 'exams', 'financial', 'teachers'] as $group) {
        Route::get("reports/{$group}/{report}", [ReportController::class, 'show'])->defaults('group', $group)
            ->middleware("can:reports.{$group}.read")->name("reports.{$group}");
    }
});

Route::middleware(['auth:sanctum', 'active', 'panel:student', 'throttle:api'])->prefix('student')->name('student.')->group(function (): void {
    Route::get('results/{id}/pdf', [StudentPdfController::class, 'marksheet'])->whereNumber('id')->name('results.pdf');
    Route::get('certificates/{id}/pdf', [StudentPdfController::class, 'certificate'])->whereNumber('id')->name('certificates.pdf');
    Route::get('fees/receipts/{payment}/pdf', [StudentPdfController::class, 'receipt'])->whereNumber('payment')->name('fees.receipt.pdf');
    Route::get('fees/invoices/{id}/pdf', [StudentPdfController::class, 'invoice'])->whereNumber('id')->name('fees.invoices.pdf');
    Route::get('id-card/pdf', [StudentPdfController::class, 'idCard'])->name('id-card.pdf');
});

Route::middleware(['auth:sanctum', 'active', 'panel:teacher', 'throttle:api'])->prefix('teacher')->name('teacher.')->group(function (): void {
    Route::get('id-card/pdf', [TeacherPdfController::class, 'idCard'])->name('id-card.pdf');
});

Route::middleware(['auth:sanctum', 'active', 'panel:parent', 'throttle:api'])->prefix('parent')->name('parent.')->group(function (): void {
    Route::get('children/{child}/results/{id}/pdf', [ParentPdfController::class, 'marksheet'])->whereNumber(['child', 'id'])->name('children.results.pdf');
    Route::get('children/{child}/certificates/{id}/pdf', [ParentPdfController::class, 'certificate'])->whereNumber(['child', 'id'])->name('children.certificates.pdf');
    Route::get('children/{child}/fees/receipts/{payment}/pdf', [ParentPdfController::class, 'receipt'])->whereNumber(['child', 'payment'])->name('children.fees.receipt.pdf');
    Route::get('children/{child}/fees/invoices/{id}/pdf', [ParentPdfController::class, 'invoice'])->whereNumber(['child', 'id'])->name('children.fees.invoices.pdf');
});
