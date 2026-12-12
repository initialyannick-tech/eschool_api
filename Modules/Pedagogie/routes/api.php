<?php

use Illuminate\Support\Facades\Route;
use Modules\Pedagogie\Http\Controllers\AffectationEnseignantController;
use Modules\Pedagogie\Http\Controllers\ClasseController;
use Modules\Pedagogie\Http\Controllers\CycleController;
use Modules\Pedagogie\Http\Controllers\EleveController;
use Modules\Pedagogie\Http\Controllers\EmploiDuTempsController;
use Modules\Pedagogie\Http\Controllers\InscriptionController;
use Modules\Pedagogie\Http\Controllers\MatiereController;
use Modules\Pedagogie\Http\Controllers\ParentController;
use Modules\Pedagogie\Http\Controllers\SalleController;
use Modules\Pedagogie\Http\Controllers\SerieController;
use Modules\Pedagogie\Http\Controllers\SuiviScolaireController;

Route::middleware(['auth:sanctum'])->group(function () {
    Route::prefix('suivi-scolaire')->group(function () {
        Route::get('/references', [SuiviScolaireController::class, 'references'])->name('suivi-scolaire.references');
        Route::get('/evaluations', [SuiviScolaireController::class, 'evaluations'])->name('suivi-scolaire.evaluations');
        Route::post('/evaluations', [SuiviScolaireController::class, 'storeEvaluation'])->name('suivi-scolaire.evaluations.store');
        Route::get('/evaluations/{evaluationId}/notes', [SuiviScolaireController::class, 'evaluationRoster'])->name('suivi-scolaire.notes.index');
        Route::put('/evaluations/{evaluationId}/notes', [SuiviScolaireController::class, 'storeNotes'])->name('suivi-scolaire.notes.store');
        Route::get('/appels/eleves', [SuiviScolaireController::class, 'attendanceRoster'])->name('suivi-scolaire.appels.eleves');
        Route::post('/appels', [SuiviScolaireController::class, 'storeAttendance'])->name('suivi-scolaire.appels.store');
        Route::get('/bulletins', [SuiviScolaireController::class, 'bulletins'])->name('suivi-scolaire.bulletins.index');
        Route::post('/bulletins/generer', [SuiviScolaireController::class, 'generateBulletins'])->name('suivi-scolaire.bulletins.generer');
        Route::put('/bulletins/{bulletinId}', [SuiviScolaireController::class, 'updateBulletin'])->name('suivi-scolaire.bulletins.update');
    });

    Route::get('/inscriptions/eleve/{eleveId}', [InscriptionController::class, 'forStudent'])->name('inscriptions.eleve');
    Route::post('/inscriptions', [InscriptionController::class, 'store'])->name('inscriptions.store');
    Route::put('/inscriptions/{id}', [InscriptionController::class, 'update'])->name('inscriptions.update');

    Route::prefix('classe')->group(function () {
        Route::get('/', [ClasseController::class, 'paginate'])->name('classe.index');
        Route::get('/liste', [ClasseController::class, 'list'])->name('classe.list');
        Route::post('/', [ClasseController::class, 'store'])->name('classe.store');
        Route::get('/{id}', [ClasseController::class, 'show'])->name('classe.show');
        Route::put('/{id}', [ClasseController::class, 'update'])->name('classe.update');
        Route::delete('/{id}', [ClasseController::class, 'destroy'])->name('classe.destroy');
    });

    Route::prefix('parents')->group(function () {
        Route::post('/', [ParentController::class, 'store'])->name('parents.store');
        Route::get('/liste', [ParentController::class, 'list'])->name('parents.liste');
        Route::get('search/{keyword}', [ParentController::class, 'search'])->name('parents.search');
        Route::get('/', [ParentController::class, 'index'])->name('parents.index');
        Route::get('/{parents}', [ParentController::class, 'show'])->name('parents.show');
        Route::put('/{parents}', [ParentController::class, 'update'])->name('parents.update');
        Route::delete('/{parents}', [ParentController::class, 'destroy'])->name('parents.destroy');
    });

    Route::prefix('eleves')->group(function () {
        Route::post('/', [EleveController::class, 'store'])->name('eleves.store');
        Route::get('/liste', [EleveController::class, 'list'])->name('eleves.liste');
        Route::get('search/{keyword}', [EleveController::class, 'search'])->name('eleves.search');
        Route::get('/', [EleveController::class, 'index'])->name('eleves.index');
        Route::get('/{eleves}', [EleveController::class, 'show'])->name('eleves.show');
        Route::put('/{eleves}', [EleveController::class, 'update'])->name('eleves.update');
        Route::delete('/{eleves}', [EleveController::class, 'destroy'])->name('eleves.destroy');
    });

    Route::prefix('cycle')->group(function () {
        Route::get('/', [CycleController::class, 'paginate'])->name('cycle.index');
        Route::get('/liste', [CycleController::class, 'list'])->name('cycle.list');
        Route::post('/', [CycleController::class, 'store'])->name('cycle.store');
        Route::get('/{id}', [CycleController::class, 'show'])->name('cycle.show');
        Route::put('/{id}', [CycleController::class, 'update'])->name('cycle.update');
        Route::delete('/{id}', [CycleController::class, 'destroy'])->name('cycle.destroy');
    });

    Route::prefix('serie')->group(function () {
        Route::get('/', [SerieController::class, 'paginate'])->name('serie.index');
        Route::get('/liste', [SerieController::class, 'list'])->name('serie.list');
        Route::post('/', [SerieController::class, 'store'])->name('serie.store');
        Route::get('/{id}', [SerieController::class, 'show'])->name('serie.show');
        Route::put('/{id}', [SerieController::class, 'update'])->name('serie.update');
        Route::delete('/{id}', [SerieController::class, 'destroy'])->name('serie.destroy');
    });

    Route::prefix('matiere')->group(function () {
        Route::get('/', [MatiereController::class, 'paginate'])->name('matiere.index');
        Route::get('/liste', [MatiereController::class, 'list'])->name('matiere.list');
        Route::post('/', [MatiereController::class, 'store'])->name('matiere.store');
        Route::get('/{id}', [MatiereController::class, 'show'])->name('matiere.show');
        Route::put('/{id}', [MatiereController::class, 'update'])->name('matiere.update');
        Route::delete('/{id}', [MatiereController::class, 'destroy'])->name('matiere.destroy');
        Route::get('/{id}/enseignants', [MatiereController::class, 'enseignants'])->name('matiere.enseignants');
        Route::post('/{id}/enseignants', [MatiereController::class, 'assignerEnseignants'])->name('matiere.assigner.enseignants');
    });

    Route::prefix('affectation-enseignant')->group(function () {
        Route::get('/enseignant/{enseignantId}/matieres', [AffectationEnseignantController::class, 'matieresParEnseignant'])->name('affectation.enseignant.matieres');
        Route::post('/enseignant/{enseignantId}/matieres', [AffectationEnseignantController::class, 'assignerMatieresAEnseignant'])->name('affectation.enseignant.assigner');
        Route::get('/matiere/{matiereId}/enseignants', [AffectationEnseignantController::class, 'enseignantsParMatiere'])->name('affectation.matiere.enseignants');
        Route::post('/matiere/{matiereId}/enseignants', [AffectationEnseignantController::class, 'assignerEnseignantsAMatiere'])->name('affectation.matiere.assigner');
    });

    Route::prefix('salles')->group(function () {
        Route::get('/', [SalleController::class, 'index'])->name('salles.index');
        Route::post('/', [SalleController::class, 'store'])->name('salles.store');
        Route::get('/{id}', [SalleController::class, 'show'])->name('salles.show');
        Route::put('/{id}', [SalleController::class, 'update'])->name('salles.update');
        Route::delete('/{id}', [SalleController::class, 'destroy'])->name('salles.destroy');
    });

    Route::prefix('emplois-du-temps')->group(function () {
        Route::get('/classe/{classeId}', [EmploiDuTempsController::class, 'getByClasse'])->name('emplois-du-temps.classe');
        Route::get('/enseignant/{enseignantId}', [EmploiDuTempsController::class, 'getByEnseignant'])->name('emplois-du-temps.enseignant');
        Route::post('/', [EmploiDuTempsController::class, 'store'])->name('emplois-du-temps.store');
        Route::put('/{id}', [EmploiDuTempsController::class, 'update'])->name('emplois-du-temps.update');
        Route::delete('/{id}', [EmploiDuTempsController::class, 'destroy'])->name('emplois-du-temps.destroy');
    });
});
