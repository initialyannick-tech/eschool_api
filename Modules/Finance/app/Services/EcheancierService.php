<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Finance\Models\Echeance;
use Modules\Finance\Models\Facture;

/**
 * Suivi des échéances (§8.4). Le montant déjà payé sur la facture est imputé aux
 * échéances dans l'ordre chronologique : chaque échéance est payée, partiellement
 * payée, à venir ou en retard.
 */
class EcheancierService
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function suivi(Facture $facture): Collection
    {
        $reste = $facture->statut === 'annulee' ? 0 : (int) $facture->montant_paye;
        $today = Carbon::today();

        return $facture->echeances()->orderBy('ordre')->get()->map(function (Echeance $echeance) use (&$reste, $today, $facture): array {
            $paye = min($reste, $echeance->montant);
            $reste -= $paye;
            $du = $echeance->montant - $paye;
            $statut = match (true) {
                $facture->statut === 'annulee' => 'annulee',
                $du === 0 => 'payee',
                $echeance->date_echeance->lt($today) => 'en_retard',
                $paye > 0 => 'partiellement_payee',
                default => 'a_venir',
            };

            return [
                'id' => $echeance->id,
                'ordre' => $echeance->ordre,
                'libelle' => $echeance->libelle,
                'date_echeance' => $echeance->date_echeance->format('Y-m-d'),
                'montant' => $echeance->montant,
                'montant_paye' => $paye,
                'reste' => $du,
                'statut' => $statut,
                'derniere_relance_le' => $echeance->derniere_relance_le?->format('Y-m-d H:i'),
            ];
        });
    }

    /**
     * Découpe une facture en échéances égales (le reliquat est porté par la dernière).
     *
     * @return array<int, array<string, mixed>>
     */
    public function split(Facture $facture, int $nombre, string $premiereDate, int $intervalleMois): array
    {
        $base = intdiv((int) $facture->montant_total, $nombre);
        $date = Carbon::parse($premiereDate);
        $lignes = [];
        for ($i = 1; $i <= $nombre; $i++) {
            $lignes[] = [
                'libelle' => "Échéance {$i}",
                'date_echeance' => $date->copy()->addMonthsNoOverflow(($i - 1) * $intervalleMois)->toDateString(),
                'montant' => $i === $nombre ? (int) $facture->montant_total - $base * ($nombre - 1) : $base,
            ];
        }

        return $lignes;
    }
}
