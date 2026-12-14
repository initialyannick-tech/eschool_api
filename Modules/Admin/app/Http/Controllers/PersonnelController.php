<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Admin\Models\Personnel;
use Modules\Admin\Models\User;

class PersonnelController
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), ['personnel.management', 'personnel.consulter']), 403);

        $query = Personnel::query()->with(['utilisateur.role:id,libelle,code'])->orderBy('nom')->orderBy('prenom');
        if ($request->filled('type')) {
            $query->where('type', $request->string('type'));
        }
        if ($request->filled('recherche')) {
            $term = '%'.$request->string('recherche').'%';
            $query->where(fn ($builder) => $builder
                ->where('nom', 'like', $term)
                ->orWhere('prenom', 'like', $term)
                ->orWhere('matricule', 'like', $term)
                ->orWhere('fonction', 'like', $term)
                ->orWhere('service', 'like', $term));
        }

        $personnels = $query->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $personnels->getCollection(),
            'meta' => [
                'current_page' => $personnels->currentPage(),
                'last_page' => $personnels->lastPage(),
                'total' => $personnels->total(),
            ],
        ]);
    }

    public function accountOptions(Request $request): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), ['personnel.management', 'personnel.creer']), 403);

        return response()->json([
            'success' => true,
            'data' => User::query()
                ->where('status', User::ACTIVE)
                ->whereDoesntHave('personnel')
                ->whereHas('role', fn ($query) => $query->whereIn('code', [
                    'enseignant',
                    'administration',
                    'direction',
                    'administrateur',
                ]))
                ->with('role:id,libelle,code')
                ->orderBy('nom')
                ->orderBy('prenom')
                ->get(['id', 'nom', 'prenom', 'email', 'role_id']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), ['personnel.management', 'personnel.creer']), 403);
        $personnel = Personnel::query()->create($this->validatedData($request));

        return response()->json([
            'success' => true,
            'message' => 'Fiche du personnel créée.',
            'data' => $personnel->load('utilisateur.role:id,libelle,code'),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), ['personnel.management', 'personnel.modifier']), 403);
        $personnel = Personnel::query()->findOrFail($id);
        $personnel->update($this->validatedData($request, $personnel));

        return response()->json([
            'success' => true,
            'message' => 'Fiche du personnel mise à jour.',
            'data' => $personnel->fresh()->load('utilisateur.role:id,libelle,code'),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), ['personnel.management', 'personnel.supprimer']), 403);
        $personnel = Personnel::query()->findOrFail($id);
        $personnel->update(['actif' => false]);

        return response()->json(['success' => true, 'message' => 'Fiche du personnel désactivée.']);
    }

    private function validatedData(Request $request, ?Personnel $personnel = null): array
    {
        $data = $request->validate([
            'utilisateur_id' => [
                'nullable',
                'integer',
                'exists:users,id',
                Rule::unique('personnels', 'utilisateur_id')->ignore($personnel?->id),
            ],
            'type' => ['required', Rule::in(['enseignant', 'administratif'])],
            'matricule' => ['nullable', 'string', 'max:60', Rule::unique('personnels', 'matricule')->ignore($personnel?->id)],
            'nom' => ['required', 'string', 'max:100'],
            'prenom' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'adresse' => ['nullable', 'string'],
            'fonction' => ['required', 'string', 'max:120'],
            'service' => ['nullable', 'string', 'max:120'],
            'statut' => ['nullable', Rule::in(['fonctionnaire', 'contractuel'])],
            'specialite' => ['nullable', 'string', 'max:120'],
            'date_embauche' => ['nullable', 'date'],
            'informations_contrat' => ['nullable', 'string'],
            'actif' => ['sometimes', 'boolean'],
        ]);

        if (! empty($data['utilisateur_id'])) {
            $user = User::query()->with('role')->findOrFail($data['utilisateur_id']);
            if ($data['type'] === 'enseignant' && $user->role?->code !== 'enseignant') {
                abort(422, 'Un profil enseignant doit être associé à un compte du rôle Enseignant.');
            }
        }

        return $data;
    }

    private function hasAnyPermission(User $user, array $permissions): bool
    {
        return $user->role?->permissions()->whereIn('code', $permissions)->exists() ?? false;
    }
}
