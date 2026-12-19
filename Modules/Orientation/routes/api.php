<?php

use Illuminate\Support\Facades\Route;
use Modules\Orientation\Http\Controllers\OrientationController;
use Modules\Orientation\Http\Controllers\ReorientationController;

Route::middleware('auth:sanctum')->prefix('orientation')->name('orientation.')->group(function () {
    Route::get('/references', [OrientationController::class, 'references'])->name('references');
    Route::get('/mes-orientations', [OrientationController::class, 'mesOrientations'])->name('mine');

    Route::get('/campagnes', [OrientationController::class, 'campagnes'])->name('campagnes.index');
    Route::post('/campagnes', [OrientationController::class, 'storeCampagne'])->name('campagnes.store');
    Route::put('/campagnes/{id}', [OrientationController::class, 'updateCampagne'])->name('campagnes.update');
    Route::post('/campagnes/{id}/initialiser', [OrientationController::class, 'initialiser'])->name('campagnes.init');
    Route::get('/campagnes/{campagneId}/orientations', [OrientationController::class, 'orientations'])->name('campagnes.orientations');
    Route::get('/campagnes/{campagneId}/export', [OrientationController::class, 'export'])->name('campagnes.export');

    Route::put('/dossiers/{id}/choix', [OrientationController::class, 'saveChoix'])->name('dossiers.choix');
    Route::put('/dossiers/{id}/proposition', [OrientationController::class, 'proposition'])->name('dossiers.proposition');
    Route::put('/dossiers/{id}/avis-famille', [OrientationController::class, 'avisFamille'])->name('dossiers.avis');
    Route::post('/dossiers/{id}/decision', [OrientationController::class, 'decision'])->name('dossiers.decision');

    Route::get('/reorientations', [ReorientationController::class, 'index'])->name('reorientations.index');
    Route::get('/reorientations/eleves/{eleveId}/actuelle', [ReorientationController::class, 'current'])->name('reorientations.current');
    Route::post('/reorientations', [ReorientationController::class, 'store'])->name('reorientations.store');
    Route::post('/reorientations/{id}/decision', [ReorientationController::class, 'decide'])->name('reorientations.decide');
});
