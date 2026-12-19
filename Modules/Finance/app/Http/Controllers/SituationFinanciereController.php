<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Finance\Services\SituationFinanciereService;

/**
 * Tableau de bord financier (§8.11) filtrable par période.
 */
class SituationFinanciereController
{
    use ChecksPermissions;

    public function __construct(private readonly SituationFinanciereService $situation) {}

    public function __invoke(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), [
            'facture.management', 'paiement.management', 'paiement.consulter', 'depense.management', 'depense.consulter', 'statistique.financiere',
        ]);
        $data = $request->validate([
            'periode' => ['nullable', Rule::in(SituationFinanciereService::PERIODES)],
            'date' => ['nullable', 'date'],
            'date_debut' => ['nullable', 'date', 'required_if:periode,personnalisee'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut', 'required_if:periode,personnalisee'],
        ]);
        [$debut, $fin] = $this->situation->range($data['periode'] ?? 'mois', $data['date'] ?? null, $data['date_debut'] ?? null, $data['date_fin'] ?? null);
        abort_if($debut->diffInDays($fin) > 3700, 422, 'La période demandée est trop longue.');

        return response()->json(['success' => true, 'data' => $this->situation->situation($debut, $fin)]);
    }
}
