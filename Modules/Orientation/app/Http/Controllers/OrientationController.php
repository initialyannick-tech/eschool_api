<?php

namespace Modules\Orientation\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Admin\Models\User;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\AuditLogger;
use Modules\Core\Services\TabularExport;
use Modules\Orientation\Models\Orientation;
use Modules\Orientation\Models\OrientationCampagne;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\Bulletin;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\Serie;
use Modules\Pedagogie\Services\InscriptionService;
use Modules\Pedagogie\Services\NotificationFamilleService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Orientation des élèves (§11) : campagnes par palier (5e, 3e, terminale), résultats,
 * choix de filières et de parcours, propositions, avis et décision finale.
 */
class OrientationController
{
    use ChecksPermissions;

    private const GERER = ['orientation.management', 'orientation.5e', 'orientation.3e', 'orientation.terminale'];

    private const VALIDER = ['orientation.management', 'orientation.valider'];

    public function __construct(private readonly NotificationFamilleService $notifications) {}

    public function references(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, [...self::GERER, ...self::VALIDER]);

        return response()->json([
            'success' => true,
            'data' => [
                'paliers' => collect(OrientationCampagne::PALIERS)->map(fn ($libelle, $code) => ['code' => $code, 'libelle' => $libelle])->values(),
                'paliers_autorises' => collect(array_keys(OrientationCampagne::PALIERS))
                    ->filter(fn (string $palier) => $this->hasAnyPermission($user, ['orientation.management', 'orientation.'.$palier]))->values(),
                'annees_scolaires' => AnneeScolaire::query()->orderByDesc('annee_debut')->get(['id', 'libelle', 'active']),
                'series' => Serie::query()->where('actif', true)->orderBy('libelle')->get(['id', 'code', 'libelle']),
                'peut_valider' => $this->hasAnyPermission($user, self::VALIDER),
            ],
        ]);
    }

    public function campagnes(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), [...self::GERER, ...self::VALIDER]);
        $campagnes = OrientationCampagne::query()
            ->with('anneeScolaire:id,libelle')
            ->withCount([
                'orientations',
                'orientations as decidees_count' => fn (Builder $query) => $query->where('statut', 'decidee'),
                'orientations as choix_count' => fn (Builder $query) => $query->has('choix'),
            ])
            ->when($request->integer('annee_scolaire_id'), fn (Builder $query, int $id) => $query->where('annee_scolaire_id', $id))
            ->orderByDesc('annee_scolaire_id')
            ->get();

        return response()->json(['success' => true, 'data' => $campagnes->map(fn (OrientationCampagne $campagne): array => $this->campagneData($campagne))]);
    }

    public function storeCampagne(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $this->validatedCampagne($request);
        $this->authorizePalier($user, $data['palier']);
        abort_if(
            OrientationCampagne::query()->where('annee_scolaire_id', $data['annee_scolaire_id'])->where('palier', $data['palier'])->exists(),
            409,
            'Une campagne existe déjà pour ce palier et cette année scolaire.',
        );
        $campagne = OrientationCampagne::query()->create($data + ['cree_par_id' => $user->id, 'statut' => 'preparation']);
        AuditLogger::log('creation', 'Orientation', 'Campagne d’orientation créée', $campagne, [], ['palier' => $campagne->palier], $campagne->libelle);

        return response()->json(['success' => true, 'message' => 'Campagne créée.', 'data' => $this->campagneData($campagne)], 201);
    }

    public function updateCampagne(Request $request, int $id): JsonResponse
    {
        $campagne = OrientationCampagne::query()->findOrFail($id);
        $this->authorizePalier($request->user(), $campagne->palier);
        $data = $this->validatedCampagne($request, $campagne);
        $data['statut'] = $request->validate(['statut' => ['nullable', Rule::in(['preparation', 'ouverte', 'cloturee'])]])['statut'] ?? $campagne->statut;
        $campagne->update(collect($data)->except(['annee_scolaire_id', 'palier'])->all());
        AuditLogger::logChanges('Orientation', $campagne, 'Campagne d’orientation modifiée', $campagne->libelle);

        return response()->json(['success' => true, 'message' => 'Campagne mise à jour.', 'data' => $this->campagneData($campagne->fresh())]);
    }

    /**
     * Crée les dossiers d'orientation des élèves des classes du palier, avec leurs résultats.
     */
    public function initialiser(Request $request, int $id): JsonResponse
    {
        $campagne = OrientationCampagne::query()->findOrFail($id);
        $this->authorizePalier($request->user(), $campagne->palier);
        abort_if($campagne->statut === 'cloturee', 409, 'Cette campagne est clôturée.');

        $inscriptions = Inscription::query()
            ->where('annee_scolaire_id', $campagne->annee_scolaire_id)
            ->whereIn('statut', InscriptionService::STATUTS_ACTIFS)
            ->whereHas('classe.niveau', fn (Builder $query) => $query->where('palier_orientation', $campagne->palier))
            ->get();
        abort_if(
            $inscriptions->isEmpty(),
            422,
            'Aucun élève trouvé : rattachez les classes concernées à un niveau ayant le palier « '.$campagne->palier.' » (Paramètres > Niveaux).',
        );

        $resultats = $this->resultatsAnnuels($inscriptions->pluck('eleve_id')->all(), (int) $campagne->annee_scolaire_id);
        $creees = DB::transaction(function () use ($campagne, $inscriptions, $resultats): int {
            $creees = 0;
            foreach ($inscriptions as $inscription) {
                $orientation = Orientation::query()->firstOrNew(['campagne_id' => $campagne->id, 'eleve_id' => $inscription->eleve_id]);
                $creees += $orientation->exists ? 0 : 1;
                $orientation->fill([
                    'classe_id' => $inscription->classe_id,
                    'moyenne_annuelle' => $resultats[$inscription->eleve_id]['moyenne'] ?? null,
                    'resultats' => $resultats[$inscription->eleve_id]['matieres'] ?? [],
                ]);
                if (! $orientation->exists) {
                    $orientation->statut = 'en_attente';
                }
                $orientation->save();
            }

            return $creees;
        });

        return response()->json(['success' => true, 'message' => "{$creees} dossier(s) créé(s) ; résultats mis à jour pour ".$inscriptions->count().' élève(s).']);
    }

    public function orientations(Request $request, int $campagneId): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, [...self::GERER, ...self::VALIDER]);
        $campagne = OrientationCampagne::query()->findOrFail($campagneId);
        $filters = $request->validate(['statut' => ['nullable', 'string'], 'classe_id' => ['nullable', 'integer']]);
        $orientations = $campagne->orientations()
            ->with(['eleve:id,matricule,nom,prenom,sexe', 'classe:id,nom', 'choix', 'decideur:id,nom,prenom'])
            ->when($filters['statut'] ?? null, fn (Builder $query, string $statut) => $query->where('statut', $statut))
            ->when($filters['classe_id'] ?? null, fn (Builder $query, int $id) => $query->where('classe_id', $id))
            ->get()
            ->sortBy(fn (Orientation $orientation) => ($orientation->classe?->nom ?? '').' '.$orientation->eleve?->nom)
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'campagne' => $this->campagneData($campagne),
                'orientations' => $orientations->map(fn (Orientation $orientation): array => $this->orientationData($orientation)),
                'repartition' => $orientations->whereNotNull('decision_finale')->groupBy('decision_finale')
                    ->map(fn ($items, string $filiere): array => ['filiere' => $filiere, 'total' => $items->count()])->sortByDesc('total')->values(),
            ],
        ]);
    }

    /**
     * Choix de filières et de parcours, saisis par l'établissement ou par la famille (campagne ouverte).
     */
    public function saveChoix(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $orientation = Orientation::query()->with('campagne')->findOrFail($id);
        $restricted = $this->restrictedStudentIds($user);
        if ($restricted !== null) {
            abort_unless(in_array($orientation->eleve_id, $restricted, true), 403);
            abort_unless($orientation->campagne->statut === 'ouverte', 409, 'La saisie des vœux est fermée pour cette campagne.');
        } else {
            $this->authorizePalier($user, $orientation->campagne->palier);
        }
        abort_if($orientation->statut === 'decidee', 409, 'La décision finale a été prise : les choix ne peuvent plus être modifiés.');
        $data = $request->validate([
            'choix' => ['required', 'array', 'min:1', 'max:'.$orientation->campagne->nombre_choix],
            'choix.*.filiere' => ['required', 'string', 'max:180', 'distinct'],
            'choix.*.parcours' => ['nullable', 'string', 'max:180'],
        ]);

        DB::transaction(function () use ($orientation, $data, $user): void {
            $orientation->choix()->delete();
            foreach (array_values($data['choix']) as $index => $choix) {
                $orientation->choix()->create($choix + ['rang' => $index + 1, 'saisi_par_id' => $user->id]);
            }
            if ($orientation->statut === 'en_attente') {
                $orientation->update(['statut' => 'choix_saisis']);
            }
        });

        return response()->json(['success' => true, 'message' => 'Choix enregistrés.', 'data' => $this->orientationData($orientation->fresh())]);
    }

    /**
     * Proposition et avis du conseil de classe.
     */
    public function proposition(Request $request, int $id): JsonResponse
    {
        $orientation = Orientation::query()->with('campagne')->findOrFail($id);
        $this->authorizePalier($request->user(), $orientation->campagne->palier);
        abort_if($orientation->statut === 'decidee', 409, 'La décision finale a déjà été prise.');
        $data = $request->validate([
            'proposition' => ['required', 'string', 'max:180'],
            'avis_conseil' => ['required', Rule::in(['favorable', 'reserve', 'defavorable'])],
            'motivation_conseil' => ['nullable', 'string', 'max:5000'],
            'observations' => ['nullable', 'string', 'max:5000'],
        ]);
        $orientation->update($data + ['statut' => 'proposee', 'avis_famille' => null, 'commentaire_famille' => null]);
        AuditLogger::log('modification', 'Orientation', 'Proposition d’orientation', $orientation, [], $data, $orientation->eleve?->matricule);

        return response()->json(['success' => true, 'message' => 'Proposition enregistrée : la famille peut donner son avis.', 'data' => $this->orientationData($orientation->fresh())]);
    }

    /**
     * Avis de la famille sur la proposition (accepte ou conteste).
     */
    public function avisFamille(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $orientation = Orientation::query()->with('campagne')->findOrFail($id);
        $restricted = $this->restrictedStudentIds($user);
        if ($restricted !== null) {
            abort_unless(in_array($orientation->eleve_id, $restricted, true), 403);
        } else {
            $this->authorizePalier($user, $orientation->campagne->palier);
        }
        abort_unless($orientation->statut === 'proposee', 409, 'Aucune proposition en attente d’avis.');
        $data = $request->validate([
            'avis_famille' => ['required', Rule::in(['accepte', 'conteste'])],
            'commentaire_famille' => ['nullable', 'string', 'max:5000', 'required_if:avis_famille,conteste'],
        ]);
        $orientation->update($data);

        return response()->json(['success' => true, 'message' => 'Avis de la famille enregistré.', 'data' => $this->orientationData($orientation->fresh())]);
    }

    public function decision(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::VALIDER);
        $orientation = Orientation::query()->with(['campagne', 'eleve'])->findOrFail($id);
        abort_if($orientation->statut === 'decidee', 409, 'La décision finale a déjà été prise ; utilisez une réorientation.');
        $data = $request->validate([
            'decision_finale' => ['required', 'string', 'max:180'],
            'observations' => ['nullable', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($orientation, $data, $user): void {
            $orientation->update($data + ['statut' => 'decidee', 'decide_par_id' => $user->id, 'decide_le' => now()]);
            $orientation->eleve?->update(['statut' => 'orienté']);
        });
        $this->notifications->notify(
            $orientation->eleve,
            'orientation',
            'Décision d’orientation',
            'Décision d’orientation pour '.trim($orientation->eleve->prenom.' '.$orientation->eleve->nom).' : '.$data['decision_finale'].'.',
            ['database', 'mail'],
            true,
            $user,
        );
        AuditLogger::log('validation', 'Orientation', 'Décision finale d’orientation', $orientation, [], $data, $orientation->eleve?->matricule);

        return response()->json(['success' => true, 'message' => 'Décision finale enregistrée et famille notifiée.', 'data' => $this->orientationData($orientation->fresh())]);
    }

    /**
     * Dossiers d'orientation des enfants (espace parent / élève).
     */
    public function mesOrientations(Request $request): JsonResponse
    {
        $restricted = $this->restrictedStudentIds($request->user()) ?? [];
        $orientations = Orientation::query()
            ->whereIn('eleve_id', $restricted)
            ->with(['campagne.anneeScolaire:id,libelle', 'eleve:id,matricule,nom,prenom', 'classe:id,nom', 'choix'])
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $orientations->map(fn (Orientation $orientation): array => $this->orientationData($orientation) + [
                'campagne' => $this->campagneData($orientation->campagne),
            ]),
        ]);
    }

    /**
     * Rapport d'orientation (§10.4) en CSV ou Excel.
     */
    public function export(Request $request, int $campagneId): StreamedResponse
    {
        $this->authorizeAny($request->user(), [...self::GERER, ...self::VALIDER, 'rapport.exporter']);
        $format = $request->validate(['format' => ['nullable', Rule::in(TabularExport::FORMATS)]])['format'] ?? 'csv';
        $campagne = OrientationCampagne::query()->with('anneeScolaire:id,libelle')->findOrFail($campagneId);
        $rows = $campagne->orientations()->with(['eleve:id,matricule,nom,prenom,sexe', 'classe:id,nom', 'choix'])->get()
            ->sortBy(fn (Orientation $orientation) => ($orientation->classe?->nom ?? '').' '.$orientation->eleve?->nom)
            ->map(fn (Orientation $orientation): array => [
                $orientation->eleve?->matricule,
                trim(($orientation->eleve?->nom ?? '').' '.($orientation->eleve?->prenom ?? '')),
                $orientation->eleve?->sexe,
                $orientation->classe?->nom,
                $orientation->moyenne_annuelle,
                $orientation->choix->pluck('filiere')->join(' > '),
                $orientation->proposition,
                $orientation->avis_conseil,
                $orientation->avis_famille,
                $orientation->decision_finale,
            ]);

        return TabularExport::download(
            'Orientation '.$campagne->palier.' '.$campagne->anneeScolaire?->libelle,
            ['Matricule', 'Élève', 'Sexe', 'Classe', 'Moyenne annuelle', 'Choix (par ordre)', 'Proposition', 'Avis du conseil', 'Avis de la famille', 'Décision finale'],
            $rows,
            $format,
            'Orientation',
        );
    }

    /**
     * Moyenne annuelle et moyennes par matière à partir des bulletins de l'année.
     *
     * @param  array<int, int>  $eleveIds
     * @return array<int, array{moyenne: float|null, matieres: array<int, array{matiere: string, moyenne: float}>}>
     */
    private function resultatsAnnuels(array $eleveIds, int $anneeId): array
    {
        return Bulletin::query()->whereIn('eleve_id', $eleveIds)->where('annee_scolaire_id', $anneeId)->where('statut', 'valide')->get()
            ->groupBy('eleve_id')
            ->map(function ($bulletins): array {
                $matieres = $bulletins->flatMap(fn (Bulletin $bulletin) => $bulletin->donnees['matieres'] ?? [])
                    ->filter(fn (array $item): bool => isset($item['moyenne']))
                    ->groupBy('matiere')
                    ->map(fn ($items, string $matiere): array => ['matiere' => $matiere, 'moyenne' => round((float) collect($items)->avg('moyenne'), 2)])
                    ->values()->all();
                $moyennes = $bulletins->whereNotNull('moyenne_generale');

                return [
                    'moyenne' => $moyennes->isNotEmpty() ? round((float) $moyennes->avg('moyenne_generale'), 2) : null,
                    'matieres' => $matieres,
                ];
            })->all();
    }

    private function authorizePalier(User $user, string $palier): void
    {
        $this->authorizeAny($user, ['orientation.management', 'orientation.'.$palier]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedCampagne(Request $request, ?OrientationCampagne $campagne = null): array
    {
        return $request->validate([
            'annee_scolaire_id' => [$campagne ? 'sometimes' : 'required', 'integer', 'exists:annees_scolaires,id'],
            'palier' => [$campagne ? 'sometimes' : 'required', Rule::in(array_keys(OrientationCampagne::PALIERS))],
            'libelle' => ['required', 'string', 'max:180'],
            'date_ouverture' => ['nullable', 'date'],
            'date_cloture' => ['nullable', 'date', 'after_or_equal:date_ouverture'],
            'filieres' => ['nullable', 'array', 'max:30'],
            'filieres.*' => ['string', 'max:180', 'distinct'],
            'nombre_choix' => ['required', 'integer', 'min:1', 'max:5'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function campagneData(OrientationCampagne $campagne): array
    {
        $campagne->loadMissing('anneeScolaire:id,libelle');

        return [
            'id' => $campagne->id,
            'libelle' => $campagne->libelle,
            'palier' => $campagne->palier,
            'palier_libelle' => OrientationCampagne::PALIERS[$campagne->palier] ?? $campagne->palier,
            'annee_scolaire_id' => $campagne->annee_scolaire_id,
            'annee_scolaire' => $campagne->anneeScolaire?->libelle,
            'date_ouverture' => $campagne->date_ouverture?->format('Y-m-d'),
            'date_cloture' => $campagne->date_cloture?->format('Y-m-d'),
            'filieres' => $campagne->filieres ?? [],
            'nombre_choix' => $campagne->nombre_choix,
            'description' => $campagne->description,
            'statut' => $campagne->statut,
            'eleves' => (int) ($campagne->orientations_count ?? 0),
            'avec_choix' => (int) ($campagne->choix_count ?? 0),
            'decidees' => (int) ($campagne->decidees_count ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function orientationData(Orientation $orientation): array
    {
        $orientation->loadMissing(['eleve:id,matricule,nom,prenom,sexe', 'classe:id,nom', 'choix', 'decideur:id,nom,prenom']);

        return [
            'id' => $orientation->id,
            'eleve_id' => $orientation->eleve_id,
            'eleve' => trim(($orientation->eleve?->nom ?? '').' '.($orientation->eleve?->prenom ?? '')),
            'matricule' => $orientation->eleve?->matricule,
            'sexe' => $orientation->eleve?->sexe,
            'classe' => $orientation->classe?->nom,
            'moyenne_annuelle' => $orientation->moyenne_annuelle,
            'resultats' => $orientation->resultats ?? [],
            'choix' => $orientation->choix->map(fn ($choix): array => ['rang' => $choix->rang, 'filiere' => $choix->filiere, 'parcours' => $choix->parcours])->values(),
            'proposition' => $orientation->proposition,
            'avis_conseil' => $orientation->avis_conseil,
            'motivation_conseil' => $orientation->motivation_conseil,
            'avis_famille' => $orientation->avis_famille,
            'commentaire_famille' => $orientation->commentaire_famille,
            'decision_finale' => $orientation->decision_finale,
            'decideur' => $orientation->decideur ? trim($orientation->decideur->prenom.' '.$orientation->decideur->nom) : null,
            'decide_le' => $orientation->decide_le?->format('Y-m-d'),
            'statut' => $orientation->statut,
            'observations' => $orientation->observations,
        ];
    }
}
