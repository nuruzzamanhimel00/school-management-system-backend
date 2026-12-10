<?php

use App\Http\Controllers\Api\V1\Admin\Finance\ExpenseController;
use App\Http\Controllers\Api\V1\Admin\Salary\SalaryAdjustmentController;
use App\Http\Controllers\Api\V1\Admin\Salary\SalarySheetController;
use App\Http\Controllers\Api\V1\Admin\Salary\SalaryStructureController;
use Illuminate\Support\Facades\Route;

/*
 * Teacher salary (admin panel only, spec §13) and expenses.
 * Required inside the `v1` group of routes/api.php. Contract: docs/api-spec.md §3E.6–3E.7.
 */

Route::middleware(['auth:sanctum', 'active', 'panel:admin', 'throttle:api'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('options/salary-teachers', [SalaryStructureController::class, 'teachers'])->middleware('can:salary.structures.read')->name('options.salary-teachers');

    Route::get('salary-structures', [SalaryStructureController::class, 'index'])->middleware('can:salary.structures.read')->name('salary-structures.index');
    Route::post('salary-structures', [SalaryStructureController::class, 'store'])->middleware('can:salary.structures.create')->name('salary-structures.store');
    Route::get('salary-structures/{id}', [SalaryStructureController::class, 'show'])->whereNumber('id')->middleware('can:salary.structures.read')->name('salary-structures.show');
    Route::put('salary-structures/{id}', [SalaryStructureController::class, 'update'])->whereNumber('id')->middleware('can:salary.structures.update')->name('salary-structures.update');
    Route::delete('salary-structures/{id}', [SalaryStructureController::class, 'destroy'])->whereNumber('id')->middleware('can:salary.structures.delete')->name('salary-structures.destroy');

    Route::get('salary-adjustments', [SalaryAdjustmentController::class, 'index'])->middleware('can:salary.structures.read')->name('salary-adjustments.index');
    Route::post('salary-adjustments', [SalaryAdjustmentController::class, 'store'])->middleware('can:salary.structures.create')->name('salary-adjustments.store');
    Route::post('salary-adjustments/bulk', [SalaryAdjustmentController::class, 'bulk'])->middleware('can:salary.structures.create')->name('salary-adjustments.bulk');
    Route::put('salary-adjustments/{id}', [SalaryAdjustmentController::class, 'update'])->whereNumber('id')->middleware('can:salary.structures.update')->name('salary-adjustments.update');
    Route::delete('salary-adjustments/{id}', [SalaryAdjustmentController::class, 'destroy'])->whereNumber('id')->middleware('can:salary.structures.delete')->name('salary-adjustments.destroy');

    Route::get('salary-sheets', [SalarySheetController::class, 'index'])->middleware('can:salary.sheets.read')->name('salary-sheets.index');
    Route::post('salary-sheets/generate', [SalarySheetController::class, 'generate'])->middleware('can:salary.sheets.create')->name('salary-sheets.generate');
    Route::post('salary-sheets/approve', [SalarySheetController::class, 'approve'])->middleware('can:salary.sheets.approve')->name('salary-sheets.approve');
    Route::get('salary-sheets/{id}', [SalarySheetController::class, 'show'])->whereNumber('id')->middleware('can:salary.sheets.read')->name('salary-sheets.show');
    Route::post('salary-sheets/{id}/cancel', [SalarySheetController::class, 'cancel'])->whereNumber('id')->middleware('can:salary.sheets.create')->name('salary-sheets.cancel');
    Route::post('salary-sheets/{id}/payments', [SalarySheetController::class, 'pay'])->whereNumber('id')->middleware('can:salary.payments.create')->name('salary-sheets.pay');
    Route::get('salary-payments', [SalarySheetController::class, 'payments'])->middleware('can:salary.payments.read')->name('salary-payments.index');

    Route::get('expenses', [ExpenseController::class, 'index'])->middleware('can:fees.expenses.read')->name('expenses.index');
    Route::post('expenses', [ExpenseController::class, 'store'])->middleware('can:fees.expenses.create')->name('expenses.store');
    Route::get('expenses/{id}', [ExpenseController::class, 'show'])->whereNumber('id')->middleware('can:fees.expenses.read')->name('expenses.show');
    Route::put('expenses/{id}', [ExpenseController::class, 'update'])->whereNumber('id')->middleware('can:fees.expenses.update')->name('expenses.update');
    Route::delete('expenses/{id}', [ExpenseController::class, 'destroy'])->whereNumber('id')->middleware('can:fees.expenses.delete')->name('expenses.destroy');
});
