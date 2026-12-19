<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Finance\Models\Facture;
use Modules\Finance\Models\Paiement;
use Modules\Pedagogie\Models\Bulletin;
use Modules\Pedagogie\Models\Presence;

uses(RefreshDatabase::class);

function reportingSchool(): array
{
    $year = eschoolYear();
    $classe = eschoolClass($year, '5e A');
    $girl = eschoolStudent('Ella', 'Grace');
    $boy = eschoolStudent('Mbou', 'Paul', 'masculin');
    eschoolEnroll($girl, $classe);
    eschoolEnroll($boy, $classe, 'affectee');
    $author = eschoolUser([], 'super_admin');
    foreach ([[$girl, 14, 'admis'], [$boy, 8, 'redouble']] as [$eleve, $moyenne, $decision]) {
        Bulletin::create(['annee_scolaire_id' => $year->id, 'classe_id' => $classe->id, 'eleve_id' => $eleve->id, 'periode' => 'T3',
            'date_debut' => '2027-04-01', 'date_fin' => '2027-06-30', 'moyenne_generale' => $moyenne, 'decision' => $decision, 'statut' => 'valide',
            'cree_par_id' => $author->id, 'donnees' => ['matieres' => [['matiere' => 'Maths', 'moyenne' => $moyenne]]]]);
    }

    return compact('year', 'classe', 'girl', 'boy', 'author');
}

it('computes school statistics: headcounts, results and attendance', function () {
    $school = reportingSchool();
    $director = eschoolUser(['statistique.consulter'], 'direction');
    $slot = eschoolSchedule($school['classe'], eschoolUser([], 'enseignant'));
    foreach (['present', 'absent_non_justifie', 'retard', 'present'] as $index => $statut) {
        Presence::create(['emploi_du_temps_id' => $slot->id, 'annee_scolaire_id' => $school['year']->id, 'classe_id' => $school['classe']->id,
            'matiere_id' => $slot->matiere_id, 'eleve_id' => $index % 2 ? $school['boy']->id : $school['girl']->id, 'date' => now()->subDays($index)->toDateString(),
            'statut' => $statut, 'minutes_retard' => $statut === 'retard' ? 10 : null, 'saisi_par_id' => $school['author']->id]);
    }

    $stats = $this->actingAs($director)->getJson('/api/reporting/statistiques/scolaires')->assertOk()->json('data');
    expect($stats['effectifs']['global'])->toBe(['total' => 2, 'filles' => 1, 'garcons' => 1])
        ->and($stats['resultats']['moyenne_generale'])->toEqual(11)
        ->and($stats['resultats']['taux_reussite'])->toEqual(50)
        ->and($stats['resultats']['taux_redoublement'])->toEqual(50)
        ->and($stats['assiduite']['taux_absenteisme'])->toEqual(25);

    $this->actingAs($director)->getJson('/api/reporting/statistiques/financieres')->assertForbidden();
});

it('builds a profile dashboard for the direction and the accountant', function () {
    $school = reportingSchool();
    $director = eschoolUser(['dashboard.consulter', 'statistique.financiere'], 'direction');
    $accountant = eschoolUser(['facture.management', 'paiement.management'], 'comptable');
    $facture = Facture::create(['numero' => 'F-1', 'eleve_id' => $school['girl']->id, 'annee_scolaire_id' => $school['year']->id,
        'date_facture' => now()->toDateString(), 'montant_total' => 100000, 'montant_paye' => 40000, 'statut' => 'partiellement_payee', 'cree_par_id' => $accountant->id]);
    Paiement::create(['numero' => 'R-1', 'facture_id' => $facture->id, 'montant' => 40000, 'date_paiement' => now()->toDateString(), 'mode_paiement' => 'especes',
        'payeur' => 'X', 'solde_apres' => 60000, 'utilisateur_id' => $accountant->id, 'statut' => 'valide']);

    $direction = $this->actingAs($director)->getJson('/api/reporting/tableau-de-bord')->assertOk()->json('data.sections');
    expect($direction)->toHaveKey('direction')->not->toHaveKey('comptable')
        ->and($direction['direction']['eleves'])->toBe(2)
        ->and($direction['direction']['finances']['recettes_mois'])->toBe(40000);

    $compta = $this->actingAs($accountant)->getJson('/api/reporting/tableau-de-bord')->assertOk()->json('data.sections');
    expect($compta)->toHaveKey('comptable')->not->toHaveKey('direction')
        ->and($compta['comptable']['paiements_du_jour'])->toBe(40000)
        ->and($compta['comptable']['montant_impayes'])->toBe(60000);
});

it('lists, previews and exports reports according to permissions', function () {
    $school = reportingSchool();
    $viewer = eschoolUser(['rapport.consulter'], 'direction');
    $exporter = eschoolUser(['rapport.consulter', 'export.excel'], 'administration');

    $catalogue = $this->actingAs($viewer)->getJson('/api/reporting/rapports')->assertOk()->json('data');
    expect(collect($catalogue['rapports'])->pluck('code'))->toContain('inscrits', 'impayes')->and($catalogue['formats'])->toBe([]);

    $this->actingAs($viewer)->getJson("/api/reporting/rapports/inscrits?annee_scolaire_id={$school['year']->id}")
        ->assertOk()->assertJsonPath('data.total', 2);
    $this->actingAs($viewer)->get('/api/reporting/rapports/inscrits?format=csv')->assertForbidden();
    $this->actingAs($exporter)->get('/api/reporting/rapports/inscrits?format=csv')->assertForbidden();
    $xls = $this->actingAs($exporter)->get('/api/reporting/rapports/resultats?format=excel')->assertOk()->streamedContent();
    expect($xls)->toContain('Ella Grace')->toContain('ss:Type="Number">14');

    $this->actingAs(eschoolUser([], 'enseignant'))->getJson('/api/reporting/rapports/impayes')->assertForbidden();
});
