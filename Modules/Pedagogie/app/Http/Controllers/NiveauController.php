<?php

namespace Modules\Pedagogie\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\AuditLogger;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Niveau;

class NiveauController
{
    use ChecksPermissions;

    private const MANAGE = ['niveau.management', 'classe.management', 'setting.management'];

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user() !== null, 401);

        return response()->json([
            'success' => true,
            'data' => Niveau::query()
                ->with('cycle:id,libelle')
                ->withCount('classes')
                ->orderBy('ordre')
                ->orderBy('libelle')
                ->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::MANAGE);
        $niveau = Niveau::query()->create($this->validated($request));
        AuditLogger::log('creation', 'Administration', 'Niveau créé', $niveau, [], $niveau->toArray(), $niveau->libelle);

        return response()->json(['success' => true, 'message' => 'Niveau créé.', 'data' => $niveau->load('cycle:id,libelle')], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), self::MANAGE);
        $niveau = Niveau::query()->findOrFail($id);
        $niveau->update($this->validated($request, $niveau));
        AuditLogger::logChanges('Administration', $niveau, 'Niveau modifié', $niveau->libelle);

        return response()->json(['success' => true, 'message' => 'Niveau modifié.', 'data' => $niveau->fresh()->load('cycle:id,libelle')]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), self::MANAGE);
        $niveau = Niveau::query()->withCount('classes')->findOrFail($id);
        if ($niveau->classes_count > 0) {
            return response()->json(['success' => false, 'message' => 'Des classes sont rattachées à ce niveau. Retirez-les avant de le supprimer.'], 409);
        }
        $niveau->delete();
        AuditLogger::log('suppression', 'Administration', 'Niveau supprimé', $niveau, [], [], $niveau->libelle);

        return response()->json(['success' => true, 'message' => 'Niveau supprimé.']);
    }

    /**
     * Classes de l'année et rattachement actuel à un niveau.
     */
    public function classes(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::MANAGE);
        $data = $request->validate([
            'annee_scolaire_id' => ['nullable', 'integer', 'exists:annees_scolaires,id'],
        ]);

        return response()->json([
            'success' => true,
            'data' => Classe::query()
                ->with(['anneeScolaire:id,libelle', 'cycle:id,libelle', 'niveau:id,libelle'])
                ->when($data['annee_scolaire_id'] ?? null, fn ($query, int $year) => $query->where('annee_scolaire_id', $year))
                ->orderBy('nom')
                ->get(['id', 'nom', 'annee_scolaire_id', 'cycle_id', 'niveau_id']),
        ]);
    }

    /**
     * Rattache des classes à un niveau.
     */
    public function assignClasses(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), self::MANAGE);
        $niveau = Niveau::query()->findOrFail($id);
        $data = $request->validate([
            'classe_ids' => ['present', 'array'],
            'classe_ids.*' => ['integer', 'distinct', 'exists:classes,id'],
        ]);

        DB::transaction(function () use ($niveau, $data): void {
            Classe::query()->where('niveau_id', $niveau->id)->whereNotIn('id', $data['classe_ids'])->update(['niveau_id' => null]);
            Classe::query()->whereIn('id', $data['classe_ids'])->update(['niveau_id' => $niveau->id]);
        });
        AuditLogger::log('modification', 'Administration', 'Classes rattachées au niveau', $niveau, [], ['classe_ids' => $data['classe_ids']], $niveau->libelle);

        return response()->json(['success' => true, 'message' => 'Classes rattachées au niveau.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Niveau $niveau = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('niveaux', 'code')->ignore($niveau?->id)],
            'libelle' => ['required', 'string', 'max:120'],
            'ordre' => ['required', 'integer', 'min:1', 'max:99'],
            'cycle_id' => ['nullable', 'integer', 'exists:cycles,id'],
            'palier_orientation' => ['nullable', Rule::in(Niveau::PALIERS)],
            'actif' => ['sometimes', 'boolean'],
        ]);
    }
}
