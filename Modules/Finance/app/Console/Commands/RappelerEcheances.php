<?php

namespace Modules\Finance\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Modules\Finance\Models\Echeance;
use Modules\Finance\Services\EcheancierService;
use Modules\Pedagogie\Services\NotificationFamilleService;

class RappelerEcheances extends Command
{
    protected $signature = 'finance:remind-echeances';

    protected $description = 'Envoie les rappels des échéances de paiement à venir ou en retard.';

    public function handle(EcheancierService $echeancier, NotificationFamilleService $notifications): int
    {
        $nombreRelances = 0;
        Echeance::query()
            ->whereDate('date_echeance', '<=', now()->addDays(3)->toDateString())
            ->where(function (Builder $query): void {
                $query->whereNull('derniere_relance_le')
                    ->orWhere('derniere_relance_le', '<=', now()->subDays(7));
            })
            ->whereHas('facture', fn (Builder $query) => $query->where('statut', '!=', 'annulee'))
            ->with('facture.eleve')
            ->orderBy('date_echeance')
            ->chunkById(100, function ($echeances) use ($echeancier, $notifications, &$nombreRelances): void {
                foreach ($echeances->groupBy('facture_id') as $factureEcheances) {
                    $facture = $factureEcheances->first()->facture;
                    $eleve = $facture?->eleve;
                    if (! $facture || ! $eleve) {
                        continue;
                    }

                    $detailsById = $echeancier->suivi($facture)->keyBy('id');
                    foreach ($factureEcheances as $echeance) {
                        $detail = $detailsById->get($echeance->id);
                        if (! $detail || (int) $detail['reste'] === 0) {
                            continue;
                        }

                        $enRetard = $detail['statut'] === 'en_retard';
                        $message = sprintf(
                            'L’échéance « %s » de la facture %s %s le %s. Reste à payer : %s FCFA.',
                            $echeance->libelle,
                            $facture->numero,
                            $enRetard ? 'est en retard depuis' : 'arrive à échéance le',
                            $echeance->date_echeance->format('d/m/Y'),
                            number_format((int) $detail['reste'], 0, ',', ' '),
                        );
                        $destinataires = $notifications->notify(
                            $eleve,
                            'echeance',
                            $enRetard ? 'Échéance de paiement en retard' : 'Échéance de paiement à venir',
                            $message,
                            ['database', 'mail'],
                        );
                        if ($destinataires > 0) {
                            $echeance->update(['derniere_relance_le' => now()]);
                            $nombreRelances += $destinataires;
                        }
                    }
                }
            });

        $this->info("Rappels envoyés à {$nombreRelances} responsable(s).");

        return self::SUCCESS;
    }
}
