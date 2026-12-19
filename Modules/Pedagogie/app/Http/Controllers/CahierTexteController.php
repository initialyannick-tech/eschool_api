<?php

namespace Modules\Pedagogie\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Admin\Models\User;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\AuditLogger;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\CahierTexte;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\EmploiDuTemps;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\Matiere;
use Modules\Pedagogie\Services\InscriptionService;

/**
 * Cahier de textes (§7.4) : l'enseignant renseigne ses séances ; la direction suit
 * l'avancement des programmes et vise les cahiers.
 */
class CahierTexteController
{
    use ChecksPermissions;

    private const SAISIR = ['cahier_texte.management', 'cahier_texte.creer', 'cahier_texte.modifier'];

    private const CONSULTER = ['cahier_texte.management', 'cahier_texte.consulter', 'cahier_texte.creer'];

    private const VISER = ['cahier_texte.management', 'cahier_texte.consulter'];

    public function references(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::CONSULTER);
        $schedules = EmploiDuTemps::query()
            ->where('actif', true)
            ->when($this->isTeacher($user), fn (Builder $query) => $query->where('enseignant_id', $user->id))
            ->with(['classe:id,nom,annee_scolaire_id', 'matiere:id,libelle'])
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'enseignant' => $this->isTeacher($user),
                'peut_saisir' => $this->hasAnyPermission($user, self::SAISIR),
                'peut_viser' => ! $this->isTeacher($user) && $this->hasAnyPermission($user, self::VISER),
                'annees_scolaires' => AnneeScolaire::query()->orderByDesc('annee_debut')->get(['id', 'libelle', 'active']),
                'classes' => $this->isTeacher($user)
                    ? Classe::query()->whereIn('id', $schedules->pluck('classe_id'))->orderBy('nom')->get(['id', 'nom', 'annee_scolaire_id'])
                    : Classe::query()->where('actif', true)->orderBy('nom')->get(['id', 'nom', 'annee_scolaire_id']),
                'matieres' => $this->isTeacher($user)
                    ? Matiere::query()->whereIn('id', $schedules->pluck('matiere_id'))->orderBy('libelle')->get(['id', 'libelle'])
                    : Matiere::query()->where('actif', true)->orderBy('libelle')->get(['id', 'libelle']),
                'creneaux' => $schedules->map(fn (EmploiDuTemps $slot): array => [
                    'id' => $slot->id,
                    'annee_scolaire_id' => $slot->annee_scolaire_id,
                    'classe_id' => $slot->classe_id,
                    'classe' => $slot->classe?->nom,
                    'matiere_id' => $slot->matiere_id,
                    'matiere' => $slot->matiere?->libelle,
                    'enseignant_id' => $slot->enseignant_id,
                    'jour_semaine' => $slot->jour_semaine,
                    'heure_debut' => substr((string) $slot->heure_debut, 0, 5),
                    'heure_fin' => substr((string) $slot->heure_fin, 0, 5),
                ])->values(),
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $restricted = $this->restrictedStudentIds($user);
        if ($restricted === null) {
            $this->authorizeAny($user, self::CONSULTER);
        }
        $filters = $request->validate([
            'annee_scolaire_id' => ['nullable', 'integer'],
            'classe_id' => ['nullable', 'integer'],
            'matiere_id' => ['nullable', 'integer'],
            'enseignant_id' => ['nullable', 'integer'],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date'],
            'non_vises' => ['nullable', 'boolean'],
        ]);

        $entries = CahierTexte::query()
            ->with(['classe:id,nom', 'matiere:id,libelle', 'enseignant:id,nom,prenom', 'viseur:id,nom,prenom'])
            ->when($this->isTeacher($user), fn (Builder $query) => $query->where('enseignant_id', $user->id))
            ->when($restricted !== null, fn (Builder $query) => $query->whereIn('classe_id', Inscription::query()
                ->whereIn('eleve_id', $restricted)->whereIn('statut', InscriptionService::STATUTS_ACTIFS)->pluck('classe_id')))
            ->when($filters['annee_scolaire_id'] ?? null, fn (Builder $query, int $id) => $query->where('annee_scolaire_id', $id))
            ->when($filters['classe_id'] ?? null, fn (Builder $query, int $id) => $query->where('classe_id', $id))
            ->when($filters['matiere_id'] ?? null, fn (Builder $query, int $id) => $query->where('matiere_id', $id))
            ->when($filters['enseignant_id'] ?? null, fn (Builder $query, int $id) => $query->where('enseignant_id', $id))
            ->when($filters['date_debut'] ?? null, fn (Builder $query, string $date) => $query->whereDate('date_seance', '>=', $date))
            ->when($filters['date_fin'] ?? null, fn (Builder $query, string $date) => $query->whereDate('date_seance', '<=', $date))
            ->when($filters['non_vises'] ?? false, fn (Builder $query) => $query->whereNull('vise_le'))
            ->orderByDesc('date_seance')
            ->orderByDesc('heure_debut')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $entries->getCollection()->map(fn (CahierTexte $entry): array => $this->data($entry, $user)),
            'meta' => ['current_page' => $entries->currentPage(), 'last_page' => $entries->lastPage(), 'total' => $entries->total()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::SAISIR);
        $data = $this->validated($request);
        $classe = Classe::query()->findOrFail($data['classe_id']);
        $data['annee_scolaire_id'] = $classe->annee_scolaire_id;
        $this->assertTeaching($user, $data);
        $entry = CahierTexte::query()->create($data + ['enseignant_id' => $this->isTeacher($user) ? $user->id : ($data['enseignant_id'] ?? $user->id)]);
        AuditLogger::log('creation', 'Pédagogie', 'Séance ajoutée au cahier de textes', $entry, [], ['chapitre' => $entry->chapitre], $classe->nom);

        return response()->json(['success' => true, 'message' => 'Séance enregistrée dans le cahier de textes.', 'data' => $this->data($entry->fresh(), $user)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::SAISIR);
        $entry = CahierTexte::query()->findOrFail($id);
        $this->assertOwner($user, $entry);
        abort_if($entry->vise_le !== null, 409, 'Cette séance a été visée par la direction et ne peut plus être modifiée.');
        $data = $this->validated($request);
        $data['annee_scolaire_id'] = Classe::query()->whereKey($data['classe_id'])->value('annee_scolaire_id');
        $this->assertTeaching($user, $data);
        $entry->update($data);
        AuditLogger::logChanges('Pédagogie', $entry, 'Séance du cahier de textes modifiée');

        return response()->json(['success' => true, 'message' => 'Séance mise à jour.', 'data' => $this->data($entry->fresh(), $user)]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::SAISIR);
        $entry = CahierTexte::query()->findOrFail($id);
        $this->assertOwner($user, $entry);
        abort_if($entry->vise_le !== null, 409, 'Une séance visée ne peut pas être supprimée.');
        $entry->delete();
        AuditLogger::log('suppression', 'Pédagogie', 'Séance supprimée du cahier de textes', $entry, ['chapitre' => $entry->chapitre]);

        return response()->json(['success' => true, 'message' => 'Séance supprimée.']);
    }

    public function viser(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        abort_if($this->isTeacher($user), 403, 'Le visa est réservé à la direction.');
        $this->authorizeAny($user, self::VISER);
        $entry = CahierTexte::query()->findOrFail($id);
        $data = $request->validate(['commentaire' => ['nullable', 'string', 'max:2000']]);
        $entry->update(['vise_par_id' => $user->id, 'vise_le' => now(), 'commentaire_direction' => $data['commentaire'] ?? null]);
        AuditLogger::log('validation', 'Pédagogie', 'Visa du cahier de textes', $entry, [], ['commentaire' => $entry->commentaire_direction]);

        return response()->json(['success' => true, 'message' => 'Séance visée.', 'data' => $this->data($entry->fresh(), $user)]);
    }

    /**
     * Avancement des programmes : séances réalisées comparées aux séances prévues à l'emploi du temps.
     */
    public function avancement(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::CONSULTER);
        $data = $request->validate([
            'annee_scolaire_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'classe_id' => ['nullable', 'integer'],
        ]);
        $annee = AnneeScolaire::query()->findOrFail($data['annee_scolaire_id']);
        $debut = $annee->date_ouverture ? Carbon::parse($annee->date_ouverture) : Carbon::create($annee->annee_debut, 9, 1);
        $fin = $annee->date_cloture ? Carbon::parse($annee->date_cloture) : now();
        $semaines = max(0, (int) floor($debut->diffInDays(min($fin, now()), false) / 7));

        $slots = EmploiDuTemps::query()
            ->where('annee_scolaire_id', $annee->id)
            ->where('actif', true)
            ->when($data['classe_id'] ?? null, fn (Builder $query, int $id) => $query->where('classe_id', $id))
            ->when($this->isTeacher($user), fn (Builder $query) => $query->where('enseignant_id', $user->id))
            ->with(['classe:id,nom', 'matiere:id,libelle', 'enseignant:id,nom,prenom'])
            ->get()
            ->groupBy(fn (EmploiDuTemps $slot): string => $slot->classe_id.'-'.$slot->matiere_id);

        $entries = CahierTexte::query()
            ->where('annee_scolaire_id', $annee->id)
            ->when($data['classe_id'] ?? null, fn (Builder $query, int $id) => $query->where('classe_id', $id))
            ->orderBy('date_seance')
            ->get()
            ->groupBy(fn (CahierTexte $entry): string => $entry->classe_id.'-'.$entry->matiere_id);

        $rows = $slots->map(function ($group, string $key) use ($entries, $semaines): array {
            $first = $group->first();
            $done = $entries->get($key, collect());
            $prevues = $group->count() * $semaines;
            $last = $done->last();

            return [
                'classe' => $first->classe?->nom,
                'matiere' => $first->matiere?->libelle,
                'enseignant' => $first->enseignant ? trim($first->enseignant->prenom.' '.$first->enseignant->nom) : null,
                'creneaux_semaine' => $group->count(),
                'seances_prevues' => $prevues,
                'seances_realisees' => $done->count(),
                'taux' => $prevues > 0 ? round(min(100, $done->count() * 100 / $prevues), 1) : null,
                'dernier_chapitre' => $last?->chapitre,
                'derniere_seance' => $last?->date_seance?->format('Y-m-d'),
                'non_visees' => $done->whereNull('vise_le')->count(),
            ];
        })->sortBy(['classe', 'matiere'])->values();

        return response()->json(['success' => true, 'data' => ['semaines_ecoulees' => $semaines, 'lignes' => $rows]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'matiere_id' => ['required', 'integer', 'exists:matieres,id'],
            'emploi_du_temps_id' => ['nullable', 'integer', 'exists:emplois_du_temps,id'],
            'enseignant_id' => ['nullable', 'integer', 'exists:users,id'],
            'date_seance' => ['required', 'date', 'before_or_equal:today'],
            'heure_debut' => ['nullable', 'date_format:H:i'],
            'heure_fin' => ['nullable', 'date_format:H:i', 'after:heure_debut'],
            'chapitre' => ['required', 'string', 'max:180'],
            'theme' => ['nullable', 'string', 'max:180'],
            'contenu' => ['required', 'string', 'max:10000'],
            'objectifs' => ['nullable', 'string', 'max:5000'],
            'devoirs' => ['nullable', 'string', 'max:5000'],
            'date_remise_devoirs' => ['nullable', 'date', 'after_or_equal:date_seance'],
            'exercices' => ['nullable', 'string', 'max:5000'],
            'observations' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertTeaching(User $user, array $data): void
    {
        if (! $this->isTeacher($user)) {
            return;
        }
        abort_unless(
            EmploiDuTemps::query()->where('enseignant_id', $user->id)->where('classe_id', $data['classe_id'])
                ->where('matiere_id', $data['matiere_id'])->where('actif', true)->exists(),
            403,
            'Vous n’enseignez pas cette matière dans cette classe.',
        );
    }

    private function assertOwner(User $user, CahierTexte $entry): void
    {
        if ($this->isTeacher($user)) {
            abort_unless((int) $entry->enseignant_id === (int) $user->id, 403, 'Vous ne pouvez modifier que vos propres séances.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function data(CahierTexte $entry, User $user): array
    {
        $entry->loadMissing(['classe:id,nom', 'matiere:id,libelle', 'enseignant:id,nom,prenom', 'viseur:id,nom,prenom']);

        return [
            'id' => $entry->id,
            'classe_id' => $entry->classe_id,
            'classe' => $entry->classe?->nom,
            'matiere_id' => $entry->matiere_id,
            'matiere' => $entry->matiere?->libelle,
            'enseignant' => $entry->enseignant ? trim($entry->enseignant->prenom.' '.$entry->enseignant->nom) : null,
            'emploi_du_temps_id' => $entry->emploi_du_temps_id,
            'date_seance' => $entry->date_seance?->format('Y-m-d'),
            'heure_debut' => $entry->heure_debut ? substr((string) $entry->heure_debut, 0, 5) : null,
            'heure_fin' => $entry->heure_fin ? substr((string) $entry->heure_fin, 0, 5) : null,
            'chapitre' => $entry->chapitre,
            'theme' => $entry->theme,
            'contenu' => $entry->contenu,
            'objectifs' => $entry->objectifs,
            'devoirs' => $entry->devoirs,
            'date_remise_devoirs' => $entry->date_remise_devoirs?->format('Y-m-d'),
            'exercices' => $entry->exercices,
            'observations' => $entry->observations,
            'vise' => $entry->vise_le !== null,
            'vise_le' => $entry->vise_le?->format('Y-m-d H:i'),
            'viseur' => $entry->viseur ? trim($entry->viseur->prenom.' '.$entry->viseur->nom) : null,
            'commentaire_direction' => $entry->commentaire_direction,
            'modifiable' => $entry->vise_le === null && (! $this->isTeacher($user) || (int) $entry->enseignant_id === (int) $user->id),
        ];
    }
}
