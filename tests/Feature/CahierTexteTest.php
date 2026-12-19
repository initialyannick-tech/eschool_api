<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lets a teacher fill the logbook for their classes only and the direction sign it off', function () {
    $teacher = eschoolUser(['cahier_texte.management'], 'enseignant');
    $direction = eschoolUser(['cahier_texte.consulter'], 'direction');
    $year = eschoolYear();
    $year->update(['date_ouverture' => now()->subWeeks(4)->toDateString()]);
    $classe = eschoolClass($year, '5e A');
    $other = eschoolClass($year, '5e B');
    $slot = eschoolSchedule($classe, $teacher);

    $payload = [
        'classe_id' => $classe->id, 'matiere_id' => $slot->matiere_id, 'date_seance' => now()->toDateString(),
        'chapitre' => 'Fractions', 'contenu' => 'Addition de fractions', 'devoirs' => 'Exercices 1 à 5',
    ];
    $id = $this->actingAs($teacher)->postJson('/api/cahier-textes', $payload)->assertCreated()->json('data.id');
    $this->actingAs($teacher)->postJson('/api/cahier-textes', ['classe_id' => $other->id] + $payload)->assertForbidden();

    $this->actingAs($direction)->postJson("/api/cahier-textes/{$id}/viser", ['commentaire' => 'Conforme'])->assertOk()->assertJsonPath('data.vise', true);
    $this->actingAs($teacher)->putJson("/api/cahier-textes/{$id}", $payload)->assertStatus(409);
    $this->actingAs($teacher)->postJson("/api/cahier-textes/{$id}/viser")->assertForbidden();

    $avancement = $this->actingAs($direction)->getJson("/api/cahier-textes/avancement?annee_scolaire_id={$year->id}")->assertOk();
    expect($avancement->json('data.lignes.0.seances_realisees'))->toBe(1);
    expect($avancement->json('data.lignes.0.seances_prevues'))->toBe(4);
});

it('shows homework of their child class to a parent', function () {
    $teacher = eschoolUser(['cahier_texte.management'], 'enseignant');
    $parentUser = eschoolUser([], 'parent');
    $year = eschoolYear();
    $classe = eschoolClass($year);
    $slot = eschoolSchedule($classe, $teacher);
    $eleve = eschoolStudent();
    eschoolEnroll($eleve, $classe);
    eschoolParentOf($eleve, $parentUser);
    $this->actingAs($teacher)->postJson('/api/cahier-textes', [
        'classe_id' => $classe->id, 'matiere_id' => $slot->matiere_id, 'date_seance' => now()->toDateString(),
        'chapitre' => 'Géométrie', 'contenu' => 'Triangles',
    ])->assertCreated();

    $this->actingAs($parentUser)->getJson('/api/cahier-textes')->assertOk()->assertJsonCount(1, 'data');
});
