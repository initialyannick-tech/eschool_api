<?php

use Illuminate\Support\Facades\Route;
use Modules\Reporting\Http\Controllers\RapportController;
use Modules\Reporting\Http\Controllers\StatistiqueController;
use Modules\Reporting\Http\Controllers\TableauDeBordController;

Route::middleware('auth:sanctum')->prefix('reporting')->name('reporting.')->group(function () {
    Route::get('/tableau-de-bord', TableauDeBordController::class)->name('dashboard');
    Route::get('/statistiques/references', [StatistiqueController::class, 'references'])->name('statistiques.references');
    Route::get('/statistiques/scolaires', [StatistiqueController::class, 'scolaires'])->name('statistiques.scolaires');
    Route::get('/statistiques/financieres', [StatistiqueController::class, 'financieres'])->name('statistiques.financieres');
    Route::get('/rapports', [RapportController::class, 'index'])->name('rapports.index');
    Route::get('/rapports/{type}', [RapportController::class, 'show'])->name('rapports.show');
});
