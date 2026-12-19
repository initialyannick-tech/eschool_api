<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Communication\Notifications\EvenementScolaireNotification;
use Modules\Pedagogie\Models\Eleve;

uses(RefreshDatabase::class);

it('records a suspension, notifies the parent account and lifts it when closed', function () {
    Notification::fake();
    $cpe = eschoolUser(['discipline.management'], 'direction');
    $parentUser = eschoolUser([], 'parent');
    $year = eschoolYear();
    $eleve = eschoolStudent();
    eschoolEnroll($eleve, eschoolClass($year));
    eschoolParentOf($eleve, $parentUser);

    $id = $this->actingAs($cpe)->postJson('/api/discipline', [
        'eleve_id' => $eleve->id,
        'type' => 'sanction',
        'sanction' => 'suspendu',
        'titre' => 'Bagarre dans la cour',
        'date_evenement' => now()->toDateString(),
        'date_debut' => now()->toDateString(),
        'date_fin' => now()->addDays(3)->toDateString(),
    ])->assertCreated()->assertJsonPath('data.classe', '6e A')->assertJsonPath('data.parent_notifie', true)->json('data.id');

    expect(Eleve::find($eleve->id)->statut)->toBe('suspendu');
    Notification::assertSentTo($parentUser, EvenementScolaireNotification::class);

    $this->actingAs($cpe)->postJson("/api/discipline/{$id}/cloturer", ['decision' => 'Sanction purgée'])->assertOk();
    expect(Eleve::find($eleve->id)->statut)->toBe('inscrit');

    $this->actingAs($parentUser)->getJson('/api/discipline')->assertOk()->assertJsonCount(1, 'data');
});

it('enforces type permissions and convocation details', function () {
    $teacher = eschoolUser(['incident.management'], 'enseignant');
    $eleve = eschoolStudent();

    $this->actingAs($teacher)->postJson('/api/discipline', [
        'eleve_id' => $eleve->id, 'type' => 'incident', 'titre' => 'Bavardage', 'date_evenement' => now()->toDateString(),
    ])->assertCreated();
    $this->actingAs($teacher)->postJson('/api/discipline', [
        'eleve_id' => $eleve->id, 'type' => 'sanction', 'sanction' => 'exclu', 'titre' => 'X', 'date_evenement' => now()->toDateString(),
    ])->assertForbidden();

    $direction = eschoolUser(['discipline.management'], 'direction');
    $this->actingAs($direction)->postJson('/api/discipline', [
        'eleve_id' => $eleve->id, 'type' => 'convocation', 'titre' => 'Entretien', 'date_evenement' => now()->toDateString(),
    ])->assertStatus(422);
});
