<?php

namespace Modules\Reporting\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\Classe;
use Modules\Reporting\Services\StatistiqueService;

/**
 * Statistiques scolaires (§10.2) et financières (§10.3).
 */
class StatistiqueController
{
    use ChecksPermissions;

    public function __construct(private readonly StatistiqueService $statistiques) {}

    public function references(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, ['statistique.consulter', 'statistique.scolaire', 'statistique.financiere', 'rapport.consulter', 'dashboard.consulter']);

        return response()->json([
            'success' => true,
            'data' => [
                'annees_scolaires' => AnneeScolaire::query()->orderByDesc('annee_debut')->get(['id', 'libelle', 'active']),
                'classes' => Classe::query()->orderBy('nom')->get(['id', 'nom', 'annee_scolaire_id']),
                'droits' => [
                    'scolaires' => $this->hasAnyPermission($user, ['statistique.consulter', 'statistique.scolaire']),
                    'financieres' => $this->hasAnyPermission($user, ['statistique.financiere']) || ($this->hasPermission($user, 'statistique.consulter') && $this->hasAnyPermission($user, ['facture.management', 'facture.consulter', 'paiement.management'])),
                ],
            ],
        ]);
    }

    public function scolaires(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), ['statistique.consulter', 'statistique.scolaire']);
        $data = $request->validate([
            'annee_scolaire_id' => ['nullable', 'integer', 'exists:annees_scolaires,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
        ]);
        $annee = $this->statistiques->annee($data['annee_scolaire_id'] ?? null);
        abort_unless($annee, 422, 'Aucune année scolaire n’est configurée.');

        return response()->json([
            'success' => true,
            'data' => [
                'annee_scolaire' => ['id' => $annee->id, 'libelle' => $annee->libelle],
                'effectifs' => $this->statistiques->effectifs($annee),
                'resultats' => $this->statistiques->resultats($annee, $data['classe_id'] ?? null),
                'assiduite' => $this->statistiques->assiduite($annee, $data['classe_id'] ?? null),
            ],
        ]);
    }

    public function financieres(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(
            $this->hasAnyPermission($user, ['statistique.financiere'])
            || ($this->hasPermission($user, 'statistique.consulter') && $this->hasAnyPermission($user, ['facture.management', 'facture.consulter', 'paiement.management'])),
            403,
            'Action non autorisée.',
        );
        $data = $request->validate(['annee_scolaire_id' => ['nullable', 'integer', 'exists:annees_scolaires,id']]);
        $annee = $this->statistiques->annee($data['annee_scolaire_id'] ?? null);
        abort_unless($annee, 422, 'Aucune année scolaire n’est configurée.');

        return response()->json([
            'success' => true,
            'data' => ['annee_scolaire' => ['id' => $annee->id, 'libelle' => $annee->libelle]] + $this->statistiques->finances($annee),
        ]);
    }
}
