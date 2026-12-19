<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\User;
use Modules\Finance\Models\Facture;
use Modules\Finance\Models\Tarif;
use Modules\Finance\Models\TypeFrais;
use Modules\Pedagogie\Models\Bulletin;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\Preinscription;

uses(RefreshDatabase::class);

function preinscriptionStaff(): User
{
    return eschoolUser([
        'preinscription.management', 'preinscription.valider', 'preinscription.rejeter',
        'inscription.management', 'inscription.valider', 'reinscription.management',
    ], 'administration');
}

it('runs the full pre-registration workflow up to a confirmed, invoiced enrollment', function () {
    $staff = preinscriptionStaff();
    $year = eschoolYear();
    $classe = eschoolClass($year, '6e A');
    $type = TypeFrais::create(['libelle' => 'Inscription']);
    Tarif::create(['type_frais_id' => $type->id, 'annee_scolaire_id' => $year->id, 'montant' => 75000, 'actif' => true]);

    $id = $this->actingAs($staff)->postJson('/api/preinscriptions', [
        'annee_scolaire_id' => $year->id,
        'classe_souhaitee_id' => $classe->id,
        'eleve' => ['nom' => 'Nzé', 'prenom' => 'Paul', 'sexe' => 'masculin', 'date_naissance' => '2014-02-01', 'lieu_naissance' => 'Oyem'],
        'parent' => ['nom' => 'Nzé', 'prenom' => 'Marie', 'telephone' => '066000000', 'relation' => 'mere'],
        'pieces' => ['acte_naissance' => true],
    ])->assertCreated()->assertJsonPath('data.statut', 'preinscrite')->json('data.id');

    $this->actingAs($staff)->postJson("/api/preinscriptions/{$id}/deposer")->assertOk();
    $this->actingAs($staff)->postJson("/api/preinscriptions/{$id}/verifier")->assertStatus(422);
    $this->actingAs($staff)->postJson("/api/preinscriptions/{$id}/verifier", ['pieces' => ['acte_naissance' => true, 'photos' => true]])
        ->assertOk()->assertJsonPath('data.statut', 'verifiee');
    $this->actingAs($staff)->postJson("/api/preinscriptions/{$id}/valider")->assertOk()->assertJsonPath('data.statut', 'validee');

    $response = $this->actingAs($staff)->postJson("/api/preinscriptions/{$id}/affecter", [
        'classe_id' => $classe->id,
        'generer_facture' => true,
    ])->assertOk()->assertJsonPath('data.statut', 'affectee');

    expect($response->json('data.inscription.numero'))->toStartWith('INS-2026-');
    expect(Facture::query()->where('eleve_id', $response->json('data.eleve.id'))->value('montant_total'))->toBe(75000);

    $this->actingAs($staff)->postJson("/api/preinscriptions/{$id}/confirmer")->assertOk();
    expect(Inscription::query()->first()->statut)->toBe('confirmee');
});

it('requires a reason to reject a pre-registration and blocks forbidden users', function () {
    $staff = preinscriptionStaff();
    $teacher = eschoolUser(['note.saisir'], 'enseignant');
    $year = eschoolYear();
    $eleve = eschoolStudent();
    $preinscription = Preinscription::create([
        'eleve_id' => $eleve->id, 'annee_scolaire_id' => $year->id, 'statut' => 'preinscrite', 'cree_par_id' => $staff->id,
    ]);

    $this->actingAs($teacher)->getJson('/api/preinscriptions')->assertForbidden();
    $this->actingAs($staff)->postJson("/api/preinscriptions/{$preinscription->id}/rejeter")->assertStatus(422);
    $this->actingAs($staff)->postJson("/api/preinscriptions/{$preinscription->id}/rejeter", ['motif' => 'Dossier incomplet'])
        ->assertOk()->assertJsonPath('data.statut', 'rejetee');
    $this->actingAs($staff)->getJson("/api/preinscriptions?annee_scolaire_id={$year->id}")
        ->assertOk()->assertJsonPath('compteurs.rejetee', 1);
});

it('re-enrolls a previous year class into the new year and keeps history', function () {
    $staff = preinscriptionStaff();
    $previous = eschoolYear('2025-2026', false);
    $next = eschoolYear('2026-2027');
    $source = eschoolClass($previous, '6e A');
    $target = eschoolClass($next, '5e A', ['capacite' => 1]);
    $first = eschoolStudent('Ondo', 'Léa');
    $second = eschoolStudent('Mba', 'Tom', 'masculin');
    eschoolEnroll($first, $source);
    eschoolEnroll($second, $source);
    Bulletin::create([
        'annee_scolaire_id' => $previous->id, 'classe_id' => $source->id, 'eleve_id' => $first->id, 'periode' => 'Trimestre 3',
        'date_debut' => '2026-04-01', 'date_fin' => '2026-06-30', 'moyenne_generale' => 14.5, 'decision' => 'admis',
        'donnees' => [], 'statut' => 'valide', 'cree_par_id' => $staff->id,
    ]);

    $this->actingAs($staff)->getJson("/api/reinscriptions/candidats?classe_source_id={$source->id}&annee_cible_id={$next->id}")
        ->assertOk()
        ->assertJsonCount(2, 'data.eleves')
        ->assertJsonFragment(['decision' => 'admis']);

    $response = $this->actingAs($staff)->postJson('/api/reinscriptions', [
        'annee_cible_id' => $next->id,
        'classe_cible_id' => $target->id,
        'eleve_ids' => [$first->id, $second->id],
    ])->assertCreated();

    expect(collect($response->json('data'))->where('succes', true))->toHaveCount(1);
    expect(Inscription::query()->where('eleve_id', $second->id)->count())->toBe(2);
    expect(collect($response->json('data'))->firstWhere('succes', false)['erreur'])->toContain('capacité');
    expect(Inscription::query()->where('annee_scolaire_id', $next->id)->value('type'))->toBe('reinscription');
});
