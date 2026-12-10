<?php

use App\Http\Controllers\Api\V1\Admin\Fees\DiscountController;
use App\Http\Controllers\Api\V1\Admin\Fees\FeeOverrideController;
use App\Http\Controllers\Api\V1\Admin\Fees\FeeReportController;
use App\Http\Controllers\Api\V1\Admin\Fees\FeeStructureController;
use App\Http\Controllers\Api\V1\Admin\Fees\FeeTypeController;
use App\Http\Controllers\Api\V1\Admin\Fees\FineRuleController;
use App\Http\Controllers\Api\V1\Admin\Fees\InvoiceController;
use App\Http\Controllers\Api\V1\Admin\Fees\PaymentController;
use App\Http\Controllers\Api\V1\Admin\Fees\RefundController;
use App\Http\Controllers\Api\V1\Admin\Fees\StudentDiscountController;
use App\Http\Controllers\Api\V1\ParentPanel\FeeController as ParentFeeController;
use App\Http\Controllers\Api\V1\Student\FeeController as StudentFeeController;
use Illuminate\Support\Facades\Route;

/*
 * Fees, invoices, manual payments and refunds.
 * Required inside the `v1` group of routes/api.php. Contract: docs/api-spec.md §3E.1–3E.5.
 */

Route::middleware(['auth:sanctum', 'active', 'panel:admin', 'throttle:api'])->prefix('admin')->name('admin.')->group(function (): void {
    // Setup lists
    $setup = function (string $uri, string $controller, bool $show = true): void {
        Route::get($uri, [$controller, 'index'])->middleware('can:fees.setup.read')->name("$uri.index");
        Route::post($uri, [$controller, 'store'])->middleware('can:fees.setup.create')->name("$uri.store");
        Route::match(['put', 'patch'], "$uri/{id}", [$controller, 'update'])->whereNumber('id')->middleware('can:fees.setup.update')->name("$uri.update");
        Route::delete("$uri/{id}", [$controller, 'destroy'])->whereNumber('id')->middleware('can:fees.setup.delete')->name("$uri.destroy");

        if ($show) {
            Route::get("$uri/{id}", [$controller, 'show'])->whereNumber('id')->middleware('can:fees.setup.read')->name("$uri.show");
        }
    };

    Route::get('options/fee-types', [FeeTypeController::class, 'options'])->middleware('can:fees.setup.read')->name('options.fee-types');
    Route::get('options/discounts', [DiscountController::class, 'options'])->middleware('can:fees.setup.read')->name('options.discounts');
    $setup('fee-types', FeeTypeController::class);
    $setup('fee-structures', FeeStructureController::class);
    $setup('discounts', DiscountController::class);
    $setup('fine-rules', FineRuleController::class);
    $setup('fee-overrides', FeeOverrideController::class, false);
    $setup('student-discounts', StudentDiscountController::class, false);

    // Invoices
    Route::post('invoices/preview', [InvoiceController::class, 'preview'])->middleware('can:fees.invoices.create')->name('invoices.preview');
    Route::post('invoices/generate', [InvoiceController::class, 'generate'])->middleware('can:fees.invoices.create')->name('invoices.generate');
    Route::get('invoices', [InvoiceController::class, 'index'])->middleware('can:fees.invoices.read')->name('invoices.index');
    Route::get('invoices/{id}', [InvoiceController::class, 'show'])->whereNumber('id')->middleware('can:fees.invoices.read')->name('invoices.show');
    Route::post('invoices/{id}/cancel', [InvoiceController::class, 'cancel'])->whereNumber('id')->middleware('can:fees.invoices.update')->name('invoices.cancel');
    Route::post('invoices/{id}/waive-fine', [InvoiceController::class, 'waiveFine'])->whereNumber('id')->middleware('can:fees.invoices.update')->name('invoices.waive-fine');

    // Payments
    Route::get('payments', [PaymentController::class, 'index'])->middleware('can:fees.payments.read')->name('payments.index');
    Route::post('payments', [PaymentController::class, 'store'])->middleware('can:fees.payments.create')->name('payments.store');
    Route::get('payments/{id}', [PaymentController::class, 'show'])->whereNumber('id')->middleware('can:fees.payments.read')->name('payments.show');
    Route::post('payments/{id}/verify', [PaymentController::class, 'verify'])->whereNumber('id')->middleware('can:fees.payments.verify')->name('payments.verify');
    Route::post('payments/{id}/approve', [PaymentController::class, 'approve'])->whereNumber('id')->middleware('can:fees.payments.approve')->name('payments.approve');
    Route::post('payments/{id}/reject', [PaymentController::class, 'reject'])->whereNumber('id')->middleware('can:fees.payments.verify')->name('payments.reject');
    Route::get('payments/{id}/receipt', [PaymentController::class, 'receipt'])->whereNumber('id')->middleware('can:fees.payments.read')->name('payments.receipt');

    // Refunds
    Route::get('refunds', [RefundController::class, 'index'])->middleware('can:fees.refunds.read')->name('refunds.index');
    Route::post('refunds', [RefundController::class, 'store'])->middleware('can:fees.refunds.create')->name('refunds.store');
    Route::post('refunds/{id}/approve', [RefundController::class, 'approve'])->whereNumber('id')->middleware('can:fees.refunds.approve')->name('refunds.approve');
    Route::post('refunds/{id}/reject', [RefundController::class, 'reject'])->whereNumber('id')->middleware('can:fees.refunds.approve')->name('refunds.reject');
    Route::post('refunds/{id}/pay', [RefundController::class, 'pay'])->whereNumber('id')->middleware('can:fees.refunds.approve')->name('refunds.pay');

    // History, dues, figures
    Route::get('fees/students/{student}', [FeeReportController::class, 'student'])->whereNumber('student')->middleware('can:fees.invoices.read')->name('fees.student');
    Route::get('fees/dues', [FeeReportController::class, 'dues'])->middleware('can:fees.invoices.read')->name('fees.dues');
    Route::post('fees/dues/remind', [FeeReportController::class, 'remind'])->middleware('can:fees.invoices.update')->name('fees.dues.remind');
    Route::get('fees/summary', [FeeReportController::class, 'summary'])->middleware('can:fees.payments.read')->name('fees.summary');
});

Route::middleware(['auth:sanctum', 'active', 'panel:student', 'throttle:api'])->prefix('student')->name('student.')->group(function (): void {
    Route::get('fees', [StudentFeeController::class, 'index'])->name('fees.index');
    Route::get('fees/invoices/{id}', [StudentFeeController::class, 'invoice'])->whereNumber('id')->name('fees.invoice');
    Route::get('fees/receipts/{payment}', [StudentFeeController::class, 'receipt'])->whereNumber('payment')->name('fees.receipt');
});

Route::middleware(['auth:sanctum', 'active', 'panel:parent', 'throttle:api'])->prefix('parent')->name('parent.')->group(function (): void {
    Route::get('children/{child}/fees', [ParentFeeController::class, 'index'])->whereNumber('child')->name('children.fees.index');
    Route::get('children/{child}/fees/invoices/{id}', [ParentFeeController::class, 'invoice'])->whereNumber(['child', 'id'])->name('children.fees.invoice');
    Route::get('children/{child}/fees/receipts/{payment}', [ParentFeeController::class, 'receipt'])->whereNumber(['child', 'payment'])->name('children.fees.receipt');
});
