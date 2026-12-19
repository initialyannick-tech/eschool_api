<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Admin\Models\Permission;
use Modules\Admin\Models\Role;
use Modules\Admin\Models\User;
use Modules\Communication\Notifications\EvenementScolaireNotification;
use Modules\Finance\Models\CategorieDepense;
use Modules\Finance\Models\Echeance;
use Modules\Finance\Models\Facture;
use Modules\Finance\Models\Tarif;
use Modules\Finance\Models\TypeFrais;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Parametre\Models\Etablissement;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Cycle;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\ParentModel;

uses(RefreshDatabase::class);

function financeUserWithPermissions(array $codes, string $roleName = 'Comptable'): User
{
    $role = Role::firstOrCreate(['code' => Str::slug($roleName)], ['libelle' => $roleName]);
    $permissions = collect($codes)->map(fn (string $code) => Permission::firstOrCreate(
        ['code' => $code],
        ['libelle' => $code],
    ));
    $role->permissions()->attach($permissions->pluck('id'));

    return User::create([
        'nom' => 'Nziengui',
        'prenom' => 'Paul',
        'email' => uniqid('finance-').'@example.com',
        'password' => 'secret',
        'role_id' => $role->id,
    ]);
}

function financeStudent(string $name = 'Mabika'): Eleve
{
    return Eleve::create([
        'nom' => $name,
        'prenom' => 'Aline',
        'sexe' => 'feminin',
        'date_naissance' => '2012-04-15',
        'lieu_naissance' => 'Libreville',
    ]);
}

function financeYear(): AnneeScolaire
{
    return AnneeScolaire::create([
        'libelle' => '2026-2027',
        'annee_debut' => 2026,
        'annee_fin' => 2027,
        'statut' => 'ouverte',
        'active' => true,
    ]);
}

function financeClass(AnneeScolaire $year, string $name = '6e A'): Classe
{
    $cycle = Cycle::create([
        'code' => uniqid('cycle-'),
        'libelle' => 'Collège',
        'actif' => true,
    ]);

    return Classe::create([
        'annee_scolaire_id' => $year->id,
        'cycle_id' => $cycle->id,
        'nom' => $name,
        'capacite' => 30,
        'actif' => true,
    ]);
}

it('creates an invoice, records partial payments and exposes a printable receipt', function () {
    Notification::fake();
    $user = financeUserWithPermissions([
        'facture.management',
        'tarif.management',
        'paiement.management',
        'recu.generer',
        'inscription.management',
    ]);
    $student = financeStudent();
    $parentUser = financeUserWithPermissions([], 'Parent');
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
    $year = financeYear();
    $class = financeClass($year);
    $this->actingAs($user, 'sanctum')
        ->postJson('/api/inscriptions', [
            'eleve_id' => $student->id,
            'classe_id' => $class->id,
        ])
        ->assertCreated()
        ->assertJsonPath('data.annee_scolaire_id', $year->id);

    $feeType = TypeFrais::create(['libelle' => 'Frais de scolarité']);
    Tarif::create([
        'type_frais_id' => $feeType->id,
        'annee_scolaire_id' => $year->id,
        'montant' => 160000,
        'actif' => true,
    ]);
    $tariff = Tarif::create([
        'type_frais_id' => $feeType->id,
        'annee_scolaire_id' => $year->id,
        'classe_id' => $class->id,
        'montant' => 150000,
        'actif' => true,
    ]);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/finance/eleves/'.$student->id.'/inscription?annee_scolaire_id='.$year->id)
        ->assertOk()
        ->assertJsonPath('data.inscription.classe.nom', '6e A')
        ->assertJsonCount(1, 'data.tarifs')
        ->assertJsonPath('data.tarifs.0.id', $tariff->id);

    $invoiceResponse = $this->actingAs($user, 'sanctum')
        ->postJson('/api/finance/factures', [
            'eleve_id' => $student->id,
            'annee_scolaire_id' => $year->id,
            'date_facture' => '2026-12-12',
            'lignes' => [
                ['tarif_id' => $tariff->id, 'quantite' => 2],
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('data.montant_total', 300000)
        ->assertJsonPath('data.montant_restant', 300000);

    $invoiceId = $invoiceResponse->json('data.id');
    expect($invoiceResponse->json('data.numero'))->toStartWith('FAC-');
    Notification::assertSentTo($parentUser, EvenementScolaireNotification::class, fn (EvenementScolaireNotification $notification): bool => $notification->toArray($parentUser)['type'] === 'facture');

    $paymentResponse = $this->actingAs($user, 'sanctum')
        ->postJson('/api/finance/paiements', [
            'facture_id' => $invoiceId,
            'montant' => 100000,
            'date_paiement' => '2026-12-12',
            'mode_paiement' => 'mobile_money',
        ])
        ->assertCreated()
        ->assertJsonPath('data.montant', 100000);
    Notification::assertSentTo($parentUser, EvenementScolaireNotification::class, fn (EvenementScolaireNotification $notification): bool => $notification->toArray($parentUser)['type'] === 'paiement');

    $paymentId = $paymentResponse->json('data.id');
    Etablissement::query()->create(['nom' => 'École de démonstration', 'monnaie' => 'FCFA']);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/finance/paiements/'.$paymentId.'/recu')
        ->assertOk()
        ->assertJsonPath('data.montant_restant', 200000)
        ->assertJsonPath('data.etablissement', 'École de démonstration')
        ->assertJsonPath('data.payeur', 'Marie Mabika');

    $this->assertDatabaseHas('factures', [
        'id' => $invoiceId,
        'montant_paye' => 100000,
        'statut' => 'partiellement_payee',
    ]);
});

it('blocks enrollment confirmation until the configured payment threshold is reached', function () {
    $user = financeUserWithPermissions(['inscription.management']);
    $year = financeYear();
    $class = financeClass($year);
    $student = financeStudent();
    Etablissement::create([
        'nom' => 'École Test',
        'statut' => 'prive_reconnu',
        'mode_seuil_paiement' => 'montant',
        'valeur_seuil_paiement' => 5000,
        'expiration_session_minutes' => 120,
    ]);
    $invoice = Facture::create([
        'eleve_id' => $student->id,
        'annee_scolaire_id' => $year->id,
        'date_facture' => '2026-09-01',
        'montant_total' => 10000,
        'montant_paye' => 4999,
        'statut' => 'partiellement_payee',
        'cree_par_id' => $user->id,
    ]);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/inscriptions', ['eleve_id' => $student->id, 'classe_id' => $class->id])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Le seuil de paiement défini par l’établissement n’est pas encore atteint.');

    $invoice->update(['montant_paye' => 5000]);
    $this->actingAs($user, 'sanctum')
        ->postJson('/api/inscriptions', ['eleve_id' => $student->id, 'classe_id' => $class->id])
        ->assertCreated();
});

it('automatically reminds families of due installments without duplicating daily notices', function () {
    Notification::fake();
    $user = financeUserWithPermissions([], 'Comptable');
    $parentUser = financeUserWithPermissions([], 'Parent');
    $student = financeStudent();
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
    $year = financeYear();
    $invoice = Facture::create([
        'eleve_id' => $student->id,
        'parent_id' => $parent->id,
        'annee_scolaire_id' => $year->id,
        'date_facture' => now()->toDateString(),
        'montant_total' => 10000,
        'montant_paye' => 0,
        'statut' => 'impayee',
        'cree_par_id' => $user->id,
    ]);
    $installment = Echeance::create([
        'facture_id' => $invoice->id,
        'ordre' => 1,
        'libelle' => 'Première échéance',
        'date_echeance' => now()->addDays(2)->toDateString(),
        'montant' => 10000,
    ]);

    $this->artisan('finance:remind-echeances')->assertExitCode(0);
    Notification::assertSentTo($parentUser, EvenementScolaireNotification::class, fn (EvenementScolaireNotification $notification): bool => $notification->toArray($parentUser)['type'] === 'echeance');
    expect($installment->fresh()->derniere_relance_le)->not->toBeNull();

    $this->artisan('finance:remind-echeances')->assertExitCode(0);
    Notification::assertSentToTimes($parentUser, EvenementScolaireNotification::class, 1);
});

it('refuses payments exceeding the outstanding invoice balance', function () {
    $user = financeUserWithPermissions(['paiement.management']);
    $student = financeStudent();
    $year = financeYear();
    $invoice = Facture::create([
        'eleve_id' => $student->id,
        'annee_scolaire_id' => $year->id,
        'date_facture' => '2026-12-12',
        'montant_total' => 50000,
        'montant_paye' => 0,
        'statut' => 'impayee',
        'cree_par_id' => $user->id,
    ]);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/finance/paiements', [
            'facture_id' => $invoice->id,
            'montant' => 50001,
            'date_paiement' => '2026-12-12',
            'mode_paiement' => 'especes',
        ])
        ->assertUnprocessable();

    $this->assertDatabaseCount('paiements', 0);
    expect($invoice->fresh()->montant_paye)->toBe(0);
});

it('blocks invoices without an enrollment and rejects tariffs for another class', function () {
    $user = financeUserWithPermissions(['facture.management', 'tarif.management', 'inscription.management']);
    $student = financeStudent();
    $year = financeYear();
    $class = financeClass($year, '5e A');
    $otherClass = financeClass($year, '5e B');
    $feeType = TypeFrais::create(['libelle' => 'Frais de dossier']);
    $tariff = Tarif::create([
        'type_frais_id' => $feeType->id,
        'annee_scolaire_id' => $year->id,
        'classe_id' => $otherClass->id,
        'montant' => 10000,
        'actif' => true,
    ]);

    $invoice = [
        'eleve_id' => $student->id,
        'annee_scolaire_id' => $year->id,
        'lignes' => [['tarif_id' => $tariff->id, 'quantite' => 1]],
    ];

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/finance/factures', $invoice)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Cet élève doit être inscrit dans une classe pour l’année scolaire sélectionnée avant la facturation.');

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/inscriptions', [
            'eleve_id' => $student->id,
            'classe_id' => $class->id,
        ])
        ->assertCreated();

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/finance/factures', $invoice)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Un ou plusieurs tarifs ne correspondent pas aux frais applicables à la classe de cet élève.');
});

it('limits a parent invoice list to invoices for linked children', function () {
    $accountant = financeUserWithPermissions(['facture.management']);
    $parentUser = financeUserWithPermissions(['facture.consulter'], 'Parent');
    $parent = ParentModel::create([
        'nom' => 'Mabika',
        'prenom' => 'Aline',
        'telephone' => '06000000',
        'email' => $parentUser->email,
        'user_id' => $parentUser->id,
    ]);
    $ownStudent = financeStudent('Mabika');
    $otherStudent = financeStudent('Ondo');
    $ownStudent->parents()->attach($parent->id, [
        'relation' => 'Mère',
        'responsable_principal' => true,
        'responsable_financier' => true,
    ]);
    $year = financeYear();

    $ownInvoice = Facture::create([
        'eleve_id' => $ownStudent->id,
        'parent_id' => $parent->id,
        'annee_scolaire_id' => $year->id,
        'date_facture' => '2026-12-12',
        'montant_total' => 10000,
        'cree_par_id' => $accountant->id,
    ]);
    Facture::create([
        'eleve_id' => $otherStudent->id,
        'annee_scolaire_id' => $year->id,
        'date_facture' => '2026-12-12',
        'montant_total' => 20000,
        'cree_par_id' => $accountant->id,
    ]);

    $this->actingAs($parentUser, 'sanctum')
        ->getJson('/api/finance/factures')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ownInvoice->id);
});

it('stores expense justifications privately and protects expense routes with permissions', function () {
    $user = financeUserWithPermissions(['depense.management']);
    $category = CategorieDepense::create(['libelle' => 'Fournitures']);
    Storage::fake('local');

    $response = $this->actingAs($user, 'sanctum')
        ->post('/api/finance/depenses', [
            'categorie_depense_id' => $category->id,
            'beneficiaire' => 'Papeterie Centrale',
            'montant' => 25000,
            'date_depense' => '2026-12-12',
            'mode_paiement' => 'virement',
            'motif' => 'Achat de cahiers.',
            'justificatif' => UploadedFile::fake()->create('facture.pdf', 20, 'application/pdf'),
        ])
        ->assertCreated();

    $expenseId = $response->json('data.id');
    $path = DB::table('depenses')->where('id', $expenseId)->value('justificatif_chemin');
    Storage::disk('local')->assertExists($path);

    $unauthorized = financeUserWithPermissions([], 'Sans permission');
    $this->actingAs($unauthorized, 'sanctum')
        ->getJson('/api/finance/depenses')
        ->assertForbidden();
});
