<?php

namespace Modules\Pedagogie\Services;

use Modules\Finance\Models\Facture;
use Modules\Parametre\Models\Etablissement;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\Inscription;

/**
 * Création d'inscriptions avec les règles de gestion RG-02 et RG-03 :
 * une inscription par élève et par année, dans la limite de capacité de la classe.
 * À appeler dans une transaction.
 */
class InscriptionService
{
    public const STATUTS_ACTIFS = ['affectee', 'confirmee'];

    public function enroll(Eleve $eleve, int $classeId, ?string $date = null, string $statut = 'affectee', string $type = 'inscription'): Inscription
    {
        $classe = Classe::query()->lockForUpdate()->findOrFail($classeId);
        abort_unless($classe->actif, 422, "La classe {$classe->nom} est inactive.");
        if ($statut === 'confirmee') {
            $this->assertPaymentThreshold((int) $eleve->id, (int) $classe->annee_scolaire_id);
        }

        $effectif = $classe->inscriptions()->whereIn('statut', self::STATUTS_ACTIFS)->count();
        abort_if($effectif >= $classe->capacite, 422, "La classe {$classe->nom} a atteint sa capacité maximale.");

        abort_if(
            Inscription::query()->where('eleve_id', $eleve->id)->where('annee_scolaire_id', $classe->annee_scolaire_id)->exists(),
            409,
            "{$eleve->prenom} {$eleve->nom} possède déjà une inscription pour cette année scolaire.",
        );

        $inscription = Inscription::query()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $classe->id,
            'annee_scolaire_id' => $classe->annee_scolaire_id,
            'date_inscription' => $date ?? now()->toDateString(),
            'statut' => $statut,
            'type' => $type,
        ]);
        $eleve->update(['statut' => $type === 'reinscription' ? 'reinscrit' : 'inscrit']);

        return $inscription->fresh();
    }

    public function assertPaymentThreshold(int $eleveId, int $anneeScolaireId): void
    {
        $etablissement = Etablissement::courant();
        $mode = $etablissement->mode_seuil_paiement ?? 'aucun';
        if ($mode === 'aucun') {
            return;
        }

        $factures = Facture::query()
            ->where('eleve_id', $eleveId)
            ->where('annee_scolaire_id', $anneeScolaireId)
            ->where('statut', '!=', 'annulee');
        $montantTotal = (int) (clone $factures)->sum('montant_total');
        $montantPaye = (int) (clone $factures)->sum('montant_paye');
        $valeurSeuil = (int) ($etablissement->valeur_seuil_paiement ?? 0);

        $seuilAtteint = match ($mode) {
            'paiement_partiel' => $montantPaye > 0,
            'pourcentage' => $montantTotal > 0 && $montantPaye * 100 >= $montantTotal * $valeurSeuil,
            'montant' => $valeurSeuil > 0 && $montantPaye >= $valeurSeuil,
            'integralite' => $montantTotal > 0 && $montantPaye >= $montantTotal,
            default => false,
        };

        abort_unless($seuilAtteint, 422, 'Le seuil de paiement défini par l’établissement n’est pas encore atteint.');
    }

    /**
     * Places restantes dans une classe.
     */
    public function placesRestantes(Classe $classe): int
    {
        return max(0, $classe->capacite - $classe->inscriptions()->whereIn('statut', self::STATUTS_ACTIFS)->count());
    }
}
