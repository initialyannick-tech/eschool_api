<?php

namespace Modules\Pedagogie\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\AuditLogger;
use Modules\Finance\Services\FacturationScolariteService;
use Modules\Pedagogie\Models\Bulletin;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Services\InscriptionService;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Réinscriptions (§6.4) : récupération automatique des élèves d'une classe de l'année
 * précédente, avec leur décision de passage, puis nouvelle inscription dans l'année cible.
 * L'historique des années précédentes est conservé (une inscription par année).
 */
class ReinscriptionController
{
    use ChecksPermissions;

    public function __construct(
        private readonly InscriptionService $inscriptions,
        private readonly FacturationScolariteService $facturation,
    ) {}

    public function candidates(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), ['reinscription.management', 'reinscription.creer', 'inscription.management']);
        $data = $request->validate([
            'classe_source_id' => ['required', 'integer', 'exists:classes,id'],
            'annee_cible_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
        ]);
        $source = Classe::query()->with(['anneeScolaire:id,libelle', 'niveau:id,libelle,ordre'])->findOrFail($data['classe_source_id']);
        abort_if((int) $source->annee_scolaire_id === (int) $data['annee_cible_id'], 422, 'L’année cible doit être différente de l’année de la classe d’origine.');

        $inscriptionsSource = Inscription::query()
            ->where('classe_id', $source->id)
            ->whereIn('statut', InscriptionService::STATUTS_ACTIFS)
            ->with('eleve:id,matricule,nom,prenom,sexe,statut')
            ->get();
        $eleveIds = $inscriptionsSource->pluck('eleve_id');
        $dejaInscrits = Inscription::query()
            ->whereIn('eleve_id', $eleveIds)
            ->where('annee_scolaire_id', $data['annee_cible_id'])
            ->with('classe:id,nom')
            ->get()
            ->keyBy('eleve_id');
        $bulletins = Bulletin::query()
            ->whereIn('eleve_id', $eleveIds)
            ->where('annee_scolaire_id', $source->annee_scolaire_id)
            ->where('statut', 'valide')
            ->orderByDesc('date_fin')
            ->get()
            ->groupBy('eleve_id');

        return response()->json([
            'success' => true,
            'data' => [
                'classe_source' => ['id' => $source->id, 'nom' => $source->nom, 'annee_scolaire' => $source->anneeScolaire?->libelle, 'niveau' => $source->niveau?->libelle],
                'eleves' => $inscriptionsSource->map(function (Inscription $inscription) use ($dejaInscrits, $bulletins): array {
                    $bulletin = $bulletins->get($inscription->eleve_id)?->first();
                    $cible = $dejaInscrits->get($inscription->eleve_id);

                    return [
                        'eleve_id' => $inscription->eleve_id,
                        'matricule' => $inscription->eleve?->matricule,
                        'nom' => $inscription->eleve?->nom,
                        'prenom' => $inscription->eleve?->prenom,
                        'sexe' => $inscription->eleve?->sexe,
                        'statut_eleve' => $inscription->eleve?->statut,
                        'moyenne' => $bulletin?->moyenne_generale,
                        'decision' => $bulletin?->decision,
                        'periode' => $bulletin?->periode,
                        'deja_inscrit' => (bool) $cible,
                        'classe_cible' => $cible?->classe?->nom,
                        'eligible' => ! $cible && ! in_array($inscription->eleve?->statut, ['transfere', 'exclu'], true),
                    ];
                })->sortBy('nom')->values(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, ['reinscription.management', 'reinscription.creer', 'inscription.management']);
        $data = $request->validate([
            'annee_cible_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'classe_cible_id' => ['required', 'integer', 'exists:classes,id'],
            'eleve_ids' => ['required', 'array', 'min:1', 'max:200'],
            'eleve_ids.*' => ['integer', 'distinct', 'exists:eleves,id'],
            'date_inscription' => ['nullable', 'date'],
            'statut' => ['nullable', 'in:affectee,confirmee'],
            'generer_facture' => ['sometimes', 'boolean'],
        ]);
        $classe = Classe::query()->findOrFail($data['classe_cible_id']);
        abort_unless((int) $classe->annee_scolaire_id === (int) $data['annee_cible_id'], 422, 'La classe cible doit appartenir à l’année scolaire cible.');

        $resultats = [];
        foreach (Eleve::query()->whereIn('id', $data['eleve_ids'])->orderBy('nom')->get() as $eleve) {
            try {
                $resultat = DB::transaction(function () use ($eleve, $data, $user): array {
                    $inscription = $this->inscriptions->enroll(
                        $eleve,
                        (int) $data['classe_cible_id'],
                        $data['date_inscription'] ?? null,
                        $data['statut'] ?? 'affectee',
                        'reinscription',
                    );
                    $facture = ($data['generer_facture'] ?? false) ? $this->facturation->invoiceEnrollment($inscription, $user) : null;

                    return ['inscription' => $inscription->numero, 'facture' => $facture?->numero];
                });
                $resultats[] = ['eleve_id' => $eleve->id, 'eleve' => trim($eleve->prenom.' '.$eleve->nom), 'succes' => true] + $resultat;
            } catch (HttpExceptionInterface $exception) {
                $resultats[] = ['eleve_id' => $eleve->id, 'eleve' => trim($eleve->prenom.' '.$eleve->nom), 'succes' => false, 'erreur' => $exception->getMessage()];
            }
        }

        $reussies = collect($resultats)->where('succes', true)->count();
        AuditLogger::log('creation', 'Administration', "Réinscription de {$reussies} élève(s) en {$classe->nom}", $classe, [], ['eleves' => collect($resultats)->where('succes', true)->pluck('eleve_id')->all()], $classe->nom);

        return response()->json([
            'success' => $reussies > 0,
            'message' => "{$reussies} réinscription(s) enregistrée(s) sur ".count($resultats).'.',
            'data' => $resultats,
        ], $reussies > 0 ? 201 : 422);
    }
}
