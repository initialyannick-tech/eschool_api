<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\AuditLog;
use Modules\Pedagogie\Models\Classe;

uses(RefreshDatabase::class);

it('configures the school once and exposes it to every signed-in user', function () {
    Storage::fake('local');
    $admin = eschoolUser(['etablissement.management'], 'super_admin');
    $teacher = eschoolUser([], 'enseignant');

    $this->actingAs($admin)->putJson('/api/etablissement', [
        'nom' => 'Lycée Excellence',
        'ville' => 'Libreville',
        'statut' => 'prive_reconnu',
        'directeur' => 'M. Obame',
        'mode_seuil_paiement' => 'pourcentage',
        'valeur_seuil_paiement' => 30,
        'expiration_session_minutes' => 90,
    ])->assertOk()->assertJsonPath('data.nom', 'Lycée Excellence');
    $this->assertDatabaseHas('etablissements', [
        'mode_seuil_paiement' => 'pourcentage',
        'valeur_seuil_paiement' => 30,
        'expiration_session_minutes' => 90,
    ]);
    $this->actingAs($admin)->putJson('/api/etablissement', [
        'nom' => 'Lycée Excellence',
        'statut' => 'prive_reconnu',
        'mode_seuil_paiement' => 'pourcentage',
    ])->assertUnprocessable();
    $this->actingAs($admin)->putJson('/api/etablissement', [
        'nom' => 'Lycée Excellence',
        'statut' => 'prive_reconnu',
        'mode_seuil_paiement' => 'aucun',
        'valeur_seuil_paiement' => 0,
        'expiration_session_minutes' => 90,
    ])->assertOk();

    $this->actingAs($admin)->post('/api/etablissement/logo', [
        'logo' => UploadedFile::fake()->image('logo.png', 80, 80),
    ])->assertOk();

    $this->actingAs($teacher)->getJson('/api/etablissement')
        ->assertOk()
        ->assertJsonPath('data.nom', 'Lycée Excellence')
        ->assertJsonPath('data.peut_modifier', false)
        ->assertJson(fn ($json) => $json->where('data.logo', fn ($logo) => str_starts_with($logo, 'data:image'))->etc());

    $this->actingAs($teacher)->putJson('/api/etablissement', ['nom' => 'X', 'statut' => 'public'])->assertForbidden();
    expect(AuditLog::query()->where('module', 'Paramètres')->count())->toBeGreaterThanOrEqual(2);
});

it('manages cycles, series and levels and attaches classes to a level', function () {
    $admin = eschoolUser(['niveau.management', 'cycle.management', 'serie.management'], 'administration');
    $year = eschoolYear();
    $classe = eschoolClass($year, '3e A');

    $this->actingAs($admin)->postJson('/api/serie', ['code' => 'C', 'libelle' => 'Série C'])->assertOk()->assertJsonPath('data.code', 'C');
    $cycleId = $this->actingAs($admin)->postJson('/api/cycle', ['code' => 'LYC', 'libelle' => 'Lycée'])->json('data.id');
    $this->actingAs($admin)->putJson("/api/cycle/{$cycleId}", ['code' => 'LYC', 'libelle' => 'Lycée général', 'actif' => true])
        ->assertOk()->assertJsonPath('data.libelle', 'Lycée général');

    $levelId = $this->actingAs($admin)->postJson('/api/niveaux', [
        'code' => '3E', 'libelle' => 'Troisième', 'ordre' => 4, 'palier_orientation' => '3e',
    ])->assertCreated()->json('data.id');

    $this->actingAs($admin)->putJson("/api/niveaux/{$levelId}/classes", ['classe_ids' => [$classe->id]])->assertOk();
    expect(Classe::find($classe->id)->niveau_id)->toBe($levelId);

    $this->actingAs($admin)->deleteJson("/api/niveaux/{$levelId}")->assertStatus(409);
    $this->actingAs($admin)->deleteJson('/api/cycle/'.$classe->cycle_id)->assertStatus(400);
});

it('records sensitive operations in the activity journal', function () {
    $auditor = eschoolUser(['audit.consulter'], 'super_admin');
    $other = eschoolUser([], 'comptable');
    $eleve = eschoolStudent();
    $eleve->update(['nom' => 'Nouveau']);

    $response = $this->actingAs($auditor)->getJson('/api/journal-activite?module=Administration')->assertOk();
    expect(collect($response->json('data'))->pluck('action')->all())->toContain('creation', 'modification');

    $this->actingAs($other)->getJson('/api/journal-activite')->assertForbidden();
});
