<?php

namespace Modules\Pedagogie\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Admin\Models\User;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\Bulletin;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\EmploiDuTemps;
use Modules\Pedagogie\Models\Evaluation;
use Modules\Pedagogie\Models\HistoriqueNote;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\Matiere;
use Modules\Pedagogie\Models\Note;
use Modules\Pedagogie\Models\Presence;
use Modules\Pedagogie\Services\NotificationFamilleService;

class SuiviScolaireController
{
    private const INSCRIPTION_STATUSES = ['affectee', 'confirmee'];

    private const PRESENCE_STATUSES = [
        'present',
        'absent_justifie',
        'absent_non_justifie',
        'retard',
    ];

    public function references(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, [
            'evaluation.management', 'note.management', 'note.saisir', 'note.consulter', 'note.valider',
            'absence.management', 'absence.saisir', 'absence.consulter',
            'bulletin.management', 'bulletin.consulter', 'bulletin.generer',
        ]), 403);

        $schedules = EmploiDuTemps::query()
            ->where('actif', true)
            ->when($this->isTeacher($user), fn (Builder $query) => $query->where('enseignant_id', $user->id))
            ->with(['classe:id,nom,annee_scolaire_id', 'matiere:id,libelle,coefficient'])
            ->get();

        $classIds = $schedules->pluck('classe_id')->unique();
        $yearIds = $schedules->pluck('annee_scolaire_id')->unique();
        $subjectIds = $schedules->pluck('matiere_id')->unique();

        if (! $this->isTeacher($user)) {
            $classes = Classe::query()->where('actif', true)->with('anneeScolaire:id,libelle')->get();
            $subjects = Matiere::query()->where('actif', true)->get(['id', 'libelle', 'coefficient']);
            $years = AnneeScolaire::query()->orderByDesc('annee_debut')->get(['id', 'libelle', 'active']);
            $schedules = EmploiDuTemps::query()->where('actif', true)
                ->with(['classe:id,nom,annee_scolaire_id', 'matiere:id,libelle,coefficient'])
                ->get();
        } else {
            $classes = Classe::query()->whereIn('id', $classIds)->with('anneeScolaire:id,libelle')->get();
            $subjects = Matiere::query()->whereIn('id', $subjectIds)->get(['id', 'libelle', 'coefficient']);
            $years = AnneeScolaire::query()->whereIn('id', $yearIds)->orderByDesc('annee_debut')->get(['id', 'libelle', 'active']);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'enseignant' => $this->isTeacher($user),
                'annees_scolaires' => $years,
                'classes' => $classes,
                'matieres' => $subjects,
                'emplois_du_temps' => $schedules->map(fn (EmploiDuTemps $schedule): array => [
                    'id' => $schedule->id,
                    'annee_scolaire_id' => $schedule->annee_scolaire_id,
                    'classe_id' => $schedule->classe_id,
                    'classe' => $schedule->classe?->nom,
                    'matiere_id' => $schedule->matiere_id,
                    'matiere' => $schedule->matiere?->libelle,
                    'enseignant_id' => $schedule->enseignant_id,
                    'jour_semaine' => $schedule->jour_semaine,
                    'heure_debut' => $schedule->heure_debut,
                    'heure_fin' => $schedule->heure_fin,
                ])->values(),
            ],
        ]);
    }

    public function evaluations(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, [
            'evaluation.management', 'note.management', 'note.saisir', 'note.consulter', 'note.valider',
        ]), 403);

        $filters = $request->validate([
            'annee_scolaire_id' => ['nullable', 'integer', 'exists:annees_scolaires,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
            'matiere_id' => ['nullable', 'integer', 'exists:matieres,id'],
            'periode' => ['nullable', 'string', 'max:80'],
        ]);
        $query = Evaluation::query()->with(['classe:id,nom', 'matiere:id,libelle,coefficient', 'createur:id,nom,prenom']);
        foreach (['annee_scolaire_id', 'classe_id', 'matiere_id', 'periode'] as $filter) {
            if (isset($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }
        if ($this->isTeacher($user)) {
            $this->restrictToTeacherSchedules($query, $user);
        }

        return response()->json([
            'success' => true,
            'data' => $query->orderByDesc('date_evaluation')->get(),
        ]);
    }

    public function storeEvaluation(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, ['evaluation.management']), 403);

        $data = $request->validate([
            'annee_scolaire_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'matiere_id' => ['required', 'integer', 'exists:matieres,id'],
            'libelle' => ['required', 'string', 'max:160'],
            'type' => ['required', 'string', 'max:40'],
            'periode' => ['required', 'string', 'max:80'],
            'date_evaluation' => ['required', 'date'],
            'bareme' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'coefficient' => ['required', 'numeric', 'gt:0', 'max:100'],
        ]);
        $class = Classe::query()->findOrFail($data['classe_id']);
        abort_if(
            (int) $class->annee_scolaire_id !== (int) $data['annee_scolaire_id'],
            422,
            'La classe sélectionnée ne correspond pas à cette année scolaire.',
        );
        $this->assertTeachingContext(
            $user,
            (int) $data['annee_scolaire_id'],
            (int) $data['classe_id'],
            (int) $data['matiere_id'],
        );

        $evaluation = Evaluation::query()->create($data + ['cree_par_id' => $user->id]);

        return response()->json([
            'success' => true,
            'message' => 'Évaluation créée.',
            'data' => $evaluation->load(['classe:id,nom', 'matiere:id,libelle,coefficient']),
        ], 201);
    }

    public function evaluationRoster(Request $request, int $evaluationId): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, [
            'evaluation.management', 'note.management', 'note.saisir', 'note.consulter', 'note.valider',
        ]), 403);

        $evaluation = Evaluation::query()->with('matiere:id,libelle')->findOrFail($evaluationId);
        $this->assertTeachingContext(
            $user,
            (int) $evaluation->annee_scolaire_id,
            (int) $evaluation->classe_id,
            (int) $evaluation->matiere_id,
        );
        $evaluation->load('notes.historique.modificateur:id,nom,prenom');
        $notesByStudent = $evaluation->notes->keyBy('eleve_id');
        $students = $this->roster((int) $evaluation->classe_id, (int) $evaluation->annee_scolaire_id)
            ->with(['eleve:id,matricule,nom,prenom'])
            ->get()
            ->map(function (Inscription $inscription) use ($notesByStudent): array {
                $note = $notesByStudent->get($inscription->eleve_id);

                return [
                    'eleve_id' => $inscription->eleve_id,
                    'matricule' => $inscription->eleve->matricule,
                    'nom' => $inscription->eleve->nom,
                    'prenom' => $inscription->eleve->prenom,
                    'valeur' => $note?->valeur,
                    'observation' => $note?->observation,
                    'statut' => $note?->statut ?? 'non_saisie',
                    'historique' => $note?->historique->map(fn (HistoriqueNote $entry): array => [
                        'ancienne' => $entry->valeur_ancienne,
                        'nouvelle' => $entry->valeur_nouvelle,
                        'motif' => $entry->motif,
                        'modificateur' => trim(($entry->modificateur?->prenom ?? '').' '.($entry->modificateur?->nom ?? '')),
                        'date' => $entry->created_at?->toISOString(),
                    ])->values() ?? [],
                ];
            });

        return response()->json([
            'success' => true,
            'data' => [
                'evaluation' => $evaluation,
                'eleves' => $students,
            ],
        ]);
    }

    public function storeNotes(Request $request, int $evaluationId): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, ['note.management', 'note.saisir']), 403);

        $evaluation = Evaluation::query()->findOrFail($evaluationId);
        $this->assertTeachingContext(
            $user,
            (int) $evaluation->annee_scolaire_id,
            (int) $evaluation->classe_id,
            (int) $evaluation->matiere_id,
        );
        $data = $request->validate([
            'notes' => ['required', 'array', 'min:1', 'max:250'],
            'notes.*.eleve_id' => ['required', 'integer', 'distinct', 'exists:eleves,id'],
            'notes.*.valeur' => ['required', 'numeric', 'min:0', 'max:'.$evaluation->bareme],
            'notes.*.observation' => ['nullable', 'string', 'max:1000'],
            'notes.*.motif' => ['nullable', 'string', 'max:1000'],
        ]);
        $rosterIds = $this->roster((int) $evaluation->classe_id, (int) $evaluation->annee_scolaire_id)
            ->pluck('eleve_id')->map(fn ($id): int => (int) $id)->all();

        DB::transaction(function () use ($data, $evaluation, $user, $rosterIds): void {
            foreach ($data['notes'] as $item) {
                abort_unless(in_array((int) $item['eleve_id'], $rosterIds, true), 422, 'Un élève ne fait pas partie de cette classe pour cette année scolaire.');
                $this->assertBulletinUnlocked(
                    (int) $item['eleve_id'],
                    (int) $evaluation->annee_scolaire_id,
                    $evaluation->periode,
                );

                $note = Note::query()->firstOrNew([
                    'evaluation_id' => $evaluation->id,
                    'eleve_id' => $item['eleve_id'],
                ]);
                if ($note->exists && (float) $note->valeur !== (float) $item['valeur']) {
                    abort_if(trim((string) ($item['motif'] ?? '')) === '', 422, 'Le motif est obligatoire lors de la modification d’une note.');
                    HistoriqueNote::query()->create([
                        'note_id' => $note->id,
                        'valeur_ancienne' => $note->valeur,
                        'valeur_nouvelle' => $item['valeur'],
                        'motif' => trim($item['motif']),
                        'modifie_par_id' => $user->id,
                    ]);
                }

                $note->fill([
                    'valeur' => $item['valeur'],
                    'observation' => $item['observation'] ?? null,
                    'saisi_par_id' => $user->id,
                ]);
                if (! $note->exists || $note->isDirty(['valeur', 'observation'])) {
                    $note->statut = 'en_attente';
                    $note->valide_par_id = null;
                    $note->valide_le = null;
                }
                $note->save();
            }
        });

        return response()->json(['success' => true, 'message' => 'Notes enregistrées.']);
    }

    public function validateNotes(Request $request, int $evaluationId, NotificationFamilleService $notifications): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, ['note.management', 'note.valider']), 403);
        $evaluation = Evaluation::query()->with('matiere:id,libelle')->findOrFail($evaluationId);
        $this->assertTeachingContext(
            $user,
            (int) $evaluation->annee_scolaire_id,
            (int) $evaluation->classe_id,
            (int) $evaluation->matiere_id,
        );
        $data = $request->validate([
            'eleve_ids' => ['sometimes', 'array', 'min:1', 'max:250'],
            'eleve_ids.*' => ['required', 'integer', 'distinct', 'exists:eleves,id'],
        ]);
        $selectedIds = array_map('intval', $data['eleve_ids'] ?? []);

        $notes = DB::transaction(function () use ($evaluation, $selectedIds, $user) {
            $query = Note::query()
                ->where('evaluation_id', $evaluation->id)
                ->where('statut', 'en_attente')
                ->when($selectedIds !== [], fn (Builder $builder) => $builder->whereIn('eleve_id', $selectedIds))
                ->lockForUpdate();
            $pending = $query->get();
            if ($selectedIds !== []) {
                abort_if(
                    $pending->pluck('eleve_id')->map(fn ($id): int => (int) $id)->sort()->values()->all() !== collect($selectedIds)->sort()->values()->all(),
                    422,
                    'Certaines notes sont déjà validées ou ne sont pas associées à cette évaluation.',
                );
            }
            abort_if($pending->isEmpty(), 422, 'Aucune note en attente de validation.');

            $pending->each(function (Note $note) use ($user): void {
                $note->update([
                    'statut' => 'valide',
                    'valide_par_id' => $user->id,
                    'valide_le' => now(),
                ]);
            });

            return $pending->load('eleve');
        });

        foreach ($notes as $note) {
            $student = $note->eleve;
            if (! $student) {
                continue;
            }
            $notifications->notify(
                $student,
                'note',
                'Note validée',
                sprintf(
                    'La note de %s %s en %s (%s) a été validée : %s/%s.',
                    $student->prenom,
                    $student->nom,
                    $evaluation->matiere?->libelle ?? 'matière',
                    $evaluation->periode,
                    $note->valeur,
                    $evaluation->bareme,
                ),
                ['database', 'mail'],
                sender: $user,
            );
        }

        return response()->json([
            'success' => true,
            'message' => $notes->count().' note(s) validée(s).',
            'data' => ['nombre' => $notes->count()],
        ]);
    }

    public function attendanceRoster(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, [
            'absence.management', 'absence.saisir', 'absence.consulter',
            'retard.management', 'retard.consulter',
        ]), 403);
        $data = $request->validate([
            'emploi_du_temps_id' => ['required', 'integer', 'exists:emplois_du_temps,id'],
            'date' => ['required', 'date'],
        ]);
        $schedule = EmploiDuTemps::query()->findOrFail($data['emploi_du_temps_id']);
        $this->assertScheduleAccess($user, $schedule);
        $this->assertScheduleDate($schedule, $data['date']);

        $students = $this->roster((int) $schedule->classe_id, (int) $schedule->annee_scolaire_id)
            ->with(['eleve:id,matricule,nom,prenom'])
            ->get()
            ->map(function (Inscription $inscription) use ($schedule, $data): array {
                $presence = Presence::query()
                    ->where('emploi_du_temps_id', $schedule->id)
                    ->where('eleve_id', $inscription->eleve_id)
                    ->whereDate('date', $data['date'])
                    ->first();

                return [
                    'eleve_id' => $inscription->eleve_id,
                    'matricule' => $inscription->eleve->matricule,
                    'nom' => $inscription->eleve->nom,
                    'prenom' => $inscription->eleve->prenom,
                    'statut' => $presence?->statut ?? 'present',
                    'minutes_retard' => $presence?->minutes_retard,
                    'motif' => $presence?->motif,
                    'heure' => $presence?->heure,
                    'justification' => $presence?->justification,
                    'observation' => $presence?->observation,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => [
                'emploi_du_temps' => $schedule->load(['classe:id,nom', 'matiere:id,libelle']),
                'eleves' => $students,
            ],
        ]);
    }

    public function storeAttendance(Request $request, NotificationFamilleService $notifications): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, [
            'absence.management', 'absence.saisir', 'retard.management',
        ]), 403);
        $data = $request->validate([
            'emploi_du_temps_id' => ['required', 'integer', 'exists:emplois_du_temps,id'],
            'date' => ['required', 'date'],
            'presences' => ['required', 'array', 'min:1', 'max:250'],
            'presences.*.eleve_id' => ['required', 'integer', 'distinct', 'exists:eleves,id'],
            'presences.*.statut' => ['required', Rule::in(self::PRESENCE_STATUSES)],
            'presences.*.minutes_retard' => ['nullable', 'integer', 'min:1', 'max:600'],
            'presences.*.motif' => ['nullable', 'string', 'max:1000'],
            'presences.*.heure' => ['nullable', 'date_format:H:i'],
            'presences.*.justification' => ['nullable', 'string', 'max:2000'],
            'presences.*.observation' => ['nullable', 'string', 'max:2000'],
        ]);
        $schedule = EmploiDuTemps::query()->findOrFail($data['emploi_du_temps_id']);
        $this->assertScheduleAccess($user, $schedule);
        $this->assertScheduleDate($schedule, $data['date']);
        $rosterIds = $this->roster((int) $schedule->classe_id, (int) $schedule->annee_scolaire_id)
            ->pluck('eleve_id')->map(fn ($id): int => (int) $id)->all();

        $attendanceNotifications = [];
        DB::transaction(function () use ($data, $schedule, $user, $rosterIds, &$attendanceNotifications): void {
            foreach ($data['presences'] as $item) {
                abort_unless(in_array((int) $item['eleve_id'], $rosterIds, true), 422, 'Un élève ne fait pas partie de cette classe pour cette année scolaire.');
                $this->assertBulletinUnlockedForDate((int) $item['eleve_id'], $data['date']);
                abort_if(
                    $item['statut'] === 'retard' && empty($item['minutes_retard']),
                    422,
                    'La durée du retard est obligatoire.',
                );

                $presence = Presence::query()
                    ->where('emploi_du_temps_id', $schedule->id)
                    ->where('eleve_id', $item['eleve_id'])
                    ->whereDate('date', $data['date'])
                    ->first();
                $presence ??= new Presence([
                    'emploi_du_temps_id' => $schedule->id,
                    'eleve_id' => $item['eleve_id'],
                    'date' => $data['date'],
                ]);
                $wasSameEvent = $presence->exists
                    && $presence->statut === $item['statut']
                    && (
                        in_array($item['statut'], ['absent_justifie', 'absent_non_justifie'], true)
                        || ($item['statut'] === 'retard'
                            && (int) $presence->minutes_retard === (int) ($item['minutes_retard'] ?? 0)
                            && ($presence->heure ? substr((string) $presence->heure, 0, 5) : null) === ($item['heure'] ?? null))
                    );
                $presence->fill([
                    'annee_scolaire_id' => $schedule->annee_scolaire_id,
                    'classe_id' => $schedule->classe_id,
                    'matiere_id' => $schedule->matiere_id,
                    'date' => $data['date'],
                    'statut' => $item['statut'],
                    'minutes_retard' => $item['statut'] === 'retard' ? ($item['minutes_retard'] ?? null) : null,
                    'motif' => $item['motif'] ?? null,
                    'heure' => $item['statut'] === 'retard' ? ($item['heure'] ?? null) : null,
                    'justification' => $item['justification'] ?? null,
                    'observation' => $item['observation'] ?? null,
                    'saisi_par_id' => $user->id,
                ])->save();

                if (! $wasSameEvent && in_array($item['statut'], ['absent_justifie', 'absent_non_justifie', 'retard'], true)) {
                    $attendanceNotifications[] = [
                        'eleve_id' => (int) $item['eleve_id'],
                        'statut' => $item['statut'],
                        'minutes_retard' => $item['minutes_retard'] ?? null,
                        'heure' => $item['heure'] ?? null,
                    ];
                }
            }
        });

        if ($attendanceNotifications !== []) {
            $students = Eleve::query()
                ->with(['parents.user', 'user'])
                ->whereIn('id', collect($attendanceNotifications)->pluck('eleve_id')->unique())
                ->get()
                ->keyBy('id');
            $schedule->loadMissing(['classe:id,nom', 'matiere:id,libelle']);

            foreach ($attendanceNotifications as $event) {
                $student = $students->get($event['eleve_id']);
                if (! $student) {
                    continue;
                }

                $isTardy = $event['statut'] === 'retard';
                $status = match ($event['statut']) {
                    'absent_justifie' => 'justifiée',
                    'absent_non_justifie' => 'non justifiée',
                    default => 'en retard',
                };
                $message = $isTardy
                    ? sprintf(
                        '%s %s a été enregistré en retard (%s minute(s)%s) le %s pour le cours de %s.',
                        $student->prenom,
                        $student->nom,
                        $event['minutes_retard'],
                        $event['heure'] ? ' à '.$event['heure'] : '',
                        Carbon::parse($data['date'])->format('d/m/Y'),
                        $schedule->matiere?->libelle ?? 'cours',
                    )
                    : sprintf(
                        'Une absence %s a été enregistrée pour %s %s le %s (%s, %s).',
                        $status,
                        $student->prenom,
                        $student->nom,
                        Carbon::parse($data['date'])->format('d/m/Y'),
                        $schedule->classe?->nom ?? 'classe inconnue',
                        $schedule->matiere?->libelle ?? 'cours',
                    );
                $notifications->notify(
                    $student,
                    $isTardy ? 'retard' : 'absence',
                    $isTardy ? 'Retard signalé' : 'Absence signalée',
                    $message,
                    ['database', 'mail'],
                    sender: $user,
                );
            }
        }

        return response()->json(['success' => true, 'message' => 'Appel enregistré.']);
    }

    public function bulletins(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, [
            'bulletin.management', 'bulletin.consulter', 'bulletin.generer',
        ]), 403);
        $filters = $request->validate([
            'annee_scolaire_id' => ['nullable', 'integer', 'exists:annees_scolaires,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
            'periode' => ['nullable', 'string', 'max:80'],
        ]);

        $query = Bulletin::query()->with(['eleve:id,matricule,nom,prenom', 'classe:id,nom', 'anneeScolaire:id,libelle']);
        foreach (['annee_scolaire_id', 'classe_id', 'periode'] as $filter) {
            if (isset($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }
        if ($this->isTeacher($user)) {
            $classIds = EmploiDuTemps::query()->where('enseignant_id', $user->id)->where('actif', true)->pluck('classe_id');
            $query->whereIn('classe_id', $classIds);
        }

        return response()->json(['success' => true, 'data' => $query->orderBy('classe_id')->orderBy('rang')->get()]);
    }

    public function generateBulletins(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, ['bulletin.management', 'bulletin.generer']), 403);
        $data = $request->validate([
            'annee_scolaire_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'periode' => ['required', 'string', 'max:80'],
            'date_debut' => ['required', 'date'],
            'date_fin' => ['required', 'date', 'after_or_equal:date_debut'],
        ]);
        $class = Classe::query()->findOrFail($data['classe_id']);
        abort_if(
            (int) $class->annee_scolaire_id !== (int) $data['annee_scolaire_id'],
            422,
            'La classe sélectionnée ne correspond pas à cette année scolaire.',
        );
        $this->assertClassAccess($user, $class);

        $created = DB::transaction(function () use ($data, $class, $user): int {
            $students = $this->roster((int) $class->id, (int) $class->annee_scolaire_id)
                ->with('eleve:id,matricule,nom,prenom')
                ->get();
            abort_if($students->isEmpty(), 422, 'Aucun élève inscrit dans cette classe.');

            $evaluations = Evaluation::query()
                ->where('classe_id', $class->id)
                ->where('annee_scolaire_id', $class->annee_scolaire_id)
                ->where('periode', $data['periode'])
                ->whereBetween('date_evaluation', [$data['date_debut'], $data['date_fin']])
                ->with([
                    'matiere:id,libelle,coefficient',
                    'notes' => fn (HasMany $query) => $query->where('statut', 'valide'),
                ])
                ->get();
            $presenceRows = Presence::query()
                ->where('classe_id', $class->id)
                ->where('annee_scolaire_id', $class->annee_scolaire_id)
                ->whereBetween('date', [$data['date_debut'], $data['date_fin']])
                ->get()
                ->groupBy('eleve_id');

            $records = $students->map(function (Inscription $inscription) use ($evaluations, $presenceRows): array {
                $studentId = (int) $inscription->eleve_id;
                $subjectResults = $evaluations
                    ->groupBy('matiere_id')
                    ->map(function ($subjectEvaluations) use ($studentId): ?array {
                        $graded = $subjectEvaluations->map(function (Evaluation $evaluation) use ($studentId): ?array {
                            $note = $evaluation->notes->firstWhere('eleve_id', $studentId);
                            if (! $note) {
                                return null;
                            }

                            return [
                                'id' => $evaluation->id,
                                'libelle' => $evaluation->libelle,
                                'type' => $evaluation->type,
                                'date' => $evaluation->date_evaluation?->format('Y-m-d'),
                                'valeur' => (float) $note->valeur,
                                'bareme' => (float) $evaluation->bareme,
                                'sur_20' => round(((float) $note->valeur / (float) $evaluation->bareme) * 20, 2),
                                'coefficient' => (float) $evaluation->coefficient,
                                'observation' => $note->observation,
                            ];
                        })->filter()->values();

                        if ($graded->isEmpty()) {
                            return null;
                        }
                        $coefficientTotal = $graded->sum('coefficient');
                        $average = $coefficientTotal > 0
                            ? round($graded->sum(fn (array $grade): float => $grade['sur_20'] * $grade['coefficient']) / $coefficientTotal, 2)
                            : null;
                        $subject = $subjectEvaluations->first()->matiere;

                        return [
                            'matiere_id' => $subject->id,
                            'matiere' => $subject->libelle,
                            'coefficient' => (float) $subject->coefficient,
                            'moyenne' => $average,
                            'evaluations' => $graded->all(),
                        ];
                    })->filter()->values();

                $subjectCoefficientTotal = $subjectResults->sum('coefficient');
                $average = $subjectCoefficientTotal > 0
                    ? round($subjectResults->sum(fn (array $subject): float => $subject['moyenne'] * $subject['coefficient']) / $subjectCoefficientTotal, 2)
                    : null;
                $attendance = $presenceRows->get($studentId, collect());

                return [
                    'eleve' => $inscription->eleve,
                    'moyenne_generale' => $average,
                    'donnees' => [
                        'matieres' => $subjectResults->all(),
                        'assiduite' => [
                            'absences_justifiees' => $attendance->where('statut', 'absent_justifie')->count(),
                            'absences_non_justifiees' => $attendance->where('statut', 'absent_non_justifie')->count(),
                            'retards' => $attendance->where('statut', 'retard')->count(),
                        ],
                    ],
                ];
            });

            $ranked = $records->filter(fn (array $record): bool => $record['moyenne_generale'] !== null)
                ->sortByDesc('moyenne_generale')->values();
            $ranks = [];
            $lastAverage = null;
            $rank = 0;
            foreach ($ranked as $index => $record) {
                if ($lastAverage === null || $record['moyenne_generale'] !== $lastAverage) {
                    $rank = $index + 1;
                    $lastAverage = $record['moyenne_generale'];
                }
                $ranks[$record['eleve']->id] = $rank;
            }

            foreach ($records as $record) {
                $studentId = (int) $record['eleve']->id;
                $bulletin = Bulletin::query()
                    ->where('annee_scolaire_id', $class->annee_scolaire_id)
                    ->where('eleve_id', $studentId)
                    ->where('periode', $data['periode'])
                    ->lockForUpdate()
                    ->first();
                abort_if($bulletin?->statut === 'valide', 409, 'Un bulletin validé ne peut pas être régénéré.');

                $attributes = [
                    'classe_id' => $class->id,
                    'date_debut' => $data['date_debut'],
                    'date_fin' => $data['date_fin'],
                    'moyenne_generale' => $record['moyenne_generale'],
                    'rang' => $ranks[$studentId] ?? null,
                    'donnees' => $record['donnees'],
                    'statut' => 'brouillon',
                    'cree_par_id' => $user->id,
                ];
                if ($bulletin) {
                    $bulletin->update($attributes);
                } else {
                    Bulletin::query()->create($attributes + [
                        'annee_scolaire_id' => $class->annee_scolaire_id,
                        'eleve_id' => $studentId,
                        'periode' => $data['periode'],
                    ]);
                }
            }

            return $records->count();
        });

        return response()->json([
            'success' => true,
            'message' => "{$created} bulletin(s) généré(s) en brouillon.",
            'data' => Bulletin::query()
                ->with(['eleve:id,matricule,nom,prenom', 'classe:id,nom'])
                ->where('classe_id', $class->id)
                ->where('annee_scolaire_id', $class->annee_scolaire_id)
                ->where('periode', $data['periode'])
                ->orderBy('rang')
                ->get(),
        ]);
    }

    public function updateBulletin(Request $request, int $bulletinId, NotificationFamilleService $notifications): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, ['bulletin.management', 'bulletin.valider']), 403);
        $bulletin = Bulletin::query()->findOrFail($bulletinId);
        $this->assertClassAccess($user, $bulletin->classe()->firstOrFail());
        abort_if($bulletin->statut === 'valide', 409, 'Un bulletin validé ne peut plus être modifié.');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['admis', 'redouble', 'passage_conditionnel', 'a_suivre'])],
            'appreciation' => ['nullable', 'string', 'max:2000'],
            'valider' => ['sometimes', 'boolean'],
        ]);
        abort_if(
            ($data['valider'] ?? false) && ! $this->hasAnyPermission($user, ['bulletin.management', 'bulletin.valider']),
            403,
        );
        abort_if(
            ($data['valider'] ?? false) && $bulletin->moyenne_generale === null,
            422,
            'Un bulletin sans moyenne ne peut pas être validé.',
        );

        $bulletin->decision = $data['decision'];
        if (array_key_exists('appreciation', $data)) {
            $bulletin->appreciation = $data['appreciation'];
        }
        if ($data['valider'] ?? false) {
            $bulletin->statut = 'valide';
            $bulletin->valide_par_id = $user->id;
            $bulletin->valide_le = now();
        }
        $bulletin->save();
        if (($data['valider'] ?? false) && $bulletin->eleve) {
            $notifications->notify(
                $bulletin->eleve,
                'bulletin',
                'Bulletin validé',
                sprintf(
                    'Le bulletin de %s %s pour %s a été validé. Moyenne générale : %s/20.',
                    $bulletin->eleve->prenom,
                    $bulletin->eleve->nom,
                    $bulletin->periode,
                    $bulletin->moyenne_generale,
                ),
                ['database', 'mail'],
                sender: $user,
            );
        }

        return response()->json([
            'success' => true,
            'message' => $bulletin->statut === 'valide' ? 'Bulletin validé et verrouillé.' : 'Décision enregistrée.',
            'data' => $bulletin->load(['eleve:id,matricule,nom,prenom', 'classe:id,nom']),
        ]);
    }

    private function roster(int $classId, int $schoolYearId): Builder
    {
        return Inscription::query()
            ->where('classe_id', $classId)
            ->where('annee_scolaire_id', $schoolYearId)
            ->whereIn('statut', self::INSCRIPTION_STATUSES);
    }

    private function assertTeachingContext(User $user, int $yearId, int $classId, int $subjectId): void
    {
        if (! $this->isTeacher($user)) {
            return;
        }
        abort_unless(
            EmploiDuTemps::query()
                ->where('enseignant_id', $user->id)
                ->where('annee_scolaire_id', $yearId)
                ->where('classe_id', $classId)
                ->where('matiere_id', $subjectId)
                ->where('actif', true)
                ->exists(),
            403,
            'Vous n’êtes pas affecté à cette classe et à cette matière.',
        );
    }

    private function assertScheduleAccess(User $user, EmploiDuTemps $schedule): void
    {
        abort_unless($schedule->actif, 422, 'Cet emploi du temps est inactif.');
        if ($this->isTeacher($user)) {
            abort_unless((int) $schedule->enseignant_id === (int) $user->id, 403);
        }
    }

    private function assertScheduleDate(EmploiDuTemps $schedule, string $date): void
    {
        $days = [
            1 => 'lundi',
            2 => 'mardi',
            3 => 'mercredi',
            4 => 'jeudi',
            5 => 'vendredi',
            6 => 'samedi',
            7 => 'dimanche',
        ];
        abort_if(
            $schedule->jour_semaine !== $days[Carbon::parse($date)->dayOfWeekIso],
            422,
            'La date ne correspond pas au jour de ce cours.',
        );
    }

    private function assertClassAccess(User $user, Classe $class): void
    {
        if ($this->isTeacher($user)) {
            abort_unless(
                EmploiDuTemps::query()
                    ->where('enseignant_id', $user->id)
                    ->where('classe_id', $class->id)
                    ->where('annee_scolaire_id', $class->annee_scolaire_id)
                    ->where('actif', true)
                    ->exists(),
                403,
                'Vous n’êtes pas affecté à cette classe.',
            );
        }
    }

    private function restrictToTeacherSchedules(Builder $query, User $user): void
    {
        $schedules = EmploiDuTemps::query()
            ->where('enseignant_id', $user->id)
            ->where('actif', true)
            ->get(['annee_scolaire_id', 'classe_id', 'matiere_id']);
        if ($schedules->isEmpty()) {
            $query->whereRaw('1 = 0');

            return;
        }
        $query->where(function (Builder $allowed) use ($schedules): void {
            foreach ($schedules as $schedule) {
                $allowed->orWhere(function (Builder $context) use ($schedule): void {
                    $context->where('annee_scolaire_id', $schedule->annee_scolaire_id)
                        ->where('classe_id', $schedule->classe_id)
                        ->where('matiere_id', $schedule->matiere_id);
                });
            }
        });
    }

    private function assertBulletinUnlocked(int $studentId, int $yearId, string $period): void
    {
        abort_if(
            Bulletin::query()
                ->where('eleve_id', $studentId)
                ->where('annee_scolaire_id', $yearId)
                ->where('periode', $period)
                ->where('statut', 'valide')
                ->exists(),
            409,
            'Le bulletin de cette période est validé; les notes sont verrouillées.',
        );
    }

    private function assertBulletinUnlockedForDate(int $studentId, string $date): void
    {
        abort_if(
            Bulletin::query()
                ->where('eleve_id', $studentId)
                ->where('statut', 'valide')
                ->whereDate('date_debut', '<=', $date)
                ->whereDate('date_fin', '>=', $date)
                ->exists(),
            409,
            'Un bulletin validé couvre cette date; l’appel ne peut plus être modifié.',
        );
    }

    private function isTeacher(User $user): bool
    {
        $user->loadMissing('role');

        return $user->role?->code === 'enseignant';
    }

    private function hasAnyPermission(User $user, array $permissions): bool
    {
        $user->loadMissing('role');
        if (in_array($user->role?->code, ['parent', 'eleve'], true)) {
            return false;
        }

        return $user->role?->permissions()->whereIn('code', $permissions)->exists() ?? false;
    }
}
