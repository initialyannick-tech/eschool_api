<?php

use Illuminate\Support\Facades\Route;
use Modules\Finance\Http\Controllers\FinanceController;

Route::middleware('auth:sanctum')->prefix('finance')->name('finance.')->group(function () {
    Route::get('/tableau-de-bord', [FinanceController::class, 'dashboard'])->name('dashboard');
    Route::get('/donnees-reference', [FinanceController::class, 'lookups'])->name('lookups');
    Route::get('/eleves/{eleveId}/inscription', [FinanceController::class, 'studentEnrollment'])->name('student-enrollment');

    Route::get('/types-frais', [FinanceController::class, 'feeTypes'])->name('fee-types.index');
    Route::post('/types-frais', [FinanceController::class, 'storeFeeType'])->name('fee-types.store');
    Route::put('/types-frais/{id}', [FinanceController::class, 'updateFeeType'])->name('fee-types.update');
    Route::delete('/types-frais/{id}', [FinanceController::class, 'destroyFeeType'])->name('fee-types.destroy');

    Route::get('/tarifs', [FinanceController::class, 'tariffs'])->name('tariffs.index');
    Route::post('/tarifs', [FinanceController::class, 'storeTariff'])->name('tariffs.store');
    Route::put('/tarifs/{id}', [FinanceController::class, 'updateTariff'])->name('tariffs.update');
    Route::delete('/tarifs/{id}', [FinanceController::class, 'destroyTariff'])->name('tariffs.destroy');

    Route::get('/factures', [FinanceController::class, 'invoices'])->name('invoices.index');
    Route::post('/factures', [FinanceController::class, 'storeInvoice'])->name('invoices.store');
    Route::get('/factures/{id}', [FinanceController::class, 'showInvoice'])->name('invoices.show');
    Route::patch('/factures/{id}/annuler', [FinanceController::class, 'cancelInvoice'])->name('invoices.cancel');

    Route::get('/paiements', [FinanceController::class, 'payments'])->name('payments.index');
    Route::post('/paiements', [FinanceController::class, 'storePayment'])->name('payments.store');
    Route::patch('/paiements/{id}/annuler', [FinanceController::class, 'cancelPayment'])->name('payments.cancel');
    Route::get('/paiements/{id}/recu', [FinanceController::class, 'receipt'])->name('payments.receipt');

    Route::get('/categories-depenses', [FinanceController::class, 'expenseCategories'])->name('expense-categories.index');
    Route::post('/categories-depenses', [FinanceController::class, 'storeExpenseCategory'])->name('expense-categories.store');
    Route::put('/categories-depenses/{id}', [FinanceController::class, 'updateExpenseCategory'])->name('expense-categories.update');

    Route::get('/depenses', [FinanceController::class, 'expenses'])->name('expenses.index');
    Route::post('/depenses', [FinanceController::class, 'storeExpense'])->name('expenses.store');
    Route::get('/depenses/{id}/justificatif', [FinanceController::class, 'expenseAttachment'])->name('expenses.attachment');
    Route::delete('/depenses/{id}', [FinanceController::class, 'destroyExpense'])->name('expenses.destroy');
});
