<?php

namespace Modules\Finance\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\User;
use Modules\Finance\Models\Facture;
use Modules\Finance\Models\Tarif;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\ParentModel;

/**
 * Facturation automatique d'une inscription ou réinscription (§6.3 / §6.4).
 * Applique les mêmes règles de tarification que la création manuelle de facture :
 * pour chaque type de frais, le tarif le plus spécifique (classe > cycle > série).
 */
class FacturationScolariteService
{
    /**
     * @return Collection<int, Tarif>
     */
    public function applicableTariffs(Classe $classe, int $anneeScolaireId): Collection
    {
        return Tarif::query()
            ->with('typeFrais:id,libelle')
            ->where('annee_scolaire_id', $anneeScolaireId)
            ->where('actif', true)
            ->where(fn (Builder $query) => $query->whereNull('classe_id')->orWhere('classe_id', $classe->id))
            ->where(fn (Builder $query) => $query->whereNull('cycle_id')->orWhere('cycle_id', $classe->cycle_id))
            ->where(fn (Builder $query) => $query->whereNull('serie_id')->orWhere('serie_id', $classe->serie_id))
            ->orderBy('id')
            ->get()
            ->groupBy('type_frais_id')
            ->map(fn (Collection $groupe) => $groupe
                ->sortByDesc(fn (Tarif $tarif): int => ($tarif->classe_id ? 4 : 0) + ($tarif->cycle_id ? 2 : 0) + ($tarif->serie_id ? 1 : 0))
                ->first())
            ->values();
    }

    /**
     * Crée la facture d'une inscription avec les frais applicables.
     * Retourne null si aucun tarif ne s'applique ou si une facture existe déjà pour l'année.
     *
     * @param  array<int, int>|null  $typeFraisIds  Limite la facture à certains types de frais.
     */
    public function invoiceEnrollment(Inscription $inscription, User $user, ?array $typeFraisIds = null): ?Facture
    {
        $inscription->loadMissing(['classe', 'eleve.parents']);
        $dejaFacture = Facture::query()
            ->where('eleve_id', $inscription->eleve_id)
            ->where('annee_scolaire_id', $inscription->annee_scolaire_id)
            ->where('statut', '!=', 'annulee')
            ->exists();
        if ($dejaFacture) {
            return null;
        }

        $tarifs = $this->applicableTariffs($inscription->classe, (int) $inscription->annee_scolaire_id)
            ->when($typeFraisIds, fn (Collection $items) => $items->whereIn('type_frais_id', $typeFraisIds));
        if ($tarifs->isEmpty()) {
            return null;
        }

        $parentId = $inscription->eleve->parents
            ->sortBy(fn (ParentModel $parent): int => $parent->pivot->responsable_financier ? 0 : ($parent->pivot->responsable_principal ? 1 : 2))
            ->first()?->id;

        return DB::transaction(function () use ($inscription, $user, $tarifs, $parentId): Facture {
            $facture = Facture::query()->create([
                'eleve_id' => $inscription->eleve_id,
                'parent_id' => $parentId,
                'annee_scolaire_id' => $inscription->annee_scolaire_id,
                'date_facture' => now()->toDateString(),
                'montant_total' => 0,
                'montant_paye' => 0,
                'statut' => 'impayee',
                'cree_par_id' => $user->id,
                'observation' => 'Facture générée lors de l’'.($inscription->type === 'reinscription' ? 'réinscription' : 'inscription').' '.$inscription->numero,
            ]);
            $total = 0;
            foreach ($tarifs as $tarif) {
                $total += $tarif->montant;
                $facture->lignes()->create([
                    'tarif_id' => $tarif->id,
                    'libelle' => $tarif->typeFrais->libelle,
                    'quantite' => 1,
                    'prix_unitaire' => $tarif->montant,
                    'montant' => $tarif->montant,
                ]);
            }
            $facture->update([
                'numero' => sprintf('FAC-%s-%06d', now()->format('Y'), $facture->id),
                'montant_total' => $total,
            ]);

            return $facture;
        });
    }
}
