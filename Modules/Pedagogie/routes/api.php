<?php

use Illuminate\Support\Facades\Route;
use Modules\Pedagogie\Http\Controllers\AffectationEnseignantController;
use Modules\Pedagogie\Http\Controllers\CahierTexteController;
use Modules\Pedagogie\Http\Controllers\ClasseController;
use Modules\Pedagogie\Http\Controllers\CycleController;
use Modules\Pedagogie\Http\Controllers\DisciplineController;
use Modules\Pedagogie\Http\Controllers\DocumentEleveController;
use Modules\Pedagogie\Http\Controllers\DossierFamilleController;
use Modules\Pedagogie\Http\Controllers\DossierScolaireController;
use Modules\Pedagogie\Http\Controllers\EleveController;
use Modules\Pedagogie\Http\Controllers\EmploiDuTempsController;
use Modules\Pedagogie\Http\Controllers\ExamenController;
use Modules\Pedagogie\Http\Controllers\InscriptionController;
use Modules\Pedagogie\Http\Controllers\MatiereController;
use Modules\Pedagogie\Http\Controllers\NiveauController;
use Modules\Pedagogie\Http\Controllers\ParentController;
use Modules\Pedagogie\Http\Controllers\PreinscriptionController;
use Modules\Pedagogie\Http\Controllers\ReinscriptionController;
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
        Route::post('/evaluations/{evaluationId}/notes/valider', [SuiviScolaireController::class, 'validateNotes'])->name('suivi-scolaire.notes.validate');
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

/*
|--------------------------------------------------------------------------
| Compléments : niveaux
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->group(function () {
    Route::prefix('niveaux')->name('niveaux.')->group(function () {
        Route::get('/', [NiveauController::class, 'index'])->name('index');
        Route::get('/classes', [NiveauController::class, 'classes'])->name('classes');
        Route::post('/', [NiveauController::class, 'store'])->name('store');
        Route::put('/{id}', [NiveauController::class, 'update'])->name('update');
        Route::delete('/{id}', [NiveauController::class, 'destroy'])->name('destroy');
        Route::put('/{id}/classes', [NiveauController::class, 'assignClasses'])->name('assign-classes');
    });
});

/*
|--------------------------------------------------------------------------
| Compléments : dossier famille, préinscriptions et réinscriptions
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->group(function () {
    Route::post('/parents/dossier', [DossierFamilleController::class, 'store'])->name('parents.dossier');

    Route::prefix('preinscriptions')->name('preinscriptions.')->group(function () {
        Route::get('/references', [PreinscriptionController::class, 'references'])->name('references');
        Route::get('/', [PreinscriptionController::class, 'index'])->name('index');
        Route::post('/', [PreinscriptionController::class, 'store'])->name('store');
        Route::put('/{id}', [PreinscriptionController::class, 'update'])->name('update');
        Route::post('/{id}/affecter', [PreinscriptionController::class, 'affecter'])->name('affecter');
        Route::post('/{id}/{etape}', [PreinscriptionController::class, 'transition'])
            ->whereIn('etape', ['deposer', 'verifier', 'valider', 'rejeter', 'confirmer'])->name('transition');
    });

    Route::prefix('reinscriptions')->name('reinscriptions.')->group(function () {
        Route::get('/candidats', [ReinscriptionController::class, 'candidates'])->name('candidates');
        Route::post('/', [ReinscriptionController::class, 'store'])->name('store');
    });
});

/*
|--------------------------------------------------------------------------
| Compléments : dossier scolaire, documents, carte scolaire, attestations
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/documents-eleves/categories', [DocumentEleveController::class, 'categories'])->name('documents-eleves.categories');
    Route::get('/documents-eleves', [DocumentEleveController::class, 'index'])->name('documents-eleves.index');
    Route::get('/documents-eleves/{id}/telecharger', [DocumentEleveController::class, 'download'])->name('documents-eleves.download');
    Route::patch('/documents-eleves/{id}/archive', [DocumentEleveController::class, 'archive'])->name('documents-eleves.archive');
    Route::delete('/documents-eleves/{id}', [DocumentEleveController::class, 'destroy'])->name('documents-eleves.destroy');
    Route::post('/dossiers-eleves/{eleveId}/documents', [DocumentEleveController::class, 'store'])->name('documents-eleves.store');

    Route::get('/dossiers-eleves/{eleveId}/parcours', [DossierScolaireController::class, 'parcours'])->name('dossiers-eleves.parcours');
    Route::get('/dossiers-eleves/{eleveId}/carte', [DossierScolaireController::class, 'carte'])->name('dossiers-eleves.carte');
    Route::get('/dossiers-eleves/{eleveId}/attestation', [DossierScolaireController::class, 'attestation'])->name('dossiers-eleves.attestation');
    Route::post('/dossiers-eleves/{eleveId}/photo', [DossierScolaireController::class, 'uploadPhoto'])->name('dossiers-eleves.photo');
    Route::get('/classes/{classeId}/cartes-scolaires', [DossierScolaireController::class, 'cartesClasse'])->name('classes.cartes');
});

/*
|--------------------------------------------------------------------------
| Compléments : suivi disciplinaire
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->prefix('discipline')->name('discipline.')->group(function () {
    Route::get('/references', [DisciplineController::class, 'references'])->name('references');
    Route::get('/', [DisciplineController::class, 'index'])->name('index');
    Route::post('/', [DisciplineController::class, 'store'])->name('store');
    Route::put('/{id}', [DisciplineController::class, 'update'])->name('update');
    Route::post('/{id}/cloturer', [DisciplineController::class, 'close'])->name('close');
    Route::post('/{id}/notifier', [DisciplineController::class, 'notify'])->name('notify');
});

/*
|--------------------------------------------------------------------------
| Compléments : cahier de textes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->prefix('cahier-textes')->name('cahier-textes.')->group(function () {
    Route::get('/references', [CahierTexteController::class, 'references'])->name('references');
    Route::get('/avancement', [CahierTexteController::class, 'avancement'])->name('avancement');
    Route::get('/', [CahierTexteController::class, 'index'])->name('index');
    Route::post('/', [CahierTexteController::class, 'store'])->name('store');
    Route::put('/{id}', [CahierTexteController::class, 'update'])->name('update');
    Route::delete('/{id}', [CahierTexteController::class, 'destroy'])->name('destroy');
    Route::post('/{id}/viser', [CahierTexteController::class, 'viser'])->name('viser');
});

/*
|--------------------------------------------------------------------------
| Compléments : examens
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->prefix('examens')->name('examens.')->group(function () {
    $controller = ExamenController::class;
    Route::get('/references', [$controller, 'references'])->name('references');
    Route::get('/mes-resultats', [$controller, 'mesResultats'])->name('mes-resultats');
    Route::get('/', [$controller, 'index'])->name('index');
    Route::post('/', [$controller, 'store'])->name('store');
    Route::get('/{id}', [$controller, 'show'])->whereNumber('id')->name('show');
    Route::put('/{id}', [$controller, 'update'])->whereNumber('id')->name('update');
    Route::delete('/{id}', [$controller, 'destroy'])->whereNumber('id')->name('destroy');
    Route::post('/{examenId}/epreuves', [$controller, 'storeEpreuve'])->name('epreuves.store');
    Route::put('/epreuves/{epreuveId}', [$controller, 'updateEpreuve'])->name('epreuves.update');
    Route::delete('/epreuves/{epreuveId}', [$controller, 'destroyEpreuve'])->name('epreuves.destroy');
    Route::put('/epreuves/{epreuveId}/surveillants', [$controller, 'surveillants'])->name('epreuves.surveillants');
    Route::get('/epreuves/{epreuveId}/notes', [$controller, 'notesRoster'])->name('epreuves.notes');
    Route::put('/epreuves/{epreuveId}/notes', [$controller, 'storeNotes'])->name('epreuves.notes.store');
    Route::post('/{examenId}/candidats', [$controller, 'addCandidats'])->name('candidats.store');
    Route::delete('/candidats/{candidatId}', [$controller, 'removeCandidat'])->name('candidats.destroy');
    Route::post('/{examenId}/repartition', [$controller, 'repartir'])->name('repartition');
    Route::post('/{examenId}/deliberer', [$controller, 'deliberer'])->name('deliberer');
    Route::post('/{examenId}/publier', [$controller, 'publier'])->name('publier');
});
