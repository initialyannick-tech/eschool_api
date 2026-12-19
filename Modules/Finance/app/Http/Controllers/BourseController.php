<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\AuditLogger;
use Modules\Core\Services\TabularExport;
use Modules\Finance\Models\Bourse;
use Modules\Finance\Models\BourseBeneficiaire;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\Bulletin;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\Niveau;
use Modules\Pedagogie\Services\InscriptionService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bourses (§8.8) : critères, identification des éligibles, validation,
 * liste des bénéficiaires, historique et export du fichier des boursiers.
 */
class BourseController
{
    use ChecksPermissions;

    private const GERER = ['bourse.management', 'bourse.criteres'];

    private const CONSULTER = ['bourse.management', 'bourse.criteres', 'bourse.eligibilite', 'bourse.valider', 'bourse.beneficiaires'];

    public function references(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::CONSULTER);

        return response()->json([
            'success' => true,
            'data' => [
                'annees_scolaires' => AnneeScolaire::query()->orderByDesc('annee_debut')->get(['id', 'libelle', 'active']),
                'niveaux' => Niveau::query()->where('actif', true)->orderBy('ordre')->get(['id', 'libelle']),
                'classes' => Classe::query()->where('actif', true)->orderBy('nom')->get(['id', 'nom', 'annee_scolaire_id']),
                'droits' => [
                    'gerer' => $this->hasAnyPermission($request->user(), self::GERER),
                    'eligibilite' => $this->hasAnyPermission($request->user(), ['bourse.management', 'bourse.eligibilite']),
                    'valider' => $this->hasAnyPermission($request->user(), ['bourse.management', 'bourse.valider']),
                ],
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::CONSULTER);
        $bourses = Bourse::query()
            ->with('anneeScolaire:id,libelle')
            ->withCount([
                'beneficiaires as proposes_count' => fn (Builder $query) => $query->where('statut', 'propose'),
                'beneficiaires as valides_count' => fn (Builder $query) => $query->where('statut', 'valide'),
            ])
            ->withSum(['beneficiaires as montant_engage' => fn (Builder $query) => $query->where('statut', 'valide')], 'montant_accorde')
            ->when($request->integer('annee_scolaire_id'), fn (Builder $query, int $id) => $query->where('annee_scolaire_id', $id))
            ->latest()
            ->get();

        return response()->json(['success' => true, 'data' => $bourses->map(fn (Bourse $bourse): array => $this->bourseData($bourse))]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::GERER);
        $bourse = Bourse::query()->create($this->validated($request) + ['cree_par_id' => $user->id, 'statut' => 'ouverte']);
        AuditLogger::log('creation', 'Finance', 'Programme de bourse créé', $bourse, [], ['libelle' => $bourse->libelle], $bourse->libelle);

        return response()->json(['success' => true, 'message' => 'Bourse créée.', 'data' => $this->bourseData($bourse)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        $bourse = Bourse::query()->findOrFail($id);
        $data = $this->validated($request);
        $data['statut'] = $request->validate(['statut' => ['nullable', Rule::in(['ouverte', 'cloturee'])]])['statut'] ?? $bourse->statut;
        $bourse->update($data);
        AuditLogger::logChanges('Finance', $bourse, 'Programme de bourse modifié', $bourse->libelle);

        return response()->json(['success' => true, 'message' => 'Bourse modifiée.', 'data' => $this->bourseData($bourse->fresh())]);
    }

    public function beneficiaires(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), self::CONSULTER);
        $bourse = Bourse::query()->findOrFail($id);

        return response()->json(['success' => true, 'data' => $this->beneficiairesData($bourse)]);
    }

    /**
     * Identifie les élèves éligibles selon les critères de la bourse.
     */
    public function eligibles(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), ['bourse.management', 'bourse.eligibilite']);
        $bourse = Bourse::query()->findOrFail($id);
        $criteres = $bourse->criteres ?? [];
        $dejaListes = $bourse->beneficiaires()->pluck('eleve_id')->all();
        $anneeReference = $criteres['annee_reference_id'] ?? $bourse->annee_scolaire_id;

        $inscriptions = Inscription::query()
            ->where('annee_scolaire_id', $bourse->annee_scolaire_id)
            ->whereIn('statut', InscriptionService::STATUTS_ACTIFS)
            ->whereNotIn('eleve_id', $dejaListes)
            ->when($criteres['classe_ids'] ?? [], fn (Builder $query, array $ids) => $query->whereIn('classe_id', $ids))
            ->when($criteres['niveau_ids'] ?? [], fn (Builder $query, array $ids) => $query->whereHas('classe', fn (Builder $classes) => $classes->whereIn('niveau_id', $ids)))
            ->when($criteres['sexe'] ?? null, fn (Builder $query, string $sexe) => $query->whereHas('eleve', fn (Builder $eleves) => $eleves->where('sexe', $sexe)))
            ->with(['eleve:id,matricule,nom,prenom,sexe,situation_particuliere', 'classe:id,nom'])
            ->get();
        $moyennes = $this->moyennesAnnuelles($inscriptions->pluck('eleve_id'), (int) $anneeReference);
        $minimum = isset($criteres['moyenne_min']) ? (float) $criteres['moyenne_min'] : null;

        $eligibles = $inscriptions
            ->map(fn (Inscription $inscription): array => [
                'eleve_id' => $inscription->eleve_id,
                'matricule' => $inscription->eleve?->matricule,
                'nom' => trim(($inscription->eleve?->nom ?? '').' '.($inscription->eleve?->prenom ?? '')),
                'sexe' => $inscription->eleve?->sexe,
                'classe' => $inscription->classe?->nom,
                'moyenne' => $moyennes[$inscription->eleve_id] ?? null,
                'situation_particuliere' => $inscription->eleve?->situation_particuliere,
            ])
            ->filter(fn (array $item): bool => $minimum === null || ($item['moyenne'] !== null && $item['moyenne'] >= $minimum))
            ->sortByDesc(fn (array $item) => $item['moyenne'] ?? -1)
            ->values();

        return response()->json(['success' => true, 'data' => $eligibles]);
    }

    public function propose(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), ['bourse.management', 'bourse.eligibilite']);
        $bourse = Bourse::query()->findOrFail($id);
        abort_if($bourse->statut === 'cloturee', 409, 'Cette bourse est clôturée.');
        $data = $request->validate([
            'eleves' => ['required', 'array', 'min:1'],
            'eleves.*.eleve_id' => ['required', 'integer', 'distinct', 'exists:eleves,id'],
            'eleves.*.critere_social' => ['nullable', 'string', 'max:2000'],
        ]);
        $moyennes = $this->moyennesAnnuelles(collect($data['eleves'])->pluck('eleve_id'), (int) (($bourse->criteres['annee_reference_id'] ?? null) ?: $bourse->annee_scolaire_id));

        DB::transaction(function () use ($bourse, $data, $moyennes): void {
            foreach ($data['eleves'] as $item) {
                BourseBeneficiaire::query()->firstOrCreate(
                    ['bourse_id' => $bourse->id, 'eleve_id' => $item['eleve_id']],
                    ['moyenne_reference' => $moyennes[$item['eleve_id']] ?? null, 'critere_social' => $item['critere_social'] ?? null, 'statut' => 'propose'],
                );
            }
        });

        return response()->json(['success' => true, 'message' => count($data['eleves']).' élève(s) proposé(s).', 'data' => $this->beneficiairesData($bourse)]);
    }

    /**
     * Valide ou rejette une proposition (montant calculé selon l'avantage de la bourse).
     */
    public function decide(Request $request, int $beneficiaireId): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, ['bourse.management', 'bourse.valider']);
        $beneficiaire = BourseBeneficiaire::query()->with(['bourse', 'eleve'])->findOrFail($beneficiaireId);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['valide', 'rejete', 'propose'])],
            'motif' => ['nullable', 'string', 'max:2000'],
            'montant_accorde' => ['nullable', 'integer', 'min:0'],
        ]);
        $bourse = $beneficiaire->bourse;
        if ($data['decision'] === 'valide' && $bourse->nombre_places) {
            $valides = $bourse->beneficiaires()->where('statut', 'valide')->whereKeyNot($beneficiaire->id)->count();
            abort_if($valides >= $bourse->nombre_places, 422, "Le nombre de places ({$bourse->nombre_places}) est atteint.");
        }
        abort_if($data['decision'] === 'rejete' && empty($data['motif']), 422, 'Le motif du rejet est obligatoire.');

        $beneficiaire->update([
            'statut' => $data['decision'],
            'motif' => $data['motif'] ?? null,
            'montant_accorde' => $data['decision'] === 'valide' ? ($data['montant_accorde'] ?? ($bourse->type_avantage === 'montant' ? $bourse->valeur : null)) : null,
            'valide_par_id' => $data['decision'] === 'propose' ? null : $user->id,
            'valide_le' => $data['decision'] === 'propose' ? null : now(),
        ]);
        AuditLogger::log($data['decision'] === 'valide' ? 'validation' : 'modification', 'Finance', 'Bourse : décision '.$data['decision'], $beneficiaire, [], $data, $beneficiaire->eleve?->matricule);

        return response()->json(['success' => true, 'message' => 'Décision enregistrée.', 'data' => $this->beneficiairesData($bourse)]);
    }

    public function export(Request $request, int $id): StreamedResponse
    {
        $this->authorizeAny($request->user(), self::CONSULTER);
        $format = $request->validate(['format' => ['nullable', Rule::in(TabularExport::FORMATS)]])['format'] ?? 'csv';
        $bourse = Bourse::query()->with('anneeScolaire:id,libelle')->findOrFail($id);
        $rows = collect($this->beneficiairesData($bourse))->where('statut', 'valide')->map(fn (array $item): array => [
            $item['matricule'], $item['nom'], $item['classe'], $item['sexe'], $item['moyenne_reference'], $item['montant_accorde'], $item['valide_le'],
        ]);

        return TabularExport::download(
            'Boursiers '.$bourse->libelle.' '.$bourse->anneeScolaire?->libelle,
            ['Matricule', 'Nom et prénom', 'Classe', 'Sexe', 'Moyenne de référence', 'Montant accordé', 'Validé le'],
            $rows,
            $format,
            'Finance',
        );
    }

    /**
     * Historique des bourses d'un élève.
     */
    public function historique(Request $request, int $eleveId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::CONSULTER);

        return response()->json([
            'success' => true,
            'data' => BourseBeneficiaire::query()->where('eleve_id', $eleveId)->with('bourse.anneeScolaire:id,libelle')->latest()->get()
                ->map(fn (BourseBeneficiaire $item): array => [
                    'bourse' => $item->bourse?->libelle,
                    'annee_scolaire' => $item->bourse?->anneeScolaire?->libelle,
                    'statut' => $item->statut,
                    'montant_accorde' => $item->montant_accorde,
                ]),
        ]);
    }

    /**
     * Moyenne annuelle (moyenne des bulletins de l'année de référence).
     *
     * @param  Collection<int, int>  $eleveIds
     * @return array<int, float>
     */
    private function moyennesAnnuelles(Collection $eleveIds, int $anneeId): array
    {
        return Bulletin::query()
            ->whereIn('eleve_id', $eleveIds)
            ->where('annee_scolaire_id', $anneeId)
            ->where('statut', 'valide')
            ->whereNotNull('moyenne_generale')
            ->get()
            ->groupBy('eleve_id')
            ->map(fn ($bulletins) => round((float) $bulletins->avg('moyenne_generale'), 2))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'annee_scolaire_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'libelle' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'type_avantage' => ['required', Rule::in(['montant', 'pourcentage'])],
            'valeur' => ['required', 'integer', 'min:1'],
            'nombre_places' => ['nullable', 'integer', 'min:1'],
            'criteres' => ['nullable', 'array'],
            'criteres.moyenne_min' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'criteres.annee_reference_id' => ['nullable', 'integer', 'exists:annees_scolaires,id'],
            'criteres.niveau_ids' => ['nullable', 'array'],
            'criteres.niveau_ids.*' => ['integer', 'exists:niveaux,id'],
            'criteres.classe_ids' => ['nullable', 'array'],
            'criteres.classe_ids.*' => ['integer', 'exists:classes,id'],
            'criteres.sexe' => ['nullable', Rule::in(['masculin', 'feminin'])],
            'criteres.criteres_sociaux' => ['nullable', 'string', 'max:2000'],
            'criteres.autres' => ['nullable', 'string', 'max:2000'],
        ]);
        abort_if($data['type_avantage'] === 'pourcentage' && $data['valeur'] > 100, 422, 'Un pourcentage ne peut pas dépasser 100.');

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function bourseData(Bourse $bourse): array
    {
        $bourse->loadMissing('anneeScolaire:id,libelle');

        return [
            'id' => $bourse->id,
            'libelle' => $bourse->libelle,
            'description' => $bourse->description,
            'annee_scolaire_id' => $bourse->annee_scolaire_id,
            'annee_scolaire' => $bourse->anneeScolaire?->libelle,
            'type_avantage' => $bourse->type_avantage,
            'valeur' => $bourse->valeur,
            'nombre_places' => $bourse->nombre_places,
            'criteres' => $bourse->criteres ?? [],
            'statut' => $bourse->statut,
            'proposes' => (int) ($bourse->proposes_count ?? 0),
            'valides' => (int) ($bourse->valides_count ?? 0),
            'montant_engage' => (int) ($bourse->montant_engage ?? 0),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function beneficiairesData(Bourse $bourse): array
    {
        $beneficiaires = $bourse->beneficiaires()->with(['eleve:id,matricule,nom,prenom,sexe', 'validateur:id,nom,prenom'])->get();
        $classes = Inscription::query()->where('annee_scolaire_id', $bourse->annee_scolaire_id)
            ->whereIn('eleve_id', $beneficiaires->pluck('eleve_id'))->with('classe:id,nom')->get()->keyBy('eleve_id');

        return $beneficiaires->map(fn (BourseBeneficiaire $item): array => [
            'id' => $item->id,
            'eleve_id' => $item->eleve_id,
            'matricule' => $item->eleve?->matricule,
            'nom' => trim(($item->eleve?->nom ?? '').' '.($item->eleve?->prenom ?? '')),
            'sexe' => $item->eleve?->sexe,
            'classe' => $classes->get($item->eleve_id)?->classe?->nom,
            'moyenne_reference' => $item->moyenne_reference,
            'critere_social' => $item->critere_social,
            'statut' => $item->statut,
            'montant_accorde' => $item->montant_accorde,
            'motif' => $item->motif,
            'validateur' => $item->validateur ? trim($item->validateur->prenom.' '.$item->validateur->nom) : null,
            'valide_le' => $item->valide_le?->format('Y-m-d'),
        ])->sortBy('nom')->values()->all();
    }
}
