<?php

namespace Modules\Pedagogie\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Admin\Models\User;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\AuditLogger;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Examen;
use Modules\Pedagogie\Models\ExamenCandidat;
use Modules\Pedagogie\Models\ExamenEpreuve;
use Modules\Pedagogie\Models\ExamenNote;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\Matiere;
use Modules\Pedagogie\Models\Niveau;
use Modules\Pedagogie\Models\Salle;
use Modules\Pedagogie\Services\InscriptionService;
use Modules\Pedagogie\Services\NotificationFamilleService;

/**
 * Examens (§7.10) : examens, épreuves, candidats, salles, surveillants, résultats et décisions.
 */
class ExamenController
{
    use ChecksPermissions;

    private const GERER = ['examen.management', 'examen_session.management'];

    private const CONSULTER = ['examen.management', 'examen.consulter', 'examen_session.management', 'resultat_examen.management', 'resultat_examen.consulter'];

    private const CANDIDATS = ['examen.management', 'examen_candidat.management'];

    private const SALLES = ['examen.management', 'examen_salle.management', 'surveillant.management'];

    private const RESULTATS = ['examen.management', 'resultat_examen.management'];

    public function __construct(private readonly NotificationFamilleService $notifications) {}

    public function references(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::CONSULTER);

        return response()->json([
            'success' => true,
            'data' => [
                'types' => collect(Examen::TYPES)->map(fn ($libelle, $code) => ['code' => $code, 'libelle' => $libelle])->values(),
                'annees_scolaires' => AnneeScolaire::query()->orderByDesc('annee_debut')->get(['id', 'libelle', 'active']),
                'niveaux' => Niveau::query()->where('actif', true)->orderBy('ordre')->get(['id', 'libelle']),
                'classes' => Classe::query()->where('actif', true)->orderBy('nom')->get(['id', 'nom', 'annee_scolaire_id', 'niveau_id']),
                'matieres' => Matiere::query()->where('actif', true)->orderBy('libelle')->get(['id', 'libelle', 'coefficient']),
                'salles' => Salle::query()->where('actif', true)->orderBy('nom')->get(['id', 'code', 'nom', 'capacite']),
                'surveillants' => User::query()
                    ->whereHas('role', fn (Builder $query) => $query->whereIn('code', ['enseignant', 'direction', 'administration']))
                    ->where('status', User::ACTIVE)
                    ->orderBy('nom')->get(['id', 'nom', 'prenom']),
                'droits' => [
                    'gerer' => $this->hasAnyPermission($user, self::GERER),
                    'candidats' => $this->hasAnyPermission($user, self::CANDIDATS),
                    'salles' => $this->hasAnyPermission($user, self::SALLES),
                    'resultats' => $this->hasAnyPermission($user, self::RESULTATS),
                ],
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::CONSULTER);
        $filters = $request->validate(['annee_scolaire_id' => ['nullable', 'integer'], 'statut' => ['nullable', Rule::in(Examen::STATUTS)]]);

        $examens = Examen::query()
            ->with(['anneeScolaire:id,libelle', 'niveau:id,libelle'])
            ->withCount(['epreuves', 'candidats'])
            ->when($filters['annee_scolaire_id'] ?? null, fn (Builder $query, int $id) => $query->where('annee_scolaire_id', $id))
            ->when($filters['statut'] ?? null, fn (Builder $query, string $statut) => $query->where('statut', $statut))
            ->orderByDesc('date_debut')
            ->get();

        return response()->json(['success' => true, 'data' => $examens->map(fn (Examen $examen): array => $this->examenData($examen))]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), self::CONSULTER);
        $examen = Examen::query()->with([
            'anneeScolaire:id,libelle', 'niveau:id,libelle',
            'epreuves' => fn ($query) => $query->orderBy('date_epreuve')->orderBy('heure_debut'),
            'epreuves.matiere:id,libelle', 'epreuves.surveillants:id,nom,prenom',
            'candidats' => fn ($query) => $query->orderBy('numero'),
            'candidats.eleve:id,matricule,nom,prenom,sexe', 'candidats.classe:id,nom', 'candidats.salle:id,nom',
        ])->withCount(['epreuves', 'candidats'])->findOrFail($id);
        $notesSaisies = ExamenNote::query()->whereIn('epreuve_id', $examen->epreuves->pluck('id'))
            ->select('epreuve_id', DB::raw('COUNT(*) as total'))->groupBy('epreuve_id')->pluck('total', 'epreuve_id');

        return response()->json([
            'success' => true,
            'data' => $this->examenData($examen) + [
                'epreuves' => $examen->epreuves->map(fn (ExamenEpreuve $epreuve): array => [
                    'id' => $epreuve->id,
                    'matiere_id' => $epreuve->matiere_id,
                    'matiere' => $epreuve->matiere?->libelle,
                    'date_epreuve' => $epreuve->date_epreuve?->format('Y-m-d'),
                    'heure_debut' => substr((string) $epreuve->heure_debut, 0, 5),
                    'heure_fin' => substr((string) $epreuve->heure_fin, 0, 5),
                    'coefficient' => $epreuve->coefficient,
                    'bareme' => $epreuve->bareme,
                    'surveillants' => $epreuve->surveillants->map(fn (User $user): array => ['id' => $user->id, 'nom' => trim($user->prenom.' '.$user->nom)])->values(),
                    'notes_saisies' => (int) ($notesSaisies[$epreuve->id] ?? 0),
                ])->values(),
                'candidats' => $examen->candidats->map(fn (ExamenCandidat $candidat): array => $this->candidatData($candidat))->values(),
                'salles' => $examen->candidats->whereNotNull('salle_id')->groupBy('salle_id')->map(fn ($group): array => [
                    'salle' => $group->first()->salle?->nom,
                    'candidats' => $group->count(),
                ])->values(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::GERER);
        $examen = Examen::query()->create($this->validatedExamen($request) + ['cree_par_id' => $user->id, 'statut' => 'planifie']);
        AuditLogger::log('creation', 'Examens', 'Examen créé', $examen, [], ['libelle' => $examen->libelle], $examen->libelle);

        return response()->json(['success' => true, 'message' => 'Examen créé.', 'data' => $this->examenData($examen->fresh())], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        $examen = Examen::query()->findOrFail($id);
        $this->assertNotPublished($examen);
        $data = $this->validatedExamen($request);
        $data['statut'] = $request->validate(['statut' => ['nullable', Rule::in(['planifie', 'en_cours', 'termine'])]])['statut'] ?? $examen->statut;
        $examen->update($data);
        AuditLogger::logChanges('Examens', $examen, 'Examen modifié', $examen->libelle);

        return response()->json(['success' => true, 'message' => 'Examen modifié.', 'data' => $this->examenData($examen->fresh())]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        $examen = Examen::query()->findOrFail($id);
        abort_if(
            ExamenNote::query()->whereIn('epreuve_id', $examen->epreuves()->pluck('id'))->exists(),
            409,
            'Des notes ont déjà été saisies pour cet examen : il ne peut plus être supprimé.',
        );
        $examen->delete();
        AuditLogger::log('suppression', 'Examens', 'Examen supprimé', $examen, ['libelle' => $examen->libelle]);

        return response()->json(['success' => true, 'message' => 'Examen supprimé.']);
    }

    public function storeEpreuve(Request $request, int $examenId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        $examen = Examen::query()->findOrFail($examenId);
        $this->assertNotPublished($examen);
        $data = $this->validatedEpreuve($request, $examen);
        $epreuve = $examen->epreuves()->create($data);

        return response()->json(['success' => true, 'message' => 'Épreuve ajoutée.', 'data' => $epreuve], 201);
    }

    public function updateEpreuve(Request $request, int $epreuveId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        $epreuve = ExamenEpreuve::query()->with('examen')->findOrFail($epreuveId);
        $this->assertNotPublished($epreuve->examen);
        $epreuve->update($this->validatedEpreuve($request, $epreuve->examen, $epreuve));

        return response()->json(['success' => true, 'message' => 'Épreuve modifiée.', 'data' => $epreuve->fresh()]);
    }

    public function destroyEpreuve(Request $request, int $epreuveId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        $epreuve = ExamenEpreuve::query()->with('examen')->findOrFail($epreuveId);
        $this->assertNotPublished($epreuve->examen);
        abort_if($epreuve->notes()->exists(), 409, 'Des notes ont été saisies pour cette épreuve.');
        $epreuve->delete();

        return response()->json(['success' => true, 'message' => 'Épreuve supprimée.']);
    }

    /**
     * Inscrit comme candidats les élèves de classes entières ou des élèves choisis.
     */
    public function addCandidats(Request $request, int $examenId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::CANDIDATS);
        $examen = Examen::query()->findOrFail($examenId);
        $this->assertNotPublished($examen);
        $data = $request->validate([
            'classe_ids' => ['nullable', 'array'],
            'classe_ids.*' => ['integer', 'exists:classes,id'],
            'eleve_ids' => ['nullable', 'array'],
            'eleve_ids.*' => ['integer', 'exists:eleves,id'],
        ]);
        $inscriptions = Inscription::query()
            ->where('annee_scolaire_id', $examen->annee_scolaire_id)
            ->whereIn('statut', InscriptionService::STATUTS_ACTIFS)
            ->where(fn (Builder $query) => $query
                ->whereIn('classe_id', $data['classe_ids'] ?? [])
                ->orWhereIn('eleve_id', $data['eleve_ids'] ?? []))
            ->with('eleve:id,nom,prenom')
            ->get()
            ->sortBy(fn (Inscription $inscription) => $inscription->eleve?->nom.' '.$inscription->eleve?->prenom);
        abort_if($inscriptions->isEmpty(), 422, 'Aucun élève inscrit pour cette année ne correspond à la sélection.');

        $ajoutes = DB::transaction(function () use ($examen, $inscriptions): int {
            $existants = $examen->candidats()->pluck('eleve_id')->all();
            $sequence = $examen->candidats()->count();
            $ajoutes = 0;
            foreach ($inscriptions as $inscription) {
                if (in_array($inscription->eleve_id, $existants, true)) {
                    continue;
                }
                $sequence++;
                $examen->candidats()->create([
                    'eleve_id' => $inscription->eleve_id,
                    'classe_id' => $inscription->classe_id,
                    'numero' => sprintf('EX%d-%04d', $examen->id, $sequence),
                ]);
                $ajoutes++;
            }

            return $ajoutes;
        });

        return response()->json(['success' => true, 'message' => "{$ajoutes} candidat(s) ajouté(s)."], 201);
    }

    public function removeCandidat(Request $request, int $candidatId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::CANDIDATS);
        $candidat = ExamenCandidat::query()->with('examen')->findOrFail($candidatId);
        $this->assertNotPublished($candidat->examen);
        abort_if($candidat->notes()->exists(), 409, 'Des notes ont été saisies pour ce candidat.');
        $candidat->delete();

        return response()->json(['success' => true, 'message' => 'Candidat retiré.']);
    }

    /**
     * Répartit les candidats dans les salles choisies, dans la limite de leur capacité.
     */
    public function repartir(Request $request, int $examenId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::SALLES);
        $examen = Examen::query()->findOrFail($examenId);
        $this->assertNotPublished($examen);
        $data = $request->validate(['salle_ids' => ['required', 'array', 'min:1'], 'salle_ids.*' => ['integer', 'distinct', 'exists:salles,id']]);
        $salles = Salle::query()->whereIn('id', $data['salle_ids'])->get()->sortBy(fn (Salle $salle) => array_search($salle->id, $data['salle_ids'], true))->values();
        $candidats = $examen->candidats()->with('eleve:id,nom,prenom')->get()->sortBy(fn (ExamenCandidat $candidat) => $candidat->eleve?->nom.' '.$candidat->eleve?->prenom)->values();
        abort_if($salles->sum('capacite') < $candidats->count(), 422, 'La capacité des salles ('.$salles->sum('capacite').' places) est insuffisante pour '.$candidats->count().' candidat(s).');

        DB::transaction(function () use ($salles, $candidats): void {
            $index = 0;
            foreach ($salles as $salle) {
                foreach ($candidats->slice($index, $salle->capacite) as $candidat) {
                    $candidat->update(['salle_id' => $salle->id]);
                }
                $index += $salle->capacite;
            }
        });

        return response()->json(['success' => true, 'message' => 'Candidats répartis dans les salles.']);
    }

    /**
     * Affecte les surveillants d'une épreuve en évitant qu'un surveillant soit sur deux épreuves simultanées.
     */
    public function surveillants(Request $request, int $epreuveId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::SALLES);
        $epreuve = ExamenEpreuve::query()->with('examen')->findOrFail($epreuveId);
        $this->assertNotPublished($epreuve->examen);
        $data = $request->validate(['user_ids' => ['present', 'array'], 'user_ids.*' => ['integer', 'distinct', 'exists:users,id']]);

        $conflits = ExamenEpreuve::query()
            ->whereKeyNot($epreuve->id)
            ->whereDate('date_epreuve', $epreuve->date_epreuve)
            ->where('heure_debut', '<', $epreuve->heure_fin)
            ->where('heure_fin', '>', $epreuve->heure_debut)
            ->whereHas('surveillants', fn (Builder $query) => $query->whereIn('users.id', $data['user_ids']))
            ->with(['surveillants' => fn ($query) => $query->whereIn('users.id', $data['user_ids']), 'matiere:id,libelle'])
            ->get();
        if ($conflits->isNotEmpty()) {
            $conflit = $conflits->first();
            $nom = $conflit->surveillants->first();
            abort(422, 'Conflit : '.trim(($nom?->prenom ?? '').' '.($nom?->nom ?? '')).' surveille déjà l’épreuve de '.$conflit->matiere?->libelle.' sur ce créneau.');
        }
        $epreuve->surveillants()->sync($data['user_ids']);

        return response()->json(['success' => true, 'message' => 'Surveillants affectés.']);
    }

    public function notesRoster(Request $request, int $epreuveId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::RESULTATS);
        $epreuve = ExamenEpreuve::query()->with(['matiere:id,libelle', 'examen'])->findOrFail($epreuveId);
        $notes = $epreuve->notes()->get()->keyBy('candidat_id');
        $candidats = $epreuve->examen->candidats()->with('eleve:id,matricule,nom,prenom')->orderBy('numero')->get();

        return response()->json([
            'success' => true,
            'data' => [
                'epreuve' => ['id' => $epreuve->id, 'matiere' => $epreuve->matiere?->libelle, 'bareme' => $epreuve->bareme, 'verrouille' => $epreuve->examen->statut === 'publie'],
                'candidats' => $candidats->map(fn (ExamenCandidat $candidat): array => [
                    'candidat_id' => $candidat->id,
                    'numero' => $candidat->numero,
                    'nom' => trim(($candidat->eleve?->nom ?? '').' '.($candidat->eleve?->prenom ?? '')),
                    'matricule' => $candidat->eleve?->matricule,
                    'note' => $notes->get($candidat->id)?->note,
                    'absent' => (bool) $notes->get($candidat->id)?->absent,
                ])->values(),
            ],
        ]);
    }

    public function storeNotes(Request $request, int $epreuveId): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::RESULTATS);
        $epreuve = ExamenEpreuve::query()->with('examen')->findOrFail($epreuveId);
        $this->assertNotPublished($epreuve->examen);
        $data = $request->validate([
            'notes' => ['required', 'array', 'min:1'],
            'notes.*.candidat_id' => ['required', 'integer', 'distinct'],
            'notes.*.note' => ['nullable', 'numeric', 'min:0', 'max:'.$epreuve->bareme],
            'notes.*.absent' => ['sometimes', 'boolean'],
        ]);
        $candidatIds = $epreuve->examen->candidats()->pluck('id')->all();

        DB::transaction(function () use ($data, $epreuve, $user, $candidatIds): void {
            foreach ($data['notes'] as $item) {
                abort_unless(in_array((int) $item['candidat_id'], $candidatIds, true), 422, 'Un candidat ne fait pas partie de cet examen.');
                $absent = (bool) ($item['absent'] ?? false);
                if (! $absent && ($item['note'] ?? null) === null) {
                    ExamenNote::query()->where('epreuve_id', $epreuve->id)->where('candidat_id', $item['candidat_id'])->delete();

                    continue;
                }
                ExamenNote::query()->updateOrCreate(
                    ['epreuve_id' => $epreuve->id, 'candidat_id' => $item['candidat_id']],
                    ['note' => $absent ? null : $item['note'], 'absent' => $absent, 'saisi_par_id' => $user->id],
                );
            }
        });
        AuditLogger::log('modification', 'Examens', 'Saisie des notes d’examen', $epreuve, [], ['notes' => count($data['notes'])], $epreuve->examen->libelle);

        return response()->json(['success' => true, 'message' => 'Notes enregistrées.']);
    }

    /**
     * Délibération : moyennes pondérées sur 20, rang, décision et mention.
     */
    public function deliberer(Request $request, int $examenId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::RESULTATS);
        $examen = Examen::query()->with(['epreuves', 'candidats'])->findOrFail($examenId);
        $this->assertNotPublished($examen);
        abort_if($examen->epreuves->isEmpty() || $examen->candidats->isEmpty(), 422, 'L’examen doit avoir des épreuves et des candidats.');
        $notes = ExamenNote::query()->whereIn('epreuve_id', $examen->epreuves->pluck('id'))->get()->groupBy('candidat_id');

        DB::transaction(function () use ($examen, $notes): void {
            $resultats = $examen->candidats->map(function (ExamenCandidat $candidat) use ($examen, $notes): array {
                $candidatNotes = $notes->get($candidat->id, collect())->keyBy('epreuve_id');
                $presences = $candidatNotes->where('absent', false)->whereNotNull('note');
                if ($presences->isEmpty()) {
                    return ['candidat' => $candidat, 'moyenne' => null, 'absent' => true];
                }
                $totalCoef = 0;
                $total = 0;
                foreach ($examen->epreuves as $epreuve) {
                    $note = $candidatNotes->get($epreuve->id);
                    $sur20 = ($note && ! $note->absent && $note->note !== null) ? ($note->note / $epreuve->bareme) * 20 : 0;
                    $total += $sur20 * $epreuve->coefficient;
                    $totalCoef += $epreuve->coefficient;
                }

                return ['candidat' => $candidat, 'moyenne' => $totalCoef > 0 ? round($total / $totalCoef, 2) : null, 'absent' => false];
            });

            $classement = $resultats->whereNotNull('moyenne')->sortByDesc('moyenne')->values();
            $rang = 0;
            $precedente = null;
            foreach ($classement as $index => $resultat) {
                if ($precedente === null || $resultat['moyenne'] !== $precedente) {
                    $rang = $index + 1;
                    $precedente = $resultat['moyenne'];
                }
                $moyenne = $resultat['moyenne'];
                $resultat['candidat']->update([
                    'moyenne' => $moyenne,
                    'rang' => $rang,
                    'decision' => $moyenne >= $examen->moyenne_admission ? 'admis' : 'ajourne',
                    'mention' => $this->mention($moyenne, $examen->moyenne_admission),
                ]);
            }
            foreach ($resultats->where('absent', true) as $resultat) {
                $resultat['candidat']->update(['moyenne' => null, 'rang' => null, 'decision' => 'absent', 'mention' => null]);
            }
            $examen->update(['statut' => 'termine']);
        });
        AuditLogger::log('validation', 'Examens', 'Délibération de l’examen', $examen, [], [], $examen->libelle);

        return response()->json(['success' => true, 'message' => 'Délibération effectuée : moyennes, rangs et décisions calculés.']);
    }

    public function publier(Request $request, int $examenId): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::RESULTATS);
        $examen = Examen::query()->with('candidats.eleve')->findOrFail($examenId);
        abort_unless($examen->statut === 'termine', 422, 'Procédez à la délibération avant de publier les résultats.');
        $examen->update(['statut' => 'publie', 'publie_le' => now()]);
        foreach ($examen->candidats as $candidat) {
            if ($candidat->eleve) {
                $this->notifications->notify(
                    $candidat->eleve,
                    'resultat_examen',
                    'Résultats : '.$examen->libelle,
                    'Les résultats de l’examen « '.$examen->libelle.' » sont disponibles dans l’espace eSchool.',
                    ['database'],
                    true,
                    $user,
                );
            }
        }
        AuditLogger::log('validation', 'Examens', 'Publication des résultats', $examen, [], [], $examen->libelle);

        return response()->json(['success' => true, 'message' => 'Résultats publiés et familles notifiées.']);
    }

    /**
     * Résultats publiés visibles par les parents et les élèves (RG-11).
     */
    public function mesResultats(Request $request): JsonResponse
    {
        $restricted = $this->restrictedStudentIds($request->user()) ?? [];
        $candidats = ExamenCandidat::query()
            ->whereIn('eleve_id', $restricted)
            ->whereHas('examen', fn (Builder $query) => $query->where('statut', 'publie'))
            ->with(['examen:id,libelle,type,date_debut,annee_scolaire_id', 'eleve:id,matricule,nom,prenom', 'notes.epreuve.matiere:id,libelle'])
            ->get();

        return response()->json([
            'success' => true,
            'data' => $candidats->map(fn (ExamenCandidat $candidat): array => $this->candidatData($candidat) + [
                'examen' => $candidat->examen?->libelle,
                'date' => $candidat->examen?->date_debut?->format('Y-m-d'),
                'notes' => $candidat->notes->map(fn (ExamenNote $note): array => [
                    'matiere' => $note->epreuve?->matiere?->libelle,
                    'note' => $note->note,
                    'bareme' => $note->epreuve?->bareme,
                    'absent' => $note->absent,
                ])->values(),
            ])->values(),
        ]);
    }

    private function mention(float $moyenne, float $seuil): ?string
    {
        return match (true) {
            $moyenne < $seuil => null,
            $moyenne >= 16 => 'Très bien',
            $moyenne >= 14 => 'Bien',
            $moyenne >= 12 => 'Assez bien',
            default => 'Passable',
        };
    }

    private function assertNotPublished(Examen $examen): void
    {
        abort_if($examen->statut === 'publie', 409, 'Les résultats de cet examen sont publiés : il est verrouillé.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedExamen(Request $request): array
    {
        return $request->validate([
            'annee_scolaire_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'niveau_id' => ['nullable', 'integer', 'exists:niveaux,id'],
            'libelle' => ['required', 'string', 'max:180'],
            'type' => ['required', Rule::in(array_keys(Examen::TYPES))],
            'date_debut' => ['required', 'date'],
            'date_fin' => ['required', 'date', 'after_or_equal:date_debut'],
            'moyenne_admission' => ['required', 'numeric', 'min:0', 'max:20'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedEpreuve(Request $request, Examen $examen, ?ExamenEpreuve $epreuve = null): array
    {
        $data = $request->validate([
            'matiere_id' => ['required', 'integer', 'exists:matieres,id', Rule::unique('examen_epreuves', 'matiere_id')->where('examen_id', $examen->id)->ignore($epreuve?->id)],
            'date_epreuve' => ['required', 'date', 'after_or_equal:'.$examen->date_debut->format('Y-m-d'), 'before_or_equal:'.$examen->date_fin->format('Y-m-d')],
            'heure_debut' => ['required', 'date_format:H:i'],
            'heure_fin' => ['required', 'date_format:H:i', 'after:heure_debut'],
            'coefficient' => ['required', 'numeric', 'gt:0', 'max:100'],
            'bareme' => ['required', 'numeric', 'gt:0', 'max:1000'],
        ], [
            'matiere_id.unique' => 'Cette matière a déjà une épreuve dans cet examen.',
            'date_epreuve.after_or_equal' => 'L’épreuve doit avoir lieu pendant la période de l’examen.',
            'date_epreuve.before_or_equal' => 'L’épreuve doit avoir lieu pendant la période de l’examen.',
        ]);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function examenData(Examen $examen): array
    {
        $examen->loadMissing(['anneeScolaire:id,libelle', 'niveau:id,libelle']);

        return [
            'id' => $examen->id,
            'libelle' => $examen->libelle,
            'type' => $examen->type,
            'type_libelle' => Examen::TYPES[$examen->type] ?? $examen->type,
            'annee_scolaire_id' => $examen->annee_scolaire_id,
            'annee_scolaire' => $examen->anneeScolaire?->libelle,
            'niveau_id' => $examen->niveau_id,
            'niveau' => $examen->niveau?->libelle,
            'date_debut' => $examen->date_debut?->format('Y-m-d'),
            'date_fin' => $examen->date_fin?->format('Y-m-d'),
            'moyenne_admission' => $examen->moyenne_admission,
            'statut' => $examen->statut,
            'description' => $examen->description,
            'epreuves_count' => $examen->epreuves_count ?? null,
            'candidats_count' => $examen->candidats_count ?? null,
            'publie_le' => $examen->publie_le?->format('Y-m-d H:i'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function candidatData(ExamenCandidat $candidat): array
    {
        return [
            'id' => $candidat->id,
            'numero' => $candidat->numero,
            'eleve_id' => $candidat->eleve_id,
            'nom' => trim(($candidat->eleve?->nom ?? '').' '.($candidat->eleve?->prenom ?? '')),
            'matricule' => $candidat->eleve?->matricule,
            'sexe' => $candidat->eleve?->sexe,
            'classe' => $candidat->classe?->nom,
            'salle' => $candidat->salle?->nom,
            'moyenne' => $candidat->moyenne,
            'rang' => $candidat->rang,
            'decision' => $candidat->decision,
            'mention' => $candidat->mention,
        ];
    }
}
