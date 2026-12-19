<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Finance\Models\Depense;
use Modules\Finance\Models\Paiement;

/**
 * Situation financière (§8.11) : recettes par nature, dépenses par nature, solde,
 * filtrables par jour, semaine, mois, trimestre ou année budgétaire.
 * SOLDE = RECETTES − DÉPENSES.
 */
class SituationFinanciereService
{
    public const PERIODES = ['jour', 'semaine', 'mois', 'trimestre', 'annee', 'personnalisee'];

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function range(string $periode, ?string $date = null, ?string $debut = null, ?string $fin = null): array
    {
        $reference = $date ? Carbon::parse($date) : Carbon::today();

        return match ($periode) {
            'jour' => [$reference->copy()->startOfDay(), $reference->copy()->endOfDay()],
            'semaine' => [$reference->copy()->startOfWeek(), $reference->copy()->endOfWeek()],
            'trimestre' => [$reference->copy()->firstOfQuarter(), $reference->copy()->lastOfQuarter()->endOfDay()],
            'annee' => [$reference->copy()->startOfYear(), $reference->copy()->endOfYear()],
            'personnalisee' => [Carbon::parse($debut ?? $reference)->startOfDay(), Carbon::parse($fin ?? $reference)->endOfDay()],
            default => [$reference->copy()->startOfMonth(), $reference->copy()->endOfMonth()],
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function situation(Carbon $debut, Carbon $fin): array
    {
        $paiements = Paiement::query()
            ->where('statut', 'valide')
            ->whereBetween('date_paiement', [$debut->toDateString(), $fin->toDateString()])
            ->with('facture.lignes.tarif.typeFrais')
            ->get();
        $depenses = Depense::query()
            ->where('statut', 'valide')
            ->whereBetween('date_depense', [$debut->toDateString(), $fin->toDateString()])
            ->with('categorie:id,libelle')
            ->get();

        $recettes = ['inscriptions' => 0, 'scolarite' => 0, 'examens' => 0, 'autres' => 0];
        foreach ($paiements as $paiement) {
            foreach ($this->allocate($paiement) as $nature => $montant) {
                $recettes[$nature] += $montant;
            }
        }
        $sorties = ['salaires' => 0, 'vacations' => 0, 'fournitures' => 0, 'fonctionnement' => 0, 'autres' => 0];
        foreach ($depenses as $depense) {
            $sorties[$this->expenseNature($depense->categorie?->libelle)] += (int) $depense->montant;
        }
        $totalRecettes = array_sum($recettes);
        $totalDepenses = array_sum($sorties);

        return [
            'periode' => ['debut' => $debut->toDateString(), 'fin' => $fin->toDateString()],
            'recettes' => $recettes,
            'depenses' => $sorties,
            'total_recettes' => $totalRecettes,
            'total_depenses' => $totalDepenses,
            'solde' => $totalRecettes - $totalDepenses,
            'depenses_par_categorie' => $depenses->groupBy(fn (Depense $depense) => $depense->categorie?->libelle ?? 'Sans catégorie')
                ->map(fn (Collection $items, string $categorie): array => ['categorie' => $categorie, 'montant' => (int) $items->sum('montant')])
                ->sortByDesc('montant')->values(),
            'evolution' => $this->evolution($debut, $fin, $paiements, $depenses),
        ];
    }

    /**
     * Répartit un paiement entre les natures de recettes au prorata des lignes de la facture.
     *
     * @return array<string, int>
     */
    private function allocate(Paiement $paiement): array
    {
        $lignes = $paiement->facture?->lignes ?? collect();
        $total = (int) $lignes->sum('montant');
        if ($total === 0) {
            return ['autres' => (int) $paiement->montant];
        }
        $repartition = [];
        $alloue = 0;
        foreach ($lignes->values() as $index => $ligne) {
            $nature = $this->revenueNature($ligne->tarif?->typeFrais?->libelle ?? $ligne->libelle);
            $part = $index === $lignes->count() - 1
                ? (int) $paiement->montant - $alloue
                : (int) floor($paiement->montant * $ligne->montant / $total);
            $alloue += $part;
            $repartition[$nature] = ($repartition[$nature] ?? 0) + $part;
        }

        return $repartition;
    }

    public function revenueNature(?string $libelle): string
    {
        $value = Str::lower(Str::ascii((string) $libelle));

        return match (true) {
            str_contains($value, 'inscription') => 'inscriptions',
            str_contains($value, 'scolarit') => 'scolarite',
            str_contains($value, 'examen') => 'examens',
            default => 'autres',
        };
    }

    public function expenseNature(?string $libelle): string
    {
        $value = Str::lower(Str::ascii((string) $libelle));

        return match (true) {
            str_contains($value, 'salaire') => 'salaires',
            str_contains($value, 'vacation') => 'vacations',
            str_contains($value, 'fourniture') => 'fournitures',
            str_contains($value, 'fonctionnement') || str_contains($value, 'electric') || str_contains($value, 'eau') || str_contains($value, 'loyer') || str_contains($value, 'entretien') => 'fonctionnement',
            default => 'autres',
        };
    }

    /**
     * @param  Collection<int, Paiement>  $paiements
     * @param  Collection<int, Depense>  $depenses
     * @return array<int, array<string, mixed>>
     */
    private function evolution(Carbon $debut, Carbon $fin, Collection $paiements, Collection $depenses): array
    {
        $parJour = $debut->diffInDays($fin) <= 31;
        $format = $parJour ? 'Y-m-d' : 'Y-m';
        $points = [];
        for ($cursor = $debut->copy(); $cursor->lte($fin); $parJour ? $cursor->addDay() : $cursor->addMonthNoOverflow()->startOfMonth()) {
            $points[$cursor->format($format)] = ['periode' => $cursor->format($format), 'recettes' => 0, 'depenses' => 0];
        }
        foreach ($paiements as $paiement) {
            $key = $paiement->date_paiement->format($format);
            if (isset($points[$key])) {
                $points[$key]['recettes'] += (int) $paiement->montant;
            }
        }
        foreach ($depenses as $depense) {
            $key = $depense->date_depense->format($format);
            if (isset($points[$key])) {
                $points[$key]['depenses'] += (int) $depense->montant;
            }
        }

        return array_values($points);
    }
}
