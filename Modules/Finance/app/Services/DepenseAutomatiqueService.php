<?php

namespace Modules\Finance\Services;

use Modules\Admin\Models\User;
use Modules\Finance\Models\CategorieDepense;
use Modules\Finance\Models\Depense;

/**
 * Enregistre en dépense le paiement d'une vacation ou d'un salaire,
 * afin qu'il figure dans la situation financière (§8.11).
 */
class DepenseAutomatiqueService
{
    public function record(string $categorie, string $beneficiaire, int $montant, string $date, string $mode, string $motif, User $user): Depense
    {
        $categorieDepense = CategorieDepense::query()->firstOrCreate(['libelle' => $categorie], ['actif' => true]);
        $depense = Depense::query()->create([
            'categorie_depense_id' => $categorieDepense->id,
            'beneficiaire' => $beneficiaire,
            'montant' => $montant,
            'date_depense' => $date,
            'mode_paiement' => $mode,
            'motif' => $motif,
            'utilisateur_id' => $user->id,
            'statut' => 'valide',
        ]);
        $depense->update(['numero' => sprintf('DEP-%s-%06d', now()->format('Y'), $depense->id)]);

        return $depense;
    }
}
