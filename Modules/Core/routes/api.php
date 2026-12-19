<?php

use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Controllers\AuditLogController;
use Modules\Core\Http\Controllers\BackupController;
use Modules\Core\Http\Controllers\CoreController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('cores', CoreController::class)->names('core');
});

Route::middleware(['auth:sanctum'])->prefix('journal-activite')->name('audit.')->group(function () {
    Route::get('/', [AuditLogController::class, 'index'])->name('index');
    Route::get('/references', [AuditLogController::class, 'references'])->name('references');
});

Route::middleware(['auth:sanctum'])->prefix('sauvegardes')->name('backups.')->group(function () {
    Route::get('/', [BackupController::class, 'index'])->name('index');
    Route::post('/', [BackupController::class, 'store'])->name('store');
    Route::get('/{name}/telecharger', [BackupController::class, 'download'])->name('download');
    Route::post('/{name}/verifier', [BackupController::class, 'verify'])->name('verify');
    Route::post('/{name}/restaurer', [BackupController::class, 'restore'])->name('restore');
    Route::delete('/{name}', [BackupController::class, 'destroy'])->name('destroy');
});
