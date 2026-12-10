<?php

use App\Http\Controllers\Api\V1\Admin\Certificates\CertificateController;
use App\Http\Controllers\Api\V1\Admin\Certificates\CertificateTemplateController;
use App\Http\Controllers\Api\V1\ParentPanel\CertificateController as ParentCertificateController;
use App\Http\Controllers\Api\V1\Student\CertificateController as StudentCertificateController;
use App\Http\Controllers\Api\V1\Teacher\IdCardController as TeacherIdCardController;
use Illuminate\Support\Facades\Route;

/*
 * Certificates, ID cards and student documents.
 * Required inside the `v1` group of routes/api.php. Contract: docs/api-spec.md §3D.7.
 */

Route::middleware(['auth:sanctum', 'active', 'panel:admin', 'throttle:api'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('certificate-templates/placeholders', [CertificateTemplateController::class, 'placeholders'])->middleware('can:certificates.templates.read')->name('certificate-templates.placeholders');
    Route::get('certificate-templates', [CertificateTemplateController::class, 'index'])->middleware('can:certificates.templates.read')->name('certificate-templates.index');
    Route::post('certificate-templates', [CertificateTemplateController::class, 'store'])->middleware('can:certificates.templates.create')->name('certificate-templates.store');
    Route::get('certificate-templates/{id}', [CertificateTemplateController::class, 'show'])->whereNumber('id')->middleware('can:certificates.templates.read')->name('certificate-templates.show');
    Route::put('certificate-templates/{id}', [CertificateTemplateController::class, 'update'])->whereNumber('id')->middleware('can:certificates.templates.update')->name('certificate-templates.update');
    Route::delete('certificate-templates/{id}', [CertificateTemplateController::class, 'destroy'])->whereNumber('id')->middleware('can:certificates.templates.delete')->name('certificate-templates.destroy');

    Route::get('certificates', [CertificateController::class, 'index'])->middleware('can:certificates.issued.read')->name('certificates.index');
    Route::post('certificates', [CertificateController::class, 'store'])->middleware('can:certificates.issued.create')->name('certificates.store');
    Route::get('certificates/{id}', [CertificateController::class, 'show'])->whereNumber('id')->middleware('can:certificates.issued.read')->name('certificates.show');
    Route::post('certificates/{id}/revoke', [CertificateController::class, 'revoke'])->whereNumber('id')->middleware('can:certificates.issued.update')->name('certificates.revoke');

    Route::get('id-cards/students', [CertificateController::class, 'studentCards'])->middleware('can:certificates.id_cards.read')->name('id-cards.students');
    Route::get('id-cards/teachers', [CertificateController::class, 'teacherCards'])->middleware('can:certificates.id_cards.read')->name('id-cards.teachers');
});

Route::middleware(['auth:sanctum', 'active', 'panel:student', 'throttle:api'])->prefix('student')->name('student.')->group(function (): void {
    Route::get('certificates', [StudentCertificateController::class, 'index'])->name('certificates.index');
    Route::get('certificates/{id}', [StudentCertificateController::class, 'show'])->whereNumber('id')->name('certificates.show');
    Route::get('id-card', [StudentCertificateController::class, 'idCard'])->name('id-card');
    Route::get('documents', [StudentCertificateController::class, 'documents'])->name('documents.index');
    Route::get('documents/{id}/download', [StudentCertificateController::class, 'download'])->whereNumber('id')->name('documents.download');
});

Route::middleware(['auth:sanctum', 'active', 'panel:teacher', 'throttle:api'])->prefix('teacher')->name('teacher.')->group(function (): void {
    Route::get('id-card', [TeacherIdCardController::class, 'show'])->name('id-card');
});

Route::middleware(['auth:sanctum', 'active', 'panel:parent', 'throttle:api'])->prefix('parent')->name('parent.')->group(function (): void {
    Route::get('children/{child}/certificates', [ParentCertificateController::class, 'index'])->whereNumber('child')->name('children.certificates.index');
    Route::get('children/{child}/certificates/{id}', [ParentCertificateController::class, 'show'])->whereNumber(['child', 'id'])->name('children.certificates.show');
});
