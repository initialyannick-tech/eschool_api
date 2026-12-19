<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\Admin\Models\Permission;
use Modules\Admin\Models\Role;
use Modules\Admin\Models\User;
use Modules\Communication\Notifications\EvenementScolaireNotification;
use Modules\Finance\Models\Facture;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\Bulletin;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Cycle;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\EmploiDuTemps;
use Modules\Pedagogie\Models\Evaluation;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\Matiere;
use Modules\Pedagogie\Models\ParentModel;

uses(RefreshDatabase::class);

function suiviUser(array $permissions, string $roleCode = 'enseignant'): User
{
    $role = Role::firstOrCreate(
        ['code' => $roleCode],
        ['libelle' => Str::title(str_replace('_', ' ', $roleCode))],
    );
    $permissionModels = collect($permissions)->map(fn (string $code) => Permission::firstOrCreate(
        ['code' => $code],
        ['libelle' => $code],
    ));
    $role->permissions()->sync($permissionModels->pluck('id'));

    return User::create([
        'nom' => 'Nziengui',
        'prenom' => 'Paul',
        'email' => uniqid('suivi-').'@example.com',
        'password' => 'secret',
        'role_id' => $role->id,
    ]);
}

function suiviStudent(string $name): Eleve
{
    return Eleve::create([
        'nom' => $name,
        'prenom' => 'Aline',
        'sexe' => 'feminin',
        'date_naissance' => '2012-04-15',
        'lieu_naissance' => 'Libreville',
    ]);
}

it('records grades and attendance, generates ranked bulletins, locks validated results and scopes parent portal data', function () {
    Notification::fake();
    $teacher = suiviUser([
        'evaluation.management',
        'note.saisir',
        'absence.saisir',
        'bulletin.generer',
        'bulletin.valider',
    ]);
    $parentUser = suiviUser(['note.consulter', 'bulletin.consulter', 'absence.consulter'], 'parent');
    $year = AnneeScolaire::create([
        'libelle' => '2026-2027',
        'annee_debut' => 2026,
        'annee_fin' => 2027,
        'statut' => 'ouverte',
        'active' => true,
    ]);
    $cycle = Cycle::create(['code' => 'COL', 'libelle' => 'Collège', 'actif' => true]);
    $class = Classe::create([
        'annee_scolaire_id' => $year->id,
        'cycle_id' => $cycle->id,
        'nom' => '6e A',
        'capacite' => 30,
        'actif' => true,
    ]);
    $subject = Matiere::create(['libelle' => 'Mathématiques', 'coefficient' => 2, 'actif' => true]);
    $student = suiviStudent('Mabika');
    $parent = ParentModel::create([
        'nom' => 'Mabika',
        'prenom' => 'Marie',
        'telephone' => '06000000',
        'email' => $parentUser->email,
        'user_id' => $parentUser->id,
    ]);
    $parent->eleves()->attach($student->id, [
        'relation' => 'Mère',
        'responsable_principal' => true,
        'responsable_financier' => true,
    ]);
    Inscription::create([
        'eleve_id' => $student->id,
        'classe_id' => $class->id,
        'annee_scolaire_id' => $year->id,
        'date_inscription' => '2026-09-01',
        'statut' => 'confirmee',
    ]);
    $schedule = EmploiDuTemps::create([
        'annee_scolaire_id' => $year->id,
        'classe_id' => $class->id,
        'matiere_id' => $subject->id,
        'enseignant_id' => $teacher->id,
        'jour_semaine' => 'lundi',
        'heure_debut' => '08:00',
        'heure_fin' => '09:00',
        'type_cours' => 'CM',
        'actif' => true,
    ]);

    $evaluationResponse = $this->actingAs($teacher, 'sanctum')
        ->postJson('/api/suivi-scolaire/evaluations', [
            'annee_scolaire_id' => $year->id,
            'classe_id' => $class->id,
            'matiere_id' => $subject->id,
            'libelle' => 'Devoir 1',
            'type' => 'Devoir',
            'periode' => 'Trimestre 1',
            'date_evaluation' => '2026-10-10',
            'bareme' => 20,
            'coefficient' => 1,
        ])
        ->assertCreated();
    $evaluation = Evaluation::findOrFail($evaluationResponse->json('data.id'));

    $this->actingAs($teacher, 'sanctum')
        ->putJson('/api/suivi-scolaire/evaluations/'.$evaluation->id.'/notes', [
            'notes' => [['eleve_id' => $student->id, 'valeur' => 15]],
        ])
        ->assertOk();
    $this->actingAs($parentUser, 'sanctum')
        ->getJson('/api/communication/portal')
        ->assertOk()
        ->assertJsonCount(0, 'data.children.0.notes');
    $this->actingAs($teacher, 'sanctum')
        ->putJson('/api/suivi-scolaire/evaluations/'.$evaluation->id.'/notes', [
            'notes' => [['eleve_id' => $student->id, 'valeur' => 16]],
        ])
        ->assertUnprocessable();
    $this->actingAs($teacher, 'sanctum')
        ->putJson('/api/suivi-scolaire/evaluations/'.$evaluation->id.'/notes', [
            'notes' => [['eleve_id' => $student->id, 'valeur' => 16, 'motif' => 'Correction après vérification']],
        ])
        ->assertOk();
    $this->assertDatabaseHas('historique_notes', [
        'valeur_ancienne' => 15,
        'valeur_nouvelle' => 16,
        'motif' => 'Correction après vérification',
    ]);
    $this->assertDatabaseHas('notes', [
        'evaluation_id' => $evaluation->id,
        'eleve_id' => $student->id,
        'statut' => 'en_attente',
        'valide_par_id' => null,
    ]);
    $director = suiviUser(['note.valider'], 'direction');
    $this->actingAs($director, 'sanctum')
        ->postJson('/api/suivi-scolaire/evaluations/'.$evaluation->id.'/notes/valider')
        ->assertOk()
        ->assertJsonPath('data.nombre', 1);
    $this->assertDatabaseHas('notes', [
        'evaluation_id' => $evaluation->id,
        'eleve_id' => $student->id,
        'statut' => 'valide',
        'valide_par_id' => $director->id,
    ]);
    Notification::assertSentTo($parentUser, EvenementScolaireNotification::class, fn (EvenementScolaireNotification $notification): bool => $notification->toArray($parentUser)['type'] === 'note');
    $this->actingAs($parentUser, 'sanctum')
        ->getJson('/api/communication/portal')
        ->assertOk()
        ->assertJsonCount(1, 'data.children.0.notes');

    $this->actingAs($teacher, 'sanctum')
        ->postJson('/api/suivi-scolaire/appels', [
            'emploi_du_temps_id' => $schedule->id,
            'date' => '2026-10-12',
            'presences' => [[
                'eleve_id' => $student->id,
                'statut' => 'retard',
                'minutes_retard' => 10,
                'motif' => 'Transport',
                'heure' => '08:15',
                'justification' => 'Incident de transport',
                'observation' => 'Arrivée constatée à la première heure',
            ]],
        ])
        ->assertOk();
    $this->assertDatabaseHas('presences', [
        'eleve_id' => $student->id,
        'statut' => 'retard',
        'minutes_retard' => 10,
        'heure' => '08:15',
        'justification' => 'Incident de transport',
    ]);
    $this->actingAs($teacher, 'sanctum')
        ->postJson('/api/suivi-scolaire/appels', [
            'emploi_du_temps_id' => $schedule->id,
            'date' => '2026-10-13',
            'presences' => [['eleve_id' => $student->id, 'statut' => 'present']],
        ])
        ->assertUnprocessable();

    $bulletinResponse = $this->actingAs($teacher, 'sanctum')
        ->postJson('/api/suivi-scolaire/bulletins/generer', [
            'annee_scolaire_id' => $year->id,
            'classe_id' => $class->id,
            'periode' => 'Trimestre 1',
            'date_debut' => '2026-09-01',
            'date_fin' => '2026-12-01',
        ])
        ->assertOk()
        ->assertJsonPath('data.0.moyenne_generale', 16)
        ->assertJsonPath('data.0.rang', 1)
        ->assertJsonPath('data.0.donnees.matieres.0.coefficient', 2)
        ->assertJsonPath('data.0.donnees.assiduite.retards', 1);
    $bulletin = Bulletin::findOrFail($bulletinResponse->json('data.0.id'));

    $this->actingAs($teacher, 'sanctum')
        ->putJson('/api/suivi-scolaire/bulletins/'.$bulletin->id, [
            'decision' => 'admis',
            'appreciation' => 'Très bon travail.',
            'valider' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.statut', 'valide')
        ->assertJsonPath('data.appreciation', 'Très bon travail.');
    $this->actingAs($teacher, 'sanctum')
        ->putJson('/api/suivi-scolaire/evaluations/'.$evaluation->id.'/notes', [
            'notes' => [['eleve_id' => $student->id, 'valeur' => 17, 'motif' => 'Nouvelle modification']],
        ])
        ->assertStatus(409);

    $otherStudent = suiviStudent('Ondo');
    Facture::create([
        'eleve_id' => $student->id,
        'parent_id' => $parent->id,
        'annee_scolaire_id' => $year->id,
        'date_facture' => '2026-09-01',
        'montant_total' => 100000,
        'montant_paye' => 25000,
        'statut' => 'partiellement_payee',
        'cree_par_id' => $teacher->id,
    ]);
    Facture::create([
        'eleve_id' => $otherStudent->id,
        'annee_scolaire_id' => $year->id,
        'date_facture' => '2026-09-01',
        'montant_total' => 200000,
        'cree_par_id' => $teacher->id,
    ]);

    $this->actingAs($parentUser, 'sanctum')
        ->getJson('/api/communication/portal')
        ->assertOk()
        ->assertJsonCount(1, 'data.children')
        ->assertJsonCount(1, 'data.children.0.notes')
        ->assertJsonCount(1, 'data.children.0.presences')
        ->assertJsonCount(1, 'data.children.0.bulletins')
        ->assertJsonCount(1, 'data.children.0.factures')
        ->assertJsonPath('data.children.0.factures.0.montant_restant', 75000);
    $this->actingAs($parentUser, 'sanctum')
        ->getJson('/api/suivi-scolaire/evaluations')
        ->assertForbidden();
    $this->actingAs($parentUser, 'sanctum')
        ->getJson('/api/suivi-scolaire/bulletins')
        ->assertForbidden();
    $this->actingAs($parentUser, 'sanctum')
        ->getJson('/api/suivi-scolaire/appels/eleves?emploi_du_temps_id='.$schedule->id.'&date=2026-10-12')
        ->assertForbidden();
});

it('does not expose evaluations to an unassigned teacher', function () {
    $teacher = suiviUser(['evaluation.management']);

    $this->actingAs($teacher, 'sanctum')
        ->getJson('/api/suivi-scolaire/evaluations')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('notifies linked parents when an absence is recorded and avoids duplicate notices', function () {
    Notification::fake();

    $teacher = suiviUser(['absence.saisir']);
    $parentUser = suiviUser(['espace_parent.consulter'], 'parent');
    $year = AnneeScolaire::create([
        'libelle' => '2026-2027',
        'annee_debut' => 2026,
        'annee_fin' => 2027,
        'statut' => 'ouverte',
        'active' => true,
    ]);
    $cycle = Cycle::create(['code' => 'COL', 'libelle' => 'Collège', 'actif' => true]);
    $class = Classe::create([
        'annee_scolaire_id' => $year->id,
        'cycle_id' => $cycle->id,
        'nom' => '6e A',
        'capacite' => 30,
        'actif' => true,
    ]);
    $subject = Matiere::create(['libelle' => 'Mathématiques', 'coefficient' => 1, 'actif' => true]);
    $student = suiviStudent('Mabika');
    Inscription::create([
        'eleve_id' => $student->id,
        'classe_id' => $class->id,
        'annee_scolaire_id' => $year->id,
        'date_inscription' => '2026-09-01',
        'statut' => 'confirmee',
    ]);
    $parent = ParentModel::create([
        'nom' => 'Mabika',
        'prenom' => 'Marie',
        'telephone' => '06000000',
        'email' => $parentUser->email,
        'user_id' => $parentUser->id,
    ]);
    $parent->eleves()->attach($student->id, [
        'relation' => 'Mère',
        'responsable_principal' => true,
        'responsable_financier' => true,
    ]);
    $schedule = EmploiDuTemps::create([
        'annee_scolaire_id' => $year->id,
        'classe_id' => $class->id,
        'matiere_id' => $subject->id,
        'enseignant_id' => $teacher->id,
        'jour_semaine' => 'lundi',
        'heure_debut' => '08:00',
        'heure_fin' => '09:00',
        'type_cours' => 'CM',
        'actif' => true,
    ]);

    $payload = [
        'emploi_du_temps_id' => $schedule->id,
        'date' => '2026-10-12',
        'presences' => [['eleve_id' => $student->id, 'statut' => 'absent_non_justifie']],
    ];

    $this->actingAs($teacher, 'sanctum')
        ->postJson('/api/suivi-scolaire/appels', $payload)
        ->assertOk();
    Notification::assertSentTo($parentUser, EvenementScolaireNotification::class, function ($notification): bool {
        return $notification->toArray(new stdClass)['type'] === 'absence';
    });

    $this->actingAs($teacher, 'sanctum')
        ->postJson('/api/suivi-scolaire/appels', $payload)
        ->assertOk();
    Notification::assertSentToTimes($parentUser, EvenementScolaireNotification::class, 1);
});

it('returns JSON for unauthenticated API requests without an Accept header', function () {
    $this->get('/api/suivi-scolaire/evaluations')
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Unauthenticated.');
});

it('allows authorized staff to configure the subject coefficient', function () {
    $staff = suiviUser(['matiere.management'], 'direction');

    $this->actingAs($staff, 'sanctum')
        ->postJson('/api/matiere', [
            'libelle' => 'Physique',
            'description' => 'Sciences physiques',
            'coefficient' => 2.5,
            'actif' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.coefficient', 2.5);
});
