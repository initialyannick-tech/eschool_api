<?php

use Illuminate\Support\Facades\Route;
use Modules\Finance\Http\Controllers\BourseController;
use Modules\Finance\Http\Controllers\EcheancierController;
use Modules\Finance\Http\Controllers\FinanceController;
use Modules\Finance\Http\Controllers\PaieController;
use Modules\Finance\Http\Controllers\SituationFinanciereController;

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

/*
|--------------------------------------------------------------------------
| Compléments : échéanciers, bourses, vacations, salaires, situation financière
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->prefix('finance')->name('finance.')->group(function () {
    $echeancier = EcheancierController::class;
    Route::get('/echeances', [$echeancier, 'index'])->name('echeances.index');
    Route::post('/echeances/{echeanceId}/relancer', [$echeancier, 'remind'])->name('echeances.remind');
    Route::get('/factures/{factureId}/echeancier', [$echeancier, 'show'])->name('echeancier.show');
    Route::put('/factures/{factureId}/echeancier', [$echeancier, 'save'])->name('echeancier.save');
    Route::post('/factures/{factureId}/echeancier/proposer', [$echeancier, 'propose'])->name('echeancier.propose');

    $bourse = BourseController::class;
    Route::get('/bourses/references', [$bourse, 'references'])->name('bourses.references');
    Route::get('/bourses', [$bourse, 'index'])->name('bourses.index');
    Route::post('/bourses', [$bourse, 'store'])->name('bourses.store');
    Route::put('/bourses/{id}', [$bourse, 'update'])->name('bourses.update');
    Route::get('/bourses/{id}/beneficiaires', [$bourse, 'beneficiaires'])->name('bourses.beneficiaires');
    Route::get('/bourses/{id}/eligibles', [$bourse, 'eligibles'])->name('bourses.eligibles');
    Route::post('/bourses/{id}/beneficiaires', [$bourse, 'propose'])->name('bourses.propose');
    Route::get('/bourses/{id}/export', [$bourse, 'export'])->name('bourses.export');
    Route::post('/bourses/beneficiaires/{beneficiaireId}/decision', [$bourse, 'decide'])->name('bourses.decide');
    Route::get('/bourses/eleves/{eleveId}/historique', [$bourse, 'historique'])->name('bourses.historique');

    $paie = PaieController::class;
    Route::get('/paie/references', [$paie, 'references'])->name('paie.references');
    Route::get('/vacations', [$paie, 'vacations'])->name('vacations.index');
    Route::get('/vacations/heures-suggerees', [$paie, 'suggestedHours'])->name('vacations.suggested');
    Route::post('/vacations', [$paie, 'storeVacation'])->name('vacations.store');
    Route::put('/vacations/{id}', [$paie, 'updateVacation'])->name('vacations.update');
    Route::delete('/vacations/{id}', [$paie, 'destroyVacation'])->name('vacations.destroy');
    Route::post('/vacations/{id}/valider', [$paie, 'validateVacation'])->name('vacations.validate');
    Route::post('/vacations/{id}/payer', [$paie, 'payVacation'])->name('vacations.pay');
    Route::get('/salaires', [$paie, 'salaries'])->name('salaires.index');
    Route::post('/salaires', [$paie, 'storeSalary'])->name('salaires.store');
    Route::post('/salaires/generer', [$paie, 'generateSalaries'])->name('salaires.generate');
    Route::put('/salaires/{id}', [$paie, 'updateSalary'])->name('salaires.update');
    Route::post('/salaires/{id}/valider', [$paie, 'validateSalary'])->name('salaires.validate');
    Route::post('/salaires/{id}/payer', [$paie, 'paySalary'])->name('salaires.pay');

    Route::get('/situation', SituationFinanciereController::class)->name('situation');
});
