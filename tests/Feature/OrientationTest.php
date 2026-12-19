<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Communication\Notifications\EvenementScolaireNotification;
use Modules\Pedagogie\Models\Bulletin;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\Niveau;

uses(RefreshDatabase::class);

it('runs a 3e orientation campaign from results to the final decision with the family', function () {
    Notification::fake();
    $conseiller = eschoolUser(['orientation.3e', 'orientation.valider'], 'direction');
    $parentUser = eschoolUser([], 'parent');
    $year = eschoolYear();
    $niveau = Niveau::create(['code' => '3E', 'libelle' => 'Troisième', 'ordre' => 4, 'palier_orientation' => '3e']);
    $classe = eschoolClass($year, '3e A', ['niveau_id' => $niveau->id]);
    $eleve = eschoolStudent();
    eschoolEnroll($eleve, $classe);
    eschoolParentOf($eleve, $parentUser);
    Bulletin::create(['annee_scolaire_id' => $year->id, 'classe_id' => $classe->id, 'eleve_id' => $eleve->id, 'periode' => 'T1',
        'date_debut' => '2026-10-01', 'date_fin' => '2026-12-15', 'moyenne_generale' => 13.4, 'statut' => 'valide', 'cree_par_id' => $conseiller->id,
        'donnees' => ['matieres' => [['matiere' => 'Mathématiques', 'moyenne' => 15], ['matiere' => 'Français', 'moyenne' => 11]]]]);

    $campagneId = $this->actingAs($conseiller)->postJson('/api/orientation/campagnes', [
        'annee_scolaire_id' => $year->id, 'palier' => '3e', 'libelle' => 'Orientation post-3e', 'nombre_choix' => 2,
        'filieres' => ['Seconde S', 'Seconde L', 'Lycée technique'],
    ])->assertCreated()->json('data.id');
    $this->actingAs($conseiller)->postJson("/api/orientation/campagnes/{$campagneId}/initialiser")->assertOk();

    $dossier = $this->actingAs($conseiller)->getJson("/api/orientation/campagnes/{$campagneId}/orientations")->assertOk()->json('data.orientations.0');
    expect($dossier['moyenne_annuelle'])->toBe(13.4)->and($dossier['resultats'])->toHaveCount(2);

    $this->actingAs($parentUser)->putJson("/api/orientation/dossiers/{$dossier['id']}/choix", ['choix' => [['filiere' => 'Seconde S']]])->assertStatus(409);
    $this->actingAs($conseiller)->putJson("/api/orientation/campagnes/{$campagneId}", ['libelle' => 'Orientation post-3e', 'nombre_choix' => 2, 'statut' => 'ouverte'])->assertOk();
    $this->actingAs($parentUser)->putJson("/api/orientation/dossiers/{$dossier['id']}/choix", ['choix' => [
        ['filiere' => 'Seconde S', 'parcours' => 'Scientifique'], ['filiere' => 'Seconde L'], ['filiere' => 'Lycée technique'],
    ]])->assertStatus(422);
    $this->actingAs($parentUser)->putJson("/api/orientation/dossiers/{$dossier['id']}/choix", ['choix' => [
        ['filiere' => 'Seconde S', 'parcours' => 'Scientifique'], ['filiere' => 'Seconde L'],
    ]])->assertOk()->assertJsonPath('data.statut', 'choix_saisis');

    $this->actingAs($conseiller)->putJson("/api/orientation/dossiers/{$dossier['id']}/proposition", [
        'proposition' => 'Seconde S', 'avis_conseil' => 'favorable', 'motivation_conseil' => 'Bon niveau en sciences',
    ])->assertOk();
    $this->actingAs($parentUser)->putJson("/api/orientation/dossiers/{$dossier['id']}/avis-famille", ['avis_famille' => 'accepte'])->assertOk();
    $this->actingAs($conseiller)->postJson("/api/orientation/dossiers/{$dossier['id']}/decision", ['decision_finale' => 'Seconde S'])->assertOk();

    expect(Eleve::find($eleve->id)->statut)->toBe('orienté');
    Notification::assertSentTo($parentUser, EvenementScolaireNotification::class);
    $this->actingAs($parentUser)->getJson('/api/orientation/mes-orientations')->assertOk()->assertJsonPath('data.0.decision_finale', 'Seconde S');
    expect($this->actingAs($conseiller)->get("/api/orientation/campagnes/{$campagneId}/export?format=csv")->streamedContent())->toContain('Seconde S');

    $reo = $this->actingAs(eschoolUser(['reorientation.management', 'orientation.valider'], 'administration'))->postJson('/api/orientation/reorientations', [
        'eleve_id' => $eleve->id, 'orientation_id' => $dossier['id'], 'orientation_initiale' => 'Seconde S', 'nouvelle_orientation' => 'Seconde L',
        'motif' => 'Changement de projet', 'date_reorientation' => now()->toDateString(),
    ])->assertCreated()->json('data.id');
    $this->actingAs($conseiller)->postJson("/api/orientation/reorientations/{$reo}/decision", ['decision' => 'acceptee'])->assertOk();
    expect(Eleve::find($eleve->id)->statut)->toBe('reorienté');
});
