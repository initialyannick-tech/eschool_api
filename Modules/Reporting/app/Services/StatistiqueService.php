<?php

namespace Modules\Reporting\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Finance\Models\Depense;
use Modules\Finance\Models\Facture;
use Modules\Finance\Models\Paiement;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\Bulletin;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\Presence;
use Modules\Pedagogie\Services\InscriptionService;

/**
 * Statistiques scolaires (§10.2) et financières (§10.3) d'une année scolaire.
 */
class StatistiqueService
{
    public function annee(?int $anneeId): ?AnneeScolaire
    {
        return $anneeId
            ? AnneeScolaire::query()->find($anneeId)
            : (AnneeScolaire::query()->where('active', true)->first() ?? AnneeScolaire::query()->orderByDesc('annee_debut')->first());
    }

    /**
     * Bornes de l'année scolaire (ouverture/clôture, sinon septembre → août).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function bornes(AnneeScolaire $annee): array
    {
        return [
            $annee->date_ouverture ? Carbon::parse($annee->date_ouverture)->startOfDay() : Carbon::create($annee->annee_debut, 9, 1)->startOfDay(),
            $annee->date_cloture ? Carbon::parse($annee->date_cloture)->endOfDay() : Carbon::create($annee->annee_fin, 8, 31)->endOfDay(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function effectifs(AnneeScolaire $annee): array
    {
        $inscriptions = Inscription::query()
            ->where('annee_scolaire_id', $annee->id)
            ->whereIn('statut', InscriptionService::STATUTS_ACTIFS)
            ->with(['eleve:id,sexe', 'classe:id,nom,capacite,niveau_id', 'classe.niveau:id,libelle,ordre'])
            ->get();
        $compte = fn (Collection $items): array => [
            'total' => $items->count(),
            'filles' => $items->filter(fn (Inscription $item) => $item->eleve?->sexe === 'feminin')->count(),
            'garcons' => $items->filter(fn (Inscription $item) => $item->eleve?->sexe === 'masculin')->count(),
        ];

        return [
            'global' => $compte($inscriptions),
            'inscriptions' => $inscriptions->where('type', '!=', 'reinscription')->count(),
            'reinscriptions' => $inscriptions->where('type', 'reinscription')->count(),
            'par_niveau' => $inscriptions->groupBy(fn (Inscription $item) => $item->classe?->niveau?->libelle ?? 'Sans niveau')
                ->map(fn (Collection $items, string $niveau): array => ['niveau' => $niveau, 'ordre' => $items->first()->classe?->niveau?->ordre ?? 99] + $compte($items))
                ->sortBy('ordre')->values(),
            'par_classe' => $inscriptions->groupBy('classe_id')
                ->map(fn (Collection $items): array => [
                    'classe' => $items->first()->classe?->nom,
                    'capacite' => $items->first()->classe?->capacite,
                ] + $compte($items))
                ->sortBy('classe')->values(),
        ];
    }

    /**
     * Résultats : moyenne générale, taux de réussite, d'échec, de passage et de redoublement,
     * calculés sur le dernier bulletin de chaque élève.
     *
     * @return array<string, mixed>
     */
    public function resultats(AnneeScolaire $annee, ?int $classeId = null): array
    {
        $derniers = Bulletin::query()
            ->where('annee_scolaire_id', $annee->id)
            ->where('statut', 'valide')
            ->when($classeId, fn ($query) => $query->where('classe_id', $classeId))
            ->orderBy('date_fin')
            ->get()
            ->groupBy('eleve_id')
            ->map(fn (Collection $items) => $items->last());
        $notes = $derniers->whereNotNull('moyenne_generale');
        $decisions = $derniers->whereNotNull('decision');
        $pourcentage = fn (int $part, int $total): ?float => $total > 0 ? round($part * 100 / $total, 1) : null;

        $matieres = $derniers->flatMap(fn (Bulletin $bulletin) => $bulletin->donnees['matieres'] ?? [])
            ->filter(fn (array $item): bool => isset($item['moyenne']))
            ->groupBy('matiere')
            ->map(fn (Collection $items, string $matiere): array => [
                'matiere' => $matiere,
                'moyenne' => round((float) $items->avg('moyenne'), 2),
                'taux_reussite' => $pourcentage($items->where('moyenne', '>=', 10)->count(), $items->count()),
            ])
            ->sortByDesc('taux_reussite')->values();

        return [
            'eleves_evalues' => $notes->count(),
            'moyenne_generale' => $notes->isNotEmpty() ? round((float) $notes->avg('moyenne_generale'), 2) : null,
            'taux_reussite' => $pourcentage($notes->where('moyenne_generale', '>=', 10)->count(), $notes->count()),
            'taux_echec' => $pourcentage($notes->where('moyenne_generale', '<', 10)->count(), $notes->count()),
            'taux_passage' => $pourcentage($decisions->whereIn('decision', ['admis', 'passage_conditionnel'])->count(), $decisions->count()),
            'taux_redoublement' => $pourcentage($decisions->where('decision', 'redouble')->count(), $decisions->count()),
            'par_matiere' => $matieres,
            'par_classe' => $derniers->groupBy('classe_id')->map(function (Collection $items) use ($pourcentage): array {
                $avecMoyenne = $items->whereNotNull('moyenne_generale');

                return [
                    'classe_id' => $items->first()->classe_id,
                    'moyenne' => $avecMoyenne->isNotEmpty() ? round((float) $avecMoyenne->avg('moyenne_generale'), 2) : null,
                    'taux_reussite' => $pourcentage($avecMoyenne->where('moyenne_generale', '>=', 10)->count(), $avecMoyenne->count()),
                ];
            })->values(),
        ];
    }

    /**
     * Assiduité : absences, retards, taux d'absentéisme et évolution mensuelle.
     *
     * @return array<string, mixed>
     */
    public function assiduite(AnneeScolaire $annee, ?int $classeId = null): array
    {
        $presences = Presence::query()
            ->where('annee_scolaire_id', $annee->id)
            ->when($classeId, fn ($query) => $query->where('classe_id', $classeId))
            ->get(['id', 'date', 'statut', 'minutes_retard']);
        $absences = $presences->whereIn('statut', ['absent_justifie', 'absent_non_justifie']);

        return [
            'appels' => $presences->count(),
            'absences' => $absences->count(),
            'absences_justifiees' => $presences->where('statut', 'absent_justifie')->count(),
            'absences_non_justifiees' => $presences->where('statut', 'absent_non_justifie')->count(),
            'retards' => $presences->where('statut', 'retard')->count(),
            'taux_absenteisme' => $presences->count() > 0 ? round($absences->count() * 100 / $presences->count(), 1) : null,
            'evolution' => $presences->groupBy(fn (Presence $presence) => $presence->date->format('Y-m'))
                ->map(fn (Collection $items, string $mois): array => [
                    'mois' => $mois,
                    'absences' => $items->whereIn('statut', ['absent_justifie', 'absent_non_justifie'])->count(),
                    'retards' => $items->where('statut', 'retard')->count(),
                ])->sortBy('mois')->values(),
        ];
    }

    /**
     * Statistiques financières de l'année (§10.3).
     *
     * @return array<string, mixed>
     */
    public function finances(AnneeScolaire $annee): array
    {
        [$debut, $fin] = $this->bornes($annee);
        $factures = Facture::query()->where('annee_scolaire_id', $annee->id)->where('statut', '!=', 'annulee')->get();
        $totalFacture = (int) $factures->sum('montant_total');
        $encaisse = (int) $factures->sum('montant_paye');
        $impayees = $factures->filter(fn (Facture $facture): bool => $facture->montantRestant() > 0);
        $depenses = (int) Depense::query()->where('statut', 'valide')
            ->whereBetween('date_depense', [$debut->toDateString(), $fin->toDateString()])->sum('montant');
        $paiements = Paiement::query()->where('statut', 'valide')
            ->whereHas('facture', fn ($query) => $query->where('annee_scolaire_id', $annee->id))
            ->get(['id', 'montant', 'date_paiement']);

        return [
            'total_facture' => $totalFacture,
            'total_encaisse' => $encaisse,
            'total_restant' => max(0, $totalFacture - $encaisse),
            'impayes' => $impayees->count(),
            'montant_impayes' => (int) $impayees->sum(fn (Facture $facture) => $facture->montantRestant()),
            'total_depenses' => $depenses,
            'solde' => $encaisse - $depenses,
            'taux_recouvrement' => $totalFacture > 0 ? round($encaisse * 100 / $totalFacture, 1) : null,
            'evolution_recettes' => $paiements->groupBy(fn (Paiement $paiement) => $paiement->date_paiement->format('Y-m'))
                ->map(fn (Collection $items, string $mois): array => ['mois' => $mois, 'montant' => (int) $items->sum('montant')])
                ->sortBy('mois')->values(),
        ];
    }
}
