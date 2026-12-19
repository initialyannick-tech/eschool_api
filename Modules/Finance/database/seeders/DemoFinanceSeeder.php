<?php

namespace Modules\Finance\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoFinanceSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $anneeId = $this->requireValue('annees_scolaires', ['active' => true], 'id');
            $directionId = $this->requireUserId('direction@eschool.ga');
            $comptableId = $this->requireUserId('comptable@eschool.ga');
            $this->seedFeeReferences($anneeId);
            $this->seedInvoices($anneeId, $comptableId);
            $this->seedExpenses($comptableId);
            $this->seedScholarships($anneeId, $directionId);
            $this->seedPayroll($anneeId, $directionId, $comptableId);
        });

        $this->command?->info('Données financières de démonstration créées.');
    }

    private function seedFeeReferences(int $anneeId): void
    {
        $feeTypes = [
            'Inscription' => ['description' => 'Frais d’inscription annuelle', 'montant' => 50000],
            'Scolarité' => ['description' => 'Frais de scolarité annuelle', 'montant' => 300000],
            'Cantine' => ['description' => 'Restauration scolaire', 'montant' => 75000],
            'Transport' => ['description' => 'Transport scolaire', 'montant' => 60000],
            'Uniforme' => ['description' => 'Tenue scolaire', 'montant' => 45000],
        ];

        foreach ($feeTypes as $libelle => $data) {
            DB::table('types_frais')->updateOrInsert(
                ['libelle' => $libelle],
                [
                    'libelle' => $libelle,
                    'description' => $data['description'],
                    'actif' => true,
                    'updated_at' => now(),
                ]
            );

            $typeId = (int) DB::table('types_frais')->where('libelle', $libelle)->value('id');
            $classes = DB::table('classes')->where('annee_scolaire_id', $anneeId)->orderBy('id')->get();

            foreach ($classes as $classe) {
                DB::table('tarifs')->updateOrInsert(
                    [
                        'type_frais_id' => $typeId,
                        'annee_scolaire_id' => $anneeId,
                        'classe_id' => $classe->id,
                    ],
                    [
                        'type_frais_id' => $typeId,
                        'annee_scolaire_id' => $anneeId,
                        'classe_id' => $classe->id,
                        'cycle_id' => $classe->cycle_id,
                        'serie_id' => $classe->serie_id,
                        'montant' => $data['montant'],
                        'actif' => true,
                        'date_debut' => '2026-09-01',
                        'date_fin' => '2027-07-31',
                        'updated_at' => now(),
                    ]
                );
            }
        }
    }

    private function seedInvoices(int $anneeId, int $comptableId): void
    {
        $inscriptions = DB::table('inscriptions')
            ->where('annee_scolaire_id', $anneeId)
            ->orderBy('id')
            ->get();

        if ($inscriptions->isEmpty()) {
            throw new RuntimeException('Aucune inscription disponible pour créer les factures de démonstration.');
        }

        foreach ($inscriptions as $index => $inscription) {
            $parentId = DB::table('eleve_parent')
                ->where('eleve_id', $inscription->eleve_id)
                ->where('responsable_financier', true)
                ->value('parent_id');
            $invoiceNumber = sprintf('FAC-2026-%04d', $index + 1);
            $paidPattern = [0, 175000, 350000];
            $paid = $paidPattern[$index % count($paidPattern)];
            $status = $paid === 0 ? 'impayee' : ($paid === 350000 ? 'reglee' : 'partiellement_payee');

            DB::table('factures')->updateOrInsert(
                ['numero' => $invoiceNumber],
                [
                    'numero' => $invoiceNumber,
                    'eleve_id' => $inscription->eleve_id,
                    'parent_id' => $parentId,
                    'annee_scolaire_id' => $anneeId,
                    'date_facture' => '2026-09-01',
                    'date_echeance' => '2026-10-31',
                    'montant_total' => 350000,
                    'montant_paye' => $paid,
                    'statut' => $status,
                    'cree_par_id' => $comptableId,
                    'observation' => 'Facture de démonstration.',
                    'updated_at' => now(),
                ]
            );

            $invoiceId = (int) DB::table('factures')->where('numero', $invoiceNumber)->value('id');
            $feeTypes = DB::table('types_frais')
                ->whereIn('libelle', ['Inscription', 'Scolarité'])
                ->get();

            foreach ($feeTypes as $feeType) {
                $tarif = DB::table('tarifs')
                    ->where('type_frais_id', $feeType->id)
                    ->where('annee_scolaire_id', $anneeId)
                    ->where('classe_id', $inscription->classe_id)
                    ->first();

                if (! $tarif) {
                    throw new RuntimeException("Tarif absent pour {$feeType->libelle}");
                }

                DB::table('facture_lignes')->updateOrInsert(
                    ['facture_id' => $invoiceId, 'tarif_id' => $tarif->id],
                    [
                        'facture_id' => $invoiceId,
                        'tarif_id' => $tarif->id,
                        'libelle' => $feeType->libelle,
                        'quantite' => 1,
                        'prix_unitaire' => $tarif->montant,
                        'montant' => $tarif->montant,
                        'updated_at' => now(),
                    ]
                );
            }

            foreach ([1, 2] as $echeanceIndex) {
                DB::table('echeances')->updateOrInsert(
                    ['facture_id' => $invoiceId, 'ordre' => $echeanceIndex],
                    [
                        'facture_id' => $invoiceId,
                        'ordre' => $echeanceIndex,
                        'libelle' => $echeanceIndex === 1 ? 'Premier versement' : 'Deuxième versement',
                        'date_echeance' => $echeanceIndex === 1 ? '2026-10-31' : '2026-12-31',
                        'montant' => 175000,
                        'derniere_relance_le' => $paid === 0 ? '2026-12-15 10:00:00' : null,
                        'updated_at' => now(),
                    ]
                );
            }

            if ($paid > 0) {
                DB::table('paiements')->updateOrInsert(
                    ['numero' => sprintf('PAY-2026-%04d', $index + 1)],
                    [
                        'numero' => sprintf('PAY-2026-%04d', $index + 1),
                        'facture_id' => $invoiceId,
                        'montant' => $paid,
                        'date_paiement' => '2026-10-15',
                        'mode_paiement' => 'virement',
                        'reference' => sprintf('VIR-2026-%04d', $index + 1),
                        'payeur' => 'Responsable financier',
                        'solde_apres' => 350000 - $paid,
                        'utilisateur_id' => $comptableId,
                        'observation' => 'Paiement de démonstration.',
                        'statut' => 'valide',
                        'updated_at' => now(),
                    ]
                );
            }
        }
    }

    private function seedExpenses(int $comptableId): void
    {
        $categories = [
            'Fournitures' => 'Fournitures administratives et pédagogiques',
            'Entretien' => 'Entretien des locaux et équipements',
            'Utilitaires' => 'Électricité, eau et télécommunications',
            'Transport' => 'Transport du personnel et des élèves',
        ];

        foreach ($categories as $libelle => $description) {
            DB::table('categories_depenses')->updateOrInsert(
                ['libelle' => $libelle],
                [
                    'libelle' => $libelle,
                    'description' => $description,
                    'actif' => true,
                    'updated_at' => now(),
                ]
            );
        }

        $expenses = [
            ['category' => 'Fournitures', 'beneficiary' => 'Papeterie Centrale', 'amount' => 425000, 'date' => '2026-10-05', 'mode' => 'virement', 'motif' => 'Achat de cahiers et fournitures'],
            ['category' => 'Entretien', 'beneficiary' => 'Maintenance Plus', 'amount' => 180000, 'date' => '2026-11-10', 'mode' => 'cheque', 'motif' => 'Entretien des salles'],
            ['category' => 'Utilitaires', 'beneficiary' => 'SEEG', 'amount' => 325000, 'date' => '2026-12-01', 'mode' => 'virement', 'motif' => 'Facture d’électricité'],
            ['category' => 'Transport', 'beneficiary' => 'TransGabon', 'amount' => 150000, 'date' => '2026-12-12', 'mode' => 'especes', 'motif' => 'Sortie pédagogique'],
        ];

        foreach ($expenses as $index => $expense) {
            $categoryId = (int) DB::table('categories_depenses')
                ->where('libelle', $expense['category'])
                ->value('id');

            DB::table('depenses')->updateOrInsert(
                ['numero' => sprintf('DEP-2026-%04d', $index + 1)],
                [
                    'numero' => sprintf('DEP-2026-%04d', $index + 1),
                    'categorie_depense_id' => $categoryId,
                    'beneficiaire' => $expense['beneficiary'],
                    'montant' => $expense['amount'],
                    'date_depense' => $expense['date'],
                    'mode_paiement' => $expense['mode'],
                    'motif' => $expense['motif'],
                    'justificatif_chemin' => null,
                    'justificatif_nom' => null,
                    'utilisateur_id' => $comptableId,
                    'statut' => 'valide',
                    'updated_at' => now(),
                ]
            );
        }
    }

    private function seedScholarships(int $anneeId, int $directionId): void
    {
        DB::table('bourses')->updateOrInsert(
            ['annee_scolaire_id' => $anneeId, 'libelle' => 'Bourse d’excellence'],
            [
                'annee_scolaire_id' => $anneeId,
                'libelle' => 'Bourse d’excellence',
                'description' => 'Aide aux élèves ayant un excellent parcours scolaire.',
                'type_avantage' => 'montant',
                'valeur' => 150000,
                'criteres' => json_encode(['moyenne_minimum' => 15, 'assiduite' => true], JSON_THROW_ON_ERROR),
                'nombre_places' => 10,
                'statut' => 'ouverte',
                'cree_par_id' => $directionId,
                'updated_at' => now(),
            ]
        );

        $bourseId = (int) DB::table('bourses')
            ->where('annee_scolaire_id', $anneeId)
            ->where('libelle', 'Bourse d’excellence')
            ->value('id');
        $studentIds = DB::table('eleves')->where('matricule', 'like', 'DEMO-2026-%')->orderBy('id')->limit(3)->pluck('id');

        foreach ($studentIds as $index => $studentId) {
            DB::table('bourse_beneficiaires')->updateOrInsert(
                ['bourse_id' => $bourseId, 'eleve_id' => $studentId],
                [
                    'bourse_id' => $bourseId,
                    'eleve_id' => $studentId,
                    'moyenne_reference' => 15.5 + $index,
                    'critere_social' => 'Situation sociale étudiée.',
                    'statut' => 'accorde',
                    'montant_accorde' => 150000,
                    'motif' => 'Excellent parcours scolaire.',
                    'valide_par_id' => $directionId,
                    'valide_le' => '2026-12-15 11:00:00',
                    'updated_at' => now(),
                ]
            );
        }
    }

    private function seedPayroll(int $anneeId, int $directionId, int $comptableId): void
    {
        $personnels = DB::table('personnels')
            ->where('type', 'enseignant')
            ->orderBy('id')
            ->limit(2)
            ->get();

        if ($personnels->isEmpty()) {
            throw new RuntimeException('Aucun personnel enseignant disponible pour les données de paie.');
        }

        $firstPersonnel = $personnels->first();
        $matiereId = (int) DB::table('matieres')->where('code', 'MATH')->value('id');
        $classeId = (int) DB::table('classes')->where('nom', '6e A')->value('id');

        DB::table('vacations')->updateOrInsert(
            ['personnel_id' => $firstPersonnel->id, 'annee_scolaire_id' => $anneeId, 'periode' => '2026-12'],
            [
                'personnel_id' => $firstPersonnel->id,
                'annee_scolaire_id' => $anneeId,
                'matiere_id' => $matiereId,
                'classe_id' => $classeId,
                'periode' => '2026-12',
                'nombre_heures' => 18,
                'taux_horaire' => 5000,
                'montant' => 90000,
                'statut' => 'validee',
                'date_paiement' => null,
                'mode_paiement' => null,
                'reference' => null,
                'observation' => 'Vacation de démonstration.',
                'depense_id' => null,
                'saisi_par_id' => $comptableId,
                'valide_par_id' => $directionId,
                'updated_at' => now(),
            ]
        );

        foreach ($personnels as $index => $personnel) {
            $base = 450000 + ($index * 50000);
            $primes = 75000 + ($index * 15000);
            $retenues = 30000;

            DB::table('fiches_salaire')->updateOrInsert(
                ['personnel_id' => $personnel->id, 'periode' => '2026-12'],
                [
                    'personnel_id' => $personnel->id,
                    'periode' => '2026-12',
                    'salaire_base' => $base,
                    'primes' => json_encode(['rendement' => $primes], JSON_THROW_ON_ERROR),
                    'retenues' => json_encode(['cotisations' => $retenues], JSON_THROW_ON_ERROR),
                    'total_primes' => $primes,
                    'total_retenues' => $retenues,
                    'salaire_net' => $base + $primes - $retenues,
                    'statut' => 'validee',
                    'date_paiement' => null,
                    'mode_paiement' => null,
                    'reference' => null,
                    'depense_id' => null,
                    'cree_par_id' => $comptableId,
                    'valide_par_id' => $directionId,
                    'updated_at' => now(),
                ]
            );
        }
    }

    private function requireUserId(string $email): int
    {
        $id = DB::table('users')->where('email', $email)->value('id');

        if (! $id) {
            throw new RuntimeException("Utilisateur de démonstration absent : {$email}");
        }

        return (int) $id;
    }

    /**
     * @param  array<string, mixed>  $where
     */
    private function requireValue(string $table, array $where, string $column): int
    {
        $query = DB::table($table);

        foreach ($where as $key => $value) {
            $query->where($key, $value);
        }

        $value = $query->value($column);

        if (! $value) {
            throw new RuntimeException("Référence absente dans {$table}");
        }

        return (int) $value;
    }
}
