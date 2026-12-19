<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Pedagogie\Models\DocumentEleve;

uses(RefreshDatabase::class);

it('stores, searches, archives and deletes student documents with permissions', function () {
    Storage::fake('local');
    $secretariat = eschoolUser(['document_eleve.management', 'document_eleve.supprimer'], 'administration');
    $eleve = eschoolStudent();

    $id = $this->actingAs($secretariat)->post("/api/dossiers-eleves/{$eleve->id}/documents", [
        'categorie' => 'acte_naissance',
        'libelle' => 'Acte de naissance original',
        'fichier' => UploadedFile::fake()->create('acte.pdf', 120, 'application/pdf'),
    ])->assertCreated()->json('data.id');

    $this->actingAs($secretariat)->getJson('/api/documents-eleves?recherche=Mabika')->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($secretariat)->get("/api/documents-eleves/{$id}/telecharger")->assertOk();
    $this->actingAs($secretariat)->patchJson("/api/documents-eleves/{$id}/archive", ['archive' => true])->assertOk()->assertJsonPath('data.archive', true);
    $this->actingAs($secretariat)->deleteJson("/api/documents-eleves/{$id}")->assertOk();
    expect(DocumentEleve::count())->toBe(0);
});

it('lets a parent read only the documents and record of their own child', function () {
    Storage::fake('local');
    $parentUser = eschoolUser(['document_eleve.consulter', 'dossier_scolaire.consulter'], 'parent');
    $child = eschoolStudent('Obame', 'Lise');
    $other = eschoolStudent('Autre', 'Eleve');
    eschoolParentOf($child, $parentUser);
    foreach ([$child, $other] as $eleve) {
        DocumentEleve::create(['eleve_id' => $eleve->id, 'categorie' => 'scolaire', 'libelle' => 'Bulletin', 'fichier_chemin' => 'x.pdf', 'fichier_nom' => 'x.pdf']);
    }

    $this->actingAs($parentUser)->getJson('/api/documents-eleves')->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($parentUser)->getJson("/api/dossiers-eleves/{$child->id}/parcours")->assertOk();
    $this->actingAs($parentUser)->getJson("/api/dossiers-eleves/{$other->id}/parcours")->assertForbidden();
});

it('provides school card and attestation data with the enrollment number', function () {
    $secretariat = eschoolUser(['carte_scolaire.management'], 'administration');
    $year = eschoolYear();
    $classe = eschoolClass($year, '4e B');
    $eleve = eschoolStudent();
    $inscription = eschoolEnroll($eleve, $classe);

    $this->actingAs($secretariat)->getJson("/api/dossiers-eleves/{$eleve->id}/carte")
        ->assertOk()
        ->assertJsonPath('data.classe', '4e B')
        ->assertJsonPath('data.numero_inscription', $inscription->fresh()->numero);
    $this->actingAs($secretariat)->getJson("/api/classes/{$classe->id}/cartes-scolaires")->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($secretariat)->getJson("/api/dossiers-eleves/{$eleve->id}/attestation?type=scolarite")
        ->assertOk()->assertJsonPath('data.annee_scolaire', '2026-2027');
});
