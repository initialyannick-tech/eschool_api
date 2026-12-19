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
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\EvenementDisciplinaire;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Services\InscriptionService;
use Modules\Pedagogie\Services\NotificationFamilleService;

/**
 * Suivi disciplinaire (§6.10) : incidents, observations, sanctions, convocations et décisions.
 */
class DisciplineController
{
    use ChecksPermissions;

    /** Permission requise pour créer chaque type d'événement. */
    private const TYPE_PERMISSIONS = [
        'incident' => ['discipline.management', 'incident.management'],
        'observation' => ['discipline.management', 'observation.management', 'incident.management'],
        'sanction' => ['discipline.management', 'sanction.management', 'avertissement.management'],
        'convocation' => ['discipline.management', 'convocation.management'],
        'decision' => ['discipline.management', 'sanction.management'],
    ];

    private const CONSULTER = [
        'discipline.management', 'incident.management', 'observation.management', 'avertissement.management',
        'sanction.management', 'convocation.management',
    ];

    public function __construct(private readonly NotificationFamilleService $notifications) {}

    public function references(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::CONSULTER);

        return response()->json([
            'success' => true,
            'data' => [
                'types' => collect(EvenementDisciplinaire::TYPES)->map(fn ($libelle, $code) => ['code' => $code, 'libelle' => $libelle])->values(),
                'sanctions' => collect(EvenementDisciplinaire::SANCTIONS)->map(fn ($libelle, $code) => ['code' => $code, 'libelle' => $libelle])->values(),
                'gravites' => EvenementDisciplinaire::GRAVITES,
                'types_autorises' => collect(self::TYPE_PERMISSIONS)->filter(fn (array $codes) => $this->hasAnyPermission($request->user(), $codes))->keys()->values(),
                'annees_scolaires' => AnneeScolaire::query()->orderByDesc('annee_debut')->get(['id', 'libelle', 'active']),
                'classes' => Classe::query()->where('actif', true)->orderBy('nom')->get(['id', 'nom', 'annee_scolaire_id']),
                'eleves' => Eleve::query()->orderBy('nom')->orderBy('prenom')->get(['id', 'matricule', 'nom', 'prenom']),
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
            'eleve_id' => ['nullable', 'integer'],
            'classe_id' => ['nullable', 'integer'],
            'annee_scolaire_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(array_keys(EvenementDisciplinaire::TYPES))],
            'statut' => ['nullable', Rule::in(['ouvert', 'clos'])],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date'],
        ]);

        $base = EvenementDisciplinaire::query()
            ->when($restricted !== null, fn (Builder $query) => $query->whereIn('eleve_id', $restricted))
            ->when($filters['eleve_id'] ?? null, fn (Builder $query, int $id) => $query->where('eleve_id', $id))
            ->when($filters['classe_id'] ?? null, fn (Builder $query, int $id) => $query->where('classe_id', $id))
            ->when($filters['annee_scolaire_id'] ?? null, fn (Builder $query, int $id) => $query->where('annee_scolaire_id', $id))
            ->when($filters['date_debut'] ?? null, fn (Builder $query, string $date) => $query->whereDate('date_evenement', '>=', $date))
            ->when($filters['date_fin'] ?? null, fn (Builder $query, string $date) => $query->whereDate('date_evenement', '<=', $date));
        $compteurs = (clone $base)->select('type', DB::raw('COUNT(*) as total'))->groupBy('type')->pluck('total', 'type');

        $events = (clone $base)
            ->with(['eleve:id,matricule,nom,prenom,statut', 'classe:id,nom', 'auteur:id,nom,prenom'])
            ->when($filters['type'] ?? null, fn (Builder $query, string $type) => $query->where('type', $type))
            ->when($filters['statut'] ?? null, fn (Builder $query, string $statut) => $query->where('statut', $statut))
            ->orderByDesc('date_evenement')
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $events->getCollection()->map(fn (EvenementDisciplinaire $event): array => $this->data($event)),
            'compteurs' => collect(EvenementDisciplinaire::TYPES)->mapWithKeys(fn ($libelle, string $type): array => [$type => (int) ($compteurs[$type] ?? 0)]),
            'meta' => ['current_page' => $events->currentPage(), 'last_page' => $events->lastPage(), 'total' => $events->total()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $this->validated($request);
        $this->authorizeAny($user, self::TYPE_PERMISSIONS[$data['type']]);
        $eleve = Eleve::query()->findOrFail($data['eleve_id']);
        $inscription = $this->currentEnrollment($eleve, $data['date_evenement']);

        $event = DB::transaction(function () use ($data, $user, $eleve, $inscription): EvenementDisciplinaire {
            $event = EvenementDisciplinaire::query()->create($data + [
                'annee_scolaire_id' => $inscription?->annee_scolaire_id,
                'classe_id' => $inscription?->classe_id,
                'signale_par_id' => $user->id,
                'statut' => in_array($data['type'], ['observation', 'decision'], true) ? 'clos' : 'ouvert',
            ]);
            $this->applySanction($event, $eleve);

            return $event;
        });

        if ($data['notifier_parent'] ?? in_array($data['type'], ['sanction', 'convocation', 'decision'], true)) {
            $this->notifyFamily($event, $eleve, $user);
        }
        AuditLogger::log('creation', 'Discipline', EvenementDisciplinaire::TYPES[$event->type].' : '.$event->titre, $event, [], ['type' => $event->type, 'sanction' => $event->sanction], $eleve->matricule);

        return response()->json(['success' => true, 'message' => EvenementDisciplinaire::TYPES[$event->type].' enregistré(e).', 'data' => $this->data($event->fresh())], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $event = EvenementDisciplinaire::query()->findOrFail($id);
        $this->authorizeAny($user, self::TYPE_PERMISSIONS[$event->type]);
        abort_if($event->statut === 'clos' && $event->type !== 'observation', 409, 'Un événement clos ne peut plus être modifié.');
        $data = $this->validated($request, $event);
        $event->update(collect($data)->except(['eleve_id', 'type', 'notifier_parent'])->all());
        AuditLogger::logChanges('Discipline', $event, 'Événement disciplinaire modifié', $event->eleve?->matricule);

        return response()->json(['success' => true, 'message' => 'Événement mis à jour.', 'data' => $this->data($event->fresh())]);
    }

    /**
     * Clôture un événement avec sa décision ; lève la suspension éventuelle de l'élève.
     */
    public function close(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $event = EvenementDisciplinaire::query()->with('eleve')->findOrFail($id);
        $this->authorizeAny($user, self::TYPE_PERMISSIONS[$event->type]);
        abort_if($event->statut === 'clos', 409, 'Cet événement est déjà clos.');
        $data = $request->validate(['decision' => ['nullable', 'string', 'max:5000']]);

        DB::transaction(function () use ($event, $data, $user): void {
            $event->update([
                'statut' => 'clos',
                'decision' => $data['decision'] ?? $event->decision,
                'cloture_par_id' => $user->id,
                'cloture_le' => now(),
            ]);
            if ($event->sanction === 'suspendu' && $event->eleve?->statut === 'suspendu') {
                $event->eleve->update(['statut' => 'inscrit']);
            }
        });
        AuditLogger::log('validation', 'Discipline', 'Événement disciplinaire clos', $event, ['statut' => 'ouvert'], ['statut' => 'clos', 'decision' => $event->decision], $event->eleve?->matricule);

        return response()->json(['success' => true, 'message' => 'Événement clos.', 'data' => $this->data($event->fresh())]);
    }

    public function notify(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $event = EvenementDisciplinaire::query()->with('eleve')->findOrFail($id);
        $this->authorizeAny($user, self::TYPE_PERMISSIONS[$event->type]);
        $count = $this->notifyFamily($event, $event->eleve, $user);
        abort_if($count === 0, 422, 'Aucun responsable de cet élève ne dispose d’un compte pour être notifié.');

        return response()->json(['success' => true, 'message' => "{$count} responsable(s) notifié(s)."]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?EvenementDisciplinaire $event = null): array
    {
        $data = $request->validate([
            'eleve_id' => [$event ? 'sometimes' : 'required', 'integer', 'exists:eleves,id'],
            'type' => [$event ? 'sometimes' : 'required', Rule::in(array_keys(EvenementDisciplinaire::TYPES))],
            'date_evenement' => ['required', 'date', 'before_or_equal:today'],
            'titre' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'gravite' => ['nullable', Rule::in(EvenementDisciplinaire::GRAVITES)],
            'sanction' => ['nullable', Rule::in(array_keys(EvenementDisciplinaire::SANCTIONS))],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
            'date_convocation' => ['nullable', 'date'],
            'lieu' => ['nullable', 'string', 'max:180'],
            'decision' => ['nullable', 'string', 'max:5000'],
            'notifier_parent' => ['sometimes', 'boolean'],
        ]);
        $type = $data['type'] ?? $event?->type;
        abort_if($type === 'sanction' && empty($data['sanction']), 422, 'Précisez la sanction prononcée.');
        abort_if($type === 'convocation' && empty($data['date_convocation']), 422, 'La date de convocation est obligatoire.');
        abort_if(
            in_array($data['sanction'] ?? null, ['suspendu', 'mise_a_pied'], true) && (empty($data['date_debut']) || empty($data['date_fin'])),
            422,
            'Les dates de début et de fin sont obligatoires pour une suspension ou une mise à pied.',
        );

        return $data;
    }

    private function applySanction(EvenementDisciplinaire $event, Eleve $eleve): void
    {
        if ($event->type !== 'sanction') {
            return;
        }
        if ($event->sanction === 'exclu') {
            $eleve->update(['statut' => 'exclu']);
        } elseif ($event->sanction === 'suspendu' && (! $event->date_fin || $event->date_fin->isFuture() || $event->date_fin->isToday())) {
            $eleve->update(['statut' => 'suspendu']);
        }
    }

    private function notifyFamily(EvenementDisciplinaire $event, Eleve $eleve, User $sender): int
    {
        $nom = trim($eleve->prenom.' '.$eleve->nom);
        $message = match ($event->type) {
            'convocation' => "Vous êtes convoqué(e) le {$event->date_convocation?->format('d/m/Y à H:i')}".($event->lieu ? " ({$event->lieu})" : '')." au sujet de {$nom} : {$event->titre}.",
            'sanction' => "{$nom} fait l’objet d’une sanction (".(EvenementDisciplinaire::SANCTIONS[$event->sanction] ?? $event->sanction).") : {$event->titre}."
                .($event->date_debut ? " Du {$event->date_debut->format('d/m/Y')} au {$event->date_fin?->format('d/m/Y')}." : ''),
            default => EvenementDisciplinaire::TYPES[$event->type]." concernant {$nom} : {$event->titre}.",
        };
        $count = $this->notifications->notify($eleve, 'discipline', EvenementDisciplinaire::TYPES[$event->type].' — '.$nom, $message, ['database', 'mail'], false, $sender);
        if ($count > 0) {
            $event->update(['parent_notifie' => true]);
        }

        return $count;
    }

    private function currentEnrollment(Eleve $eleve, string $date): ?Inscription
    {
        return Inscription::query()
            ->where('eleve_id', $eleve->id)
            ->whereIn('statut', InscriptionService::STATUTS_ACTIFS)
            ->whereHas('anneeScolaire', fn (Builder $query) => $query->where('active', true))
            ->first()
            ?? Inscription::query()->where('eleve_id', $eleve->id)->latest('date_inscription')->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function data(EvenementDisciplinaire $event): array
    {
        $event->loadMissing(['eleve:id,matricule,nom,prenom,statut', 'classe:id,nom', 'auteur:id,nom,prenom']);

        return [
            'id' => $event->id,
            'type' => $event->type,
            'type_libelle' => EvenementDisciplinaire::TYPES[$event->type] ?? $event->type,
            'eleve' => $event->eleve ? [
                'id' => $event->eleve->id,
                'matricule' => $event->eleve->matricule,
                'nom' => trim($event->eleve->prenom.' '.$event->eleve->nom),
                'statut' => $event->eleve->statut,
            ] : null,
            'classe' => $event->classe?->nom,
            'date_evenement' => $event->date_evenement?->format('Y-m-d'),
            'titre' => $event->titre,
            'description' => $event->description,
            'gravite' => $event->gravite,
            'sanction' => $event->sanction,
            'sanction_libelle' => $event->sanction ? (EvenementDisciplinaire::SANCTIONS[$event->sanction] ?? $event->sanction) : null,
            'date_debut' => $event->date_debut?->format('Y-m-d'),
            'date_fin' => $event->date_fin?->format('Y-m-d'),
            'date_convocation' => $event->date_convocation?->format('Y-m-d H:i'),
            'lieu' => $event->lieu,
            'decision' => $event->decision,
            'statut' => $event->statut,
            'parent_notifie' => $event->parent_notifie,
            'auteur' => $event->auteur ? trim($event->auteur->prenom.' '.$event->auteur->nom) : null,
        ];
    }
}
