<?php

namespace Modules\Pedagogie\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Admin\Models\User;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Services\InscriptionService;

class InscriptionController
{
    private const STATUTS = ['affectee', 'confirmee'];

    public function __construct(private readonly InscriptionService $inscriptions) {}

    public function forStudent(Request $request, int $eleveId): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), [
            'inscription.management',
            'inscription.consulter',
            'inscription.creer',
        ]), 403);

        Eleve::query()->findOrFail($eleveId);
        $inscriptions = Inscription::query()
            ->where('eleve_id', $eleveId)
            ->with(['classe.cycle:id,libelle', 'classe.serie:id,libelle', 'anneeScolaire:id,libelle'])
            ->orderByDesc('annee_scolaire_id')
            ->get();

        return response()->json(['success' => true, 'data' => $inscriptions]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), [
            'inscription.management',
            'inscription.creer',
        ]), 403);

        $data = $request->validate([
            'eleve_id' => ['required', 'integer', 'exists:eleves,id'],
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'date_inscription' => ['nullable', 'date'],
            'statut' => ['sometimes', Rule::in(self::STATUTS)],
        ]);

        $inscription = DB::transaction(function () use ($data): Inscription {
            $classe = Classe::query()->lockForUpdate()->findOrFail($data['classe_id']);
            $statut = $data['statut'] ?? 'confirmee';
            if ($statut === 'confirmee') {
                $this->inscriptions->assertPaymentThreshold((int) $data['eleve_id'], (int) $classe->annee_scolaire_id);
            }
            $this->assertSeatAvailable($classe);
            $this->assertNotAlreadyEnrolled((int) $data['eleve_id'], $classe->annee_scolaire_id);

            return Inscription::query()->create([
                'eleve_id' => $data['eleve_id'],
                'classe_id' => $classe->id,
                'annee_scolaire_id' => $classe->annee_scolaire_id,
                'date_inscription' => $data['date_inscription'] ?? now()->toDateString(),
                'statut' => $statut,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Inscription enregistrée.',
            'data' => $inscription->load(['classe.cycle:id,libelle', 'classe.serie:id,libelle', 'anneeScolaire:id,libelle']),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), [
            'inscription.management',
            'inscription.modifier',
        ]), 403);

        $data = $request->validate([
            'classe_id' => ['sometimes', 'required', 'integer', 'exists:classes,id'],
            'statut' => ['sometimes', 'required', Rule::in(self::STATUTS)],
        ]);

        $inscription = DB::transaction(function () use ($data, $id): Inscription {
            $inscription = Inscription::query()->lockForUpdate()->findOrFail($id);
            if (isset($data['classe_id']) && (int) $data['classe_id'] !== $inscription->classe_id) {
                $classe = Classe::query()->lockForUpdate()->findOrFail($data['classe_id']);
                abort_if(
                    (int) $classe->annee_scolaire_id !== (int) $inscription->annee_scolaire_id,
                    422,
                    'La classe doit appartenir à la même année scolaire que l’inscription.',
                );
                $this->assertSeatAvailable($classe);
                $inscription->classe_id = $classe->id;
            }

            if (isset($data['statut'])) {
                if ($data['statut'] === 'confirmee' && $inscription->statut !== 'confirmee') {
                    $this->inscriptions->assertPaymentThreshold((int) $inscription->eleve_id, (int) $inscription->annee_scolaire_id);
                }
                $inscription->statut = $data['statut'];
            }
            $inscription->save();

            return $inscription;
        });

        return response()->json([
            'success' => true,
            'message' => 'Inscription mise à jour.',
            'data' => $inscription->load(['classe.cycle:id,libelle', 'classe.serie:id,libelle', 'anneeScolaire:id,libelle']),
        ]);
    }

    private function assertSeatAvailable(Classe $classe): void
    {
        $count = $classe->inscriptions()
            ->whereIn('statut', self::STATUTS)
            ->count();

        abort_if($count >= $classe->capacite, 422, 'La classe a atteint sa capacité maximale.');
    }

    private function assertNotAlreadyEnrolled(int $eleveId, int $anneeScolaireId): void
    {
        abort_if(
            Inscription::query()
                ->where('eleve_id', $eleveId)
                ->where('annee_scolaire_id', $anneeScolaireId)
                ->exists(),
            409,
            'Cet élève possède déjà une inscription pour cette année scolaire.',
        );
    }

    private function hasAnyPermission(User $user, array $permissions): bool
    {
        return $user->role?->permissions()->whereIn('code', $permissions)->exists() ?? false;
    }
}
