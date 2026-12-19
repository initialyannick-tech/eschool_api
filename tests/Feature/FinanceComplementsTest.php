<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Admin\Models\Personnel;
use Modules\Admin\Models\User;
use Modules\Communication\Notifications\EvenementScolaireNotification;
use Modules\Finance\Models\Depense;
use Modules\Finance\Models\Facture;
use Modules\Finance\Models\FactureLigne;
use Modules\Finance\Models\Paiement;
use Modules\Pedagogie\Models\Bulletin;
use Modules\Pedagogie\Models\Eleve;

uses(RefreshDatabase::class);

function complementInvoice(Eleve $eleve, $year, User $user, int $total = 600000, int $paid = 0): Facture
{
    $facture = Facture::create([
        'numero' => 'FAC-T-'.uniqid(), 'eleve_id' => $eleve->id, 'annee_scolaire_id' => $year->id, 'date_facture' => now()->toDateString(),
        'montant_total' => $total, 'montant_paye' => $paid, 'statut' => $paid ? 'partiellement_payee' : 'impayee', 'cree_par_id' => $user->id,
    ]);
    FactureLigne::create(['facture_id' => $facture->id, 'libelle' => 'Frais de scolarité', 'quantite' => 1, 'prix_unitaire' => $total, 'montant' => $total]);

    return $facture;
}

it('defines an instalment plan, tracks each instalment and reminds the family', function () {
    Notification::fake();
    $comptable = eschoolUser(['echeancier.management', 'facture.management'], 'comptable');
    $parentUser = eschoolUser([], 'parent');
    $year = eschoolYear();
    $eleve = eschoolStudent();
    eschoolParentOf($eleve, $parentUser);
    $facture = complementInvoice($eleve, $year, $comptable, 600000, 250000);

    $proposition = $this->actingAs($comptable)->postJson("/api/finance/factures/{$facture->id}/echeancier/proposer", [
        'nombre' => 3, 'premiere_date' => now()->subMonth()->toDateString(), 'intervalle_mois' => 1,
    ])->assertOk()->json('data');
    expect(collect($proposition)->sum('montant'))->toBe(600000);

    $this->actingAs($comptable)->putJson("/api/finance/factures/{$facture->id}/echeancier", ['echeances' => [
        ['libelle' => 'E1', 'date_echeance' => now()->subMonth()->toDateString(), 'montant' => 200000],
        ['libelle' => 'E2', 'date_echeance' => now()->subDay()->toDateString(), 'montant' => 200000],
        ['libelle' => 'E3', 'date_echeance' => now()->addMonth()->toDateString(), 'montant' => 100000],
    ]])->assertStatus(422);

    $echeances = $this->actingAs($comptable)->putJson("/api/finance/factures/{$facture->id}/echeancier", ['echeances' => [
        ['libelle' => 'E1', 'date_echeance' => now()->subMonth()->toDateString(), 'montant' => 200000],
        ['libelle' => 'E2', 'date_echeance' => now()->subDay()->toDateString(), 'montant' => 200000],
        ['libelle' => 'E3', 'date_echeance' => now()->addMonth()->toDateString(), 'montant' => 200000],
    ]])->assertOk()->json('data.echeances');
    expect(collect($echeances)->pluck('statut')->all())->toBe(['payee', 'en_retard', 'a_venir']);
    expect($echeances[1]['reste'])->toBe(150000);

    $this->actingAs($comptable)->getJson('/api/finance/echeances?statut=en_retard')->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($comptable)->postJson("/api/finance/echeances/{$echeances[1]['id']}/relancer")->assertOk();
    Notification::assertSentTo($parentUser, EvenementScolaireNotification::class);
});

it('identifies eligible students, validates scholarships and exports the list', function () {
    $comptable = eschoolUser(['bourse.management'], 'comptable');
    $year = eschoolYear();
    $classe = eschoolClass($year, '4e A');
    $top = eschoolStudent('Ella', 'Grace');
    $low = eschoolStudent('Mbou', 'Paul', 'masculin');
    foreach ([[$top, 15.5], [$low, 9]] as [$eleve, $moyenne]) {
        eschoolEnroll($eleve, $classe);
        Bulletin::create(['annee_scolaire_id' => $year->id, 'classe_id' => $classe->id, 'eleve_id' => $eleve->id, 'periode' => 'T1',
            'date_debut' => '2026-10-01', 'date_fin' => '2026-12-15', 'moyenne_generale' => $moyenne, 'donnees' => [], 'statut' => 'valide', 'cree_par_id' => $comptable->id]);
    }

    $id = $this->actingAs($comptable)->postJson('/api/finance/bourses', [
        'annee_scolaire_id' => $year->id, 'libelle' => 'Bourse d’excellence', 'type_avantage' => 'montant', 'valeur' => 150000,
        'nombre_places' => 1, 'criteres' => ['moyenne_min' => 14],
    ])->assertCreated()->json('data.id');

    $eligibles = $this->actingAs($comptable)->getJson("/api/finance/bourses/{$id}/eligibles")->assertOk()->json('data');
    expect($eligibles)->toHaveCount(1)->and($eligibles[0]['eleve_id'])->toBe($top->id);

    $beneficiaires = $this->actingAs($comptable)->postJson("/api/finance/bourses/{$id}/beneficiaires", ['eleves' => [['eleve_id' => $top->id], ['eleve_id' => $low->id]]])->json('data');
    $topBen = collect($beneficiaires)->firstWhere('eleve_id', $top->id);
    $lowBen = collect($beneficiaires)->firstWhere('eleve_id', $low->id);
    $this->actingAs($comptable)->postJson("/api/finance/bourses/beneficiaires/{$topBen['id']}/decision", ['decision' => 'valide'])->assertOk();
    $this->actingAs($comptable)->postJson("/api/finance/bourses/beneficiaires/{$lowBen['id']}/decision", ['decision' => 'valide'])->assertStatus(422);

    $csv = $this->actingAs($comptable)->get("/api/finance/bourses/{$id}/export?format=csv")->assertOk()->streamedContent();
    expect($csv)->toContain('Ella Grace')->toContain('150000')->not->toContain('Mbou');
    $xls = $this->actingAs($comptable)->get("/api/finance/bourses/{$id}/export?format=excel")->assertOk()->streamedContent();
    expect($xls)->toContain('<Workbook');
});

it('pays vacations and salaries as expenses and reports them in the financial situation', function () {
    $comptable = eschoolUser(['vacation.management', 'salaire.management', 'depense.management', 'paiement.management'], 'comptable');
    $year = eschoolYear();
    $eleve = eschoolStudent();
    $facture = complementInvoice($eleve, $year, $comptable, 300000, 0);
    Paiement::create(['numero' => 'REC-1', 'facture_id' => $facture->id, 'montant' => 300000, 'date_paiement' => now()->toDateString(),
        'mode_paiement' => 'especes', 'payeur' => 'Parent', 'solde_apres' => 0, 'utilisateur_id' => $comptable->id, 'statut' => 'valide']);
    $vacataire = Personnel::create(['type' => 'enseignant', 'nom' => 'Ndong', 'prenom' => 'Eric', 'fonction' => 'Enseignant', 'statut' => 'Contractuel']);
    $secretaire = Personnel::create(['type' => 'administratif', 'nom' => 'Moussavou', 'prenom' => 'Ada', 'fonction' => 'Secrétaire', 'statut' => 'Contractuel']);
    $periode = now()->format('Y-m');

    $vacation = $this->actingAs($comptable)->postJson('/api/finance/vacations', [
        'personnel_id' => $vacataire->id, 'annee_scolaire_id' => $year->id, 'periode' => $periode, 'nombre_heures' => 12.5, 'taux_horaire' => 4000,
    ])->assertCreated()->assertJsonPath('data.montant', 50000)->json('data');
    $this->actingAs($comptable)->postJson("/api/finance/vacations/{$vacation['id']}/payer", ['date_paiement' => now()->toDateString(), 'mode_paiement' => 'especes'])->assertStatus(409);
    $this->actingAs($comptable)->postJson("/api/finance/vacations/{$vacation['id']}/valider")->assertOk();
    $this->actingAs($comptable)->postJson("/api/finance/vacations/{$vacation['id']}/payer", ['date_paiement' => now()->toDateString(), 'mode_paiement' => 'especes'])->assertOk();

    $fiche = $this->actingAs($comptable)->postJson('/api/finance/salaires', [
        'personnel_id' => $secretaire->id, 'periode' => $periode, 'salaire_base' => 200000,
        'primes' => [['libelle' => 'Transport', 'montant' => 20000]], 'retenues' => [['libelle' => 'CNSS', 'montant' => 5000]],
    ])->assertCreated()->assertJsonPath('data.salaire_net', 215000)->json('data');
    $this->actingAs($comptable)->postJson("/api/finance/salaires/{$fiche['id']}/valider")->assertOk();
    $this->actingAs($comptable)->postJson("/api/finance/salaires/{$fiche['id']}/payer", ['date_paiement' => now()->toDateString(), 'mode_paiement' => 'virement'])->assertOk();
    expect(Depense::count())->toBe(2);

    $next = now()->addMonth()->format('Y-m');
    $this->actingAs($comptable)->postJson('/api/finance/salaires/generer', ['periode' => $next])->assertOk()->assertJsonPath('message', '1 fiche(s) préparée(s) à partir du mois précédent.');

    $situation = $this->actingAs($comptable)->getJson('/api/finance/situation?periode=mois')->assertOk()->json('data');
    expect($situation['recettes']['scolarite'])->toBe(300000)
        ->and($situation['depenses']['salaires'])->toBe(215000)
        ->and($situation['depenses']['vacations'])->toBe(50000)
        ->and($situation['solde'])->toBe(35000);
});
