<?php

namespace Modules\Orientation\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\AuditLogger;
use Modules\Orientation\Models\Orientation;
use Modules\Orientation\Models\Reorientation;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Services\NotificationFamilleService;

/**
 * Réorientations (§11.4) : l'historique de l'orientation initiale est conservé.
 */
class ReorientationController
{
    use ChecksPermissions;

    private const GERER = ['reorientation.management', 'orientation.management'];

    public function __construct(private readonly NotificationFamilleService $notifications) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), [...self::GERER, 'orientation.valider']);
        $items = Reorientation::query()
            ->with(['eleve:id,matricule,nom,prenom', 'responsable:id,nom,prenom'])
            ->when($request->string('decision')->toString(), fn (Builder $query, string $decision) => $query->where('decision', $decision))
            ->when($request->integer('eleve_id'), fn (Builder $query, int $id) => $query->where('eleve_id', $id))
            ->latest('date_reorientation')
            ->get();

        return response()->json(['success' => true, 'data' => $items->map(fn (Reorientation $item): array => $this->data($item))]);
    }

    /**
     * Orientation actuelle d'un élève, proposée comme orientation initiale.
     */
    public function current(Request $request, int $eleveId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        Eleve::query()->findOrFail($eleveId);
        $derniereReorientation = Reorientation::query()->where('eleve_id', $eleveId)->where('decision', 'acceptee')->latest('date_reorientation')->first();
        $orientation = Orientation::query()->where('eleve_id', $eleveId)->where('statut', 'decidee')->latest('decide_le')->first();

        return response()->json([
            'success' => true,
            'data' => [
                'orientation_id' => $orientation?->id,
                'orientation_actuelle' => $derniereReorientation?->nouvelle_orientation ?? $orientation?->decision_finale,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::GERER);
        $data = $request->validate([
            'eleve_id' => ['required', 'integer', 'exists:eleves,id'],
            'orientation_id' => ['nullable', 'integer', 'exists:orientations,id'],
            'orientation_initiale' => ['required', 'string', 'max:180'],
            'nouvelle_orientation' => ['required', 'string', 'max:180', 'different:orientation_initiale'],
            'motif' => ['required', 'string', 'max:5000'],
            'date_reorientation' => ['required', 'date'],
            'observations' => ['nullable', 'string', 'max:5000'],
        ]);
        $item = Reorientation::query()->create($data + ['responsable_id' => $user->id, 'decision' => 'en_attente']);
        AuditLogger::log('creation', 'Orientation', 'Demande de réorientation', $item, [], $data, $item->eleve?->matricule);

        return response()->json(['success' => true, 'message' => 'Réorientation enregistrée.', 'data' => $this->data($item->fresh())], 201);
    }

    public function decide(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, ['orientation.management', 'orientation.valider', 'reorientation.management']);
        $item = Reorientation::query()->with('eleve')->findOrFail($id);
        abort_unless($item->decision === 'en_attente', 409, 'Une décision a déjà été prise pour cette réorientation.');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['acceptee', 'refusee'])],
            'observations' => ['nullable', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($item, $data, $user): void {
            $item->update(['decision' => $data['decision'], 'observations' => $data['observations'] ?? $item->observations, 'responsable_id' => $user->id]);
            if ($data['decision'] === 'acceptee') {
                $item->eleve?->update(['statut' => 'reorienté']);
            }
        });
        if ($data['decision'] === 'acceptee' && $item->eleve) {
            $this->notifications->notify($item->eleve, 'orientation', 'Réorientation acceptée',
                'La réorientation de '.trim($item->eleve->prenom.' '.$item->eleve->nom).' vers « '.$item->nouvelle_orientation.' » a été acceptée.',
                ['database', 'mail'], true, $user);
        }
        AuditLogger::log('validation', 'Orientation', 'Décision de réorientation : '.$data['decision'], $item, [], $data, $item->eleve?->matricule);

        return response()->json(['success' => true, 'message' => 'Décision enregistrée.', 'data' => $this->data($item->fresh())]);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Reorientation $item): array
    {
        $item->loadMissing(['eleve:id,matricule,nom,prenom', 'responsable:id,nom,prenom']);

        return [
            'id' => $item->id,
            'eleve_id' => $item->eleve_id,
            'eleve' => trim(($item->eleve?->nom ?? '').' '.($item->eleve?->prenom ?? '')),
            'matricule' => $item->eleve?->matricule,
            'orientation_initiale' => $item->orientation_initiale,
            'nouvelle_orientation' => $item->nouvelle_orientation,
            'motif' => $item->motif,
            'date_reorientation' => $item->date_reorientation?->format('Y-m-d'),
            'decision' => $item->decision,
            'responsable' => $item->responsable ? trim($item->responsable->prenom.' '.$item->responsable->nom) : null,
            'observations' => $item->observations,
        ];
    }
}
