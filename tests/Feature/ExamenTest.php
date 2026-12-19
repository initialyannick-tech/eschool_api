<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Pedagogie\Models\ExamenCandidat;
use Modules\Pedagogie\Models\Matiere;
use Modules\Pedagogie\Models\Salle;

uses(RefreshDatabase::class);

it('organises an exam from planning to published results', function () {
    $direction = eschoolUser(['examen.management', 'resultat_examen.management'], 'direction');
    $surveillant = eschoolUser([], 'enseignant');
    $parentUser = eschoolUser([], 'parent');
    $year = eschoolYear();
    $classe = eschoolClass($year, '3e A');
    $good = eschoolStudent('Akou', 'Léa');
    $weak = eschoolStudent('Bibang', 'Tom', 'masculin');
    eschoolEnroll($good, $classe);
    eschoolEnroll($weak, $classe);
    eschoolParentOf($good, $parentUser);
    $maths = Matiere::create(['code' => 'MATH', 'libelle' => 'Mathématiques', 'actif' => true]);
    $francais = Matiere::create(['code' => 'FR', 'libelle' => 'Français', 'actif' => true]);
    $salle = Salle::create(['code' => 'S1', 'nom' => 'Salle 1', 'capacite' => 30]);

    $id = $this->actingAs($direction)->postJson('/api/examens', [
        'annee_scolaire_id' => $year->id, 'libelle' => 'BEPC blanc', 'type' => 'examen_blanc',
        'date_debut' => '2027-03-01', 'date_fin' => '2027-03-03', 'moyenne_admission' => 10,
    ])->assertCreated()->json('data.id');

    $e1 = $this->actingAs($direction)->postJson("/api/examens/{$id}/epreuves", [
        'matiere_id' => $maths->id, 'date_epreuve' => '2027-03-01', 'heure_debut' => '08:00', 'heure_fin' => '10:00', 'coefficient' => 3, 'bareme' => 20,
    ])->assertCreated()->json('data.id');
    $e2 = $this->actingAs($direction)->postJson("/api/examens/{$id}/epreuves", [
        'matiere_id' => $francais->id, 'date_epreuve' => '2027-03-01', 'heure_debut' => '09:00', 'heure_fin' => '11:00', 'coefficient' => 2, 'bareme' => 40,
    ])->assertCreated()->json('data.id');
    $this->actingAs($direction)->postJson("/api/examens/{$id}/epreuves", [
        'matiere_id' => $maths->id, 'date_epreuve' => '2027-03-02', 'heure_debut' => '08:00', 'heure_fin' => '10:00', 'coefficient' => 1, 'bareme' => 20,
    ])->assertStatus(422);

    $this->actingAs($direction)->putJson("/api/examens/epreuves/{$e1}/surveillants", ['user_ids' => [$surveillant->id]])->assertOk();
    $this->actingAs($direction)->putJson("/api/examens/epreuves/{$e2}/surveillants", ['user_ids' => [$surveillant->id]])->assertStatus(422);

    $this->actingAs($direction)->postJson("/api/examens/{$id}/candidats", ['classe_ids' => [$classe->id]])->assertCreated();
    $this->actingAs($direction)->postJson("/api/examens/{$id}/repartition", ['salle_ids' => [$salle->id]])->assertOk();
    $candidats = ExamenCandidat::query()->with('eleve')->get()->keyBy(fn ($c) => $c->eleve->nom);

    $this->actingAs($direction)->putJson("/api/examens/epreuves/{$e1}/notes", ['notes' => [
        ['candidat_id' => $candidats['Akou']->id, 'note' => 16],
        ['candidat_id' => $candidats['Bibang']->id, 'note' => 6],
    ]])->assertOk();
    $this->actingAs($direction)->putJson("/api/examens/epreuves/{$e2}/notes", ['notes' => [
        ['candidat_id' => $candidats['Akou']->id, 'note' => 28],
        ['candidat_id' => $candidats['Bibang']->id, 'note' => 41],
    ]])->assertStatus(422);
    $this->actingAs($direction)->putJson("/api/examens/epreuves/{$e2}/notes", ['notes' => [
        ['candidat_id' => $candidats['Akou']->id, 'note' => 28],
        ['candidat_id' => $candidats['Bibang']->id, 'absent' => true],
    ]])->assertOk();

    $this->actingAs($direction)->postJson("/api/examens/{$id}/publier")->assertStatus(422);
    $this->actingAs($direction)->postJson("/api/examens/{$id}/deliberer")->assertOk();
    $akou = ExamenCandidat::find($candidats['Akou']->id);
    // (16/20*20*3 + 28/40*20*2) / 5 = (48 + 28) / 5 = 15.2
    expect($akou->moyenne)->toBe(15.2)->and($akou->rang)->toBe(1)->and($akou->decision)->toBe('admis')->and($akou->mention)->toBe('Bien');
    expect(ExamenCandidat::find($candidats['Bibang']->id)->decision)->toBe('ajourne');

    $this->actingAs($direction)->postJson("/api/examens/{$id}/publier")->assertOk();
    $this->actingAs($direction)->putJson("/api/examens/epreuves/{$e1}/notes", ['notes' => [['candidat_id' => $akou->id, 'note' => 20]]])->assertStatus(409);
    $this->actingAs($parentUser)->getJson('/api/examens/mes-resultats')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.mention', 'Bien');
});
