<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Admin\Models\Personnel;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\AuditLogger;
use Modules\Finance\Models\FicheSalaire;
use Modules\Finance\Models\Vacation;
use Modules\Finance\Services\DepenseAutomatiqueService;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\CahierTexte;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Matiere;

/**
 * Vacations (§8.9) et salaires (§8.10). Le paiement crée la dépense correspondante
 * afin d'alimenter la situation financière (§8.11).
 */
class PaieController
{
    use ChecksPermissions;

    private const MODES = ['especes', 'cheque', 'virement', 'mobile_money', 'carte'];

    private const VACATION_CONSULTER = ['vacation.management', 'vacation.consulter', 'vacation.creer', 'vacation.valider'];

    private const VACATION_SAISIR = ['vacation.management', 'vacation.creer', 'vacation.modifier'];

    private const SALAIRE_CONSULTER = ['salaire.management', 'salaire.consulter', 'salaire.valider'];

    private const SALAIRE_SAISIR = ['salaire.management', 'salaire.prime', 'salaire.retenue'];

    public function __construct(private readonly DepenseAutomatiqueService $depenses) {}

    public function references(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, [...self::VACATION_CONSULTER, ...self::SALAIRE_CONSULTER]);

        return response()->json([
            'success' => true,
            'data' => [
                'personnels' => Personnel::query()->where('actif', true)->orderBy('nom')->get(['id', 'nom', 'prenom', 'type', 'fonction', 'statut', 'matricule', 'utilisateur_id']),
                'matieres' => Matiere::query()->where('actif', true)->orderBy('libelle')->get(['id', 'libelle']),
                'classes' => Classe::query()->where('actif', true)->orderBy('nom')->get(['id', 'nom', 'annee_scolaire_id']),
                'annees_scolaires' => AnneeScolaire::query()->orderByDesc('annee_debut')->get(['id', 'libelle', 'active']),
                'modes_paiement' => self::MODES,
                'droits' => [
                    'vacations' => $this->hasAnyPermission($user, self::VACATION_CONSULTER),
                    'vacations_saisir' => $this->hasAnyPermission($user, self::VACATION_SAISIR),
                    'vacations_valider' => $this->hasAnyPermission($user, ['vacation.management', 'vacation.valider']),
                    'salaires' => $this->hasAnyPermission($user, self::SALAIRE_CONSULTER),
                    'salaires_saisir' => $this->hasAnyPermission($user, self::SALAIRE_SAISIR),
                    'salaires_valider' => $this->hasAnyPermission($user, ['salaire.management', 'salaire.valider']),
                ],
            ],
        ]);
    }

    // ------------------------------------------------------------------ Vacations

    public function vacations(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::VACATION_CONSULTER);
        $filters = $request->validate([
            'periode' => ['nullable', 'date_format:Y-m'],
            'personnel_id' => ['nullable', 'integer'],
            'statut' => ['nullable', Rule::in(['saisie', 'validee', 'payee'])],
        ]);
        $vacations = Vacation::query()
            ->with(['personnel:id,nom,prenom,matricule', 'matiere:id,libelle', 'classe:id,nom'])
            ->when($filters['periode'] ?? null, fn (Builder $query, string $periode) => $query->where('periode', $periode))
            ->when($filters['personnel_id'] ?? null, fn (Builder $query, int $id) => $query->where('personnel_id', $id))
            ->when($filters['statut'] ?? null, fn (Builder $query, string $statut) => $query->where('statut', $statut))
            ->orderByDesc('periode')->orderBy('personnel_id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $vacations->map(fn (Vacation $vacation): array => $this->vacationData($vacation)),
            'resume' => [
                'heures' => round((float) $vacations->sum('nombre_heures'), 2),
                'montant' => (int) $vacations->sum('montant'),
                'a_payer' => (int) $vacations->where('statut', 'validee')->sum('montant'),
                'paye' => (int) $vacations->where('statut', 'payee')->sum('montant'),
            ],
        ]);
    }

    /**
     * Heures suggérées à partir du cahier de textes de l'enseignant pour la période.
     */
    public function suggestedHours(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::VACATION_SAISIR);
        $data = $request->validate([
            'personnel_id' => ['required', 'integer', 'exists:personnels,id'],
            'periode' => ['required', 'date_format:Y-m'],
        ]);
        $personnel = Personnel::query()->findOrFail($data['personnel_id']);
        if (! $personnel->utilisateur_id) {
            return response()->json(['success' => true, 'data' => []]);
        }
        $debut = Carbon::createFromFormat('Y-m', $data['periode'])->startOfMonth();
        $entries = CahierTexte::query()
            ->where('enseignant_id', $personnel->utilisateur_id)
            ->whereBetween('date_seance', [$debut->toDateString(), $debut->copy()->endOfMonth()->toDateString()])
            ->with(['classe:id,nom', 'matiere:id,libelle', 'anneeScolaire:id'])
            ->get();

        $lignes = $entries->groupBy(fn (CahierTexte $entry): string => $entry->classe_id.'-'.$entry->matiere_id)
            ->map(function ($group): array {
                $first = $group->first();
                $heures = $group->sum(function (CahierTexte $entry): float {
                    if (! $entry->heure_debut || ! $entry->heure_fin) {
                        return 1.0;
                    }

                    return round(Carbon::parse($entry->heure_debut)->diffInMinutes(Carbon::parse($entry->heure_fin)) / 60, 2);
                });

                return [
                    'classe_id' => $first->classe_id,
                    'classe' => $first->classe?->nom,
                    'matiere_id' => $first->matiere_id,
                    'matiere' => $first->matiere?->libelle,
                    'annee_scolaire_id' => $first->annee_scolaire_id,
                    'seances' => $group->count(),
                    'heures' => round($heures, 2),
                ];
            })->values();

        return response()->json(['success' => true, 'data' => $lignes]);
    }

    public function storeVacation(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::VACATION_SAISIR);
        $data = $this->validatedVacation($request);
        $vacation = Vacation::query()->create($data + [
            'montant' => (int) round($data['nombre_heures'] * $data['taux_horaire']),
            'statut' => 'saisie',
            'saisi_par_id' => $user->id,
        ]);
        AuditLogger::log('creation', 'Finance', 'Vacation enregistrée', $vacation, [], ['montant' => $vacation->montant], $vacation->periode);

        return response()->json(['success' => true, 'message' => 'Vacation enregistrée.', 'data' => $this->vacationData($vacation->fresh())], 201);
    }

    public function updateVacation(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), self::VACATION_SAISIR);
        $vacation = Vacation::query()->findOrFail($id);
        abort_unless($vacation->statut === 'saisie', 409, 'Une vacation validée ne peut plus être modifiée.');
        $data = $this->validatedVacation($request);
        $vacation->update($data + ['montant' => (int) round($data['nombre_heures'] * $data['taux_horaire'])]);
        AuditLogger::logChanges('Finance', $vacation, 'Vacation modifiée', $vacation->periode);

        return response()->json(['success' => true, 'message' => 'Vacation modifiée.', 'data' => $this->vacationData($vacation->fresh())]);
    }

    public function destroyVacation(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), self::VACATION_SAISIR);
        $vacation = Vacation::query()->findOrFail($id);
        abort_unless($vacation->statut === 'saisie', 409, 'Seule une vacation non validée peut être supprimée.');
        $vacation->delete();
        AuditLogger::log('suppression', 'Finance', 'Vacation supprimée', $vacation, ['montant' => $vacation->montant], [], $vacation->periode);

        return response()->json(['success' => true, 'message' => 'Vacation supprimée.']);
    }

    public function validateVacation(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, ['vacation.management', 'vacation.valider']);
        $vacation = Vacation::query()->findOrFail($id);
        abort_unless($vacation->statut === 'saisie', 409, 'Cette vacation est déjà validée.');
        $vacation->update(['statut' => 'validee', 'valide_par_id' => $user->id]);

        return response()->json(['success' => true, 'message' => 'Vacation validée.', 'data' => $this->vacationData($vacation->fresh())]);
    }

    public function payVacation(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, ['vacation.management', 'vacation.valider']);
        $vacation = Vacation::query()->with(['personnel', 'matiere', 'classe'])->findOrFail($id);
        abort_unless($vacation->statut === 'validee', 409, 'La vacation doit être validée avant son paiement.');
        $data = $this->validatedPayment($request);

        DB::transaction(function () use ($vacation, $data, $user): void {
            $depense = $this->depenses->record(
                'Vacations',
                trim($vacation->personnel->prenom.' '.$vacation->personnel->nom),
                $vacation->montant,
                $data['date_paiement'],
                $data['mode_paiement'],
                "Vacation {$vacation->periode} — {$vacation->nombre_heures} h".($vacation->matiere ? ' de '.$vacation->matiere->libelle : '').($vacation->classe ? ' en '.$vacation->classe->nom : ''),
                $user,
            );
            $vacation->update($data + ['statut' => 'payee', 'depense_id' => $depense->id]);
        });
        AuditLogger::log('paiement', 'Finance', 'Paiement de vacation', $vacation, [], ['montant' => $vacation->montant], $vacation->periode);

        return response()->json(['success' => true, 'message' => 'Vacation payée et dépense enregistrée.', 'data' => $this->vacationData($vacation->fresh())]);
    }

    // ------------------------------------------------------------------ Salaires

    public function salaries(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::SALAIRE_CONSULTER);
        $filters = $request->validate([
            'periode' => ['nullable', 'date_format:Y-m'],
            'personnel_id' => ['nullable', 'integer'],
        ]);
        $fiches = FicheSalaire::query()
            ->with('personnel:id,nom,prenom,matricule,fonction,statut,type')
            ->when($filters['periode'] ?? null, fn (Builder $query, string $periode) => $query->where('periode', $periode))
            ->when($filters['personnel_id'] ?? null, fn (Builder $query, int $id) => $query->where('personnel_id', $id))
            ->orderByDesc('periode')->orderBy('personnel_id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $fiches->map(fn (FicheSalaire $fiche): array => $this->ficheData($fiche)),
            'resume' => [
                'masse_brute' => (int) $fiches->sum(fn (FicheSalaire $fiche) => $fiche->salaire_base + $fiche->total_primes),
                'retenues' => (int) $fiches->sum('total_retenues'),
                'net' => (int) $fiches->sum('salaire_net'),
                'paye' => (int) $fiches->where('statut', 'payee')->sum('salaire_net'),
            ],
        ]);
    }

    public function storeSalary(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::SALAIRE_SAISIR);
        $data = $this->validatedSalary($request);
        abort_if(
            FicheSalaire::query()->where('personnel_id', $data['personnel_id'])->where('periode', $data['periode'])->exists(),
            409,
            'Une fiche de salaire existe déjà pour ce membre du personnel sur cette période.',
        );
        $fiche = FicheSalaire::query()->create($this->computeSalary($data) + ['statut' => 'brouillon', 'cree_par_id' => $user->id]);
        AuditLogger::log('creation', 'Finance', 'Fiche de salaire créée', $fiche, [], ['net' => $fiche->salaire_net], $fiche->periode);

        return response()->json(['success' => true, 'message' => 'Fiche de salaire créée.', 'data' => $this->ficheData($fiche->fresh())], 201);
    }

    public function updateSalary(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), self::SALAIRE_SAISIR);
        $fiche = FicheSalaire::query()->findOrFail($id);
        abort_unless($fiche->statut === 'brouillon', 409, 'Une fiche validée ne peut plus être modifiée.');
        $data = $this->validatedSalary($request);
        abort_if((int) $data['personnel_id'] !== (int) $fiche->personnel_id || $data['periode'] !== $fiche->periode, 422, 'Le membre du personnel et la période ne peuvent pas être modifiés.');
        $fiche->update($this->computeSalary($data));
        AuditLogger::logChanges('Finance', $fiche, 'Fiche de salaire modifiée', $fiche->periode);

        return response()->json(['success' => true, 'message' => 'Fiche de salaire modifiée.', 'data' => $this->ficheData($fiche->fresh())]);
    }

    /**
     * Prépare les fiches d'une période à partir de la dernière fiche de chaque membre du personnel.
     */
    public function generateSalaries(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::SALAIRE_SAISIR);
        $data = $request->validate(['periode' => ['required', 'date_format:Y-m']]);
        $created = DB::transaction(function () use ($data, $user): int {
            $existants = FicheSalaire::query()->where('periode', $data['periode'])->pluck('personnel_id')->all();
            $created = 0;
            foreach (Personnel::query()->where('actif', true)->whereNotIn('id', $existants)->get() as $personnel) {
                $derniere = FicheSalaire::query()->where('personnel_id', $personnel->id)->where('periode', '<', $data['periode'])->orderByDesc('periode')->first();
                if (! $derniere) {
                    continue;
                }
                FicheSalaire::query()->create($this->computeSalary([
                    'personnel_id' => $personnel->id,
                    'periode' => $data['periode'],
                    'salaire_base' => $derniere->salaire_base,
                    'primes' => $derniere->primes ?? [],
                    'retenues' => $derniere->retenues ?? [],
                ]) + ['statut' => 'brouillon', 'cree_par_id' => $user->id]);
                $created++;
            }

            return $created;
        });

        return response()->json(['success' => true, 'message' => "{$created} fiche(s) préparée(s) à partir du mois précédent."]);
    }

    public function validateSalary(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, ['salaire.management', 'salaire.valider']);
        $fiche = FicheSalaire::query()->findOrFail($id);
        abort_unless($fiche->statut === 'brouillon', 409, 'Cette fiche est déjà validée.');
        $fiche->update(['statut' => 'validee', 'valide_par_id' => $user->id]);

        return response()->json(['success' => true, 'message' => 'Fiche de salaire validée.', 'data' => $this->ficheData($fiche->fresh())]);
    }

    public function paySalary(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, ['salaire.management', 'salaire.valider']);
        $fiche = FicheSalaire::query()->with('personnel')->findOrFail($id);
        abort_unless($fiche->statut === 'validee', 409, 'La fiche doit être validée avant son paiement.');
        abort_if($fiche->salaire_net <= 0, 422, 'Le salaire net doit être positif pour être payé.');
        $data = $this->validatedPayment($request);

        DB::transaction(function () use ($fiche, $data, $user): void {
            $depense = $this->depenses->record(
                'Salaires',
                trim($fiche->personnel->prenom.' '.$fiche->personnel->nom),
                $fiche->salaire_net,
                $data['date_paiement'],
                $data['mode_paiement'],
                "Salaire {$fiche->periode}",
                $user,
            );
            $fiche->update($data + ['statut' => 'payee', 'depense_id' => $depense->id]);
        });
        AuditLogger::log('paiement', 'Finance', 'Paiement de salaire', $fiche, [], ['net' => $fiche->salaire_net], $fiche->periode);

        return response()->json(['success' => true, 'message' => 'Salaire payé et dépense enregistrée.', 'data' => $this->ficheData($fiche->fresh())]);
    }

    // ------------------------------------------------------------------ Utilitaires

    /**
     * @return array<string, mixed>
     */
    private function validatedVacation(Request $request): array
    {
        $data = $request->validate([
            'personnel_id' => ['required', 'integer', 'exists:personnels,id'],
            'annee_scolaire_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'matiere_id' => ['nullable', 'integer', 'exists:matieres,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
            'periode' => ['required', 'date_format:Y-m'],
            'nombre_heures' => ['required', 'numeric', 'gt:0', 'max:744'],
            'taux_horaire' => ['required', 'integer', 'min:1'],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
        $data['nombre_heures'] = (float) $data['nombre_heures'];

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedSalary(Request $request): array
    {
        return $request->validate([
            'personnel_id' => ['required', 'integer', 'exists:personnels,id'],
            'periode' => ['required', 'date_format:Y-m'],
            'salaire_base' => ['required', 'integer', 'min:0'],
            'primes' => ['nullable', 'array', 'max:20'],
            'primes.*.libelle' => ['required', 'string', 'max:120'],
            'primes.*.montant' => ['required', 'integer', 'min:0'],
            'retenues' => ['nullable', 'array', 'max:20'],
            'retenues.*.libelle' => ['required', 'string', 'max:120'],
            'retenues.*.montant' => ['required', 'integer', 'min:0'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPayment(Request $request): array
    {
        return $request->validate([
            'date_paiement' => ['required', 'date'],
            'mode_paiement' => ['required', Rule::in(self::MODES)],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);
    }

    /**
     * Salaire net = salaire de base + primes − retenues.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function computeSalary(array $data): array
    {
        $primes = array_values($data['primes'] ?? []);
        $retenues = array_values($data['retenues'] ?? []);
        $totalPrimes = (int) collect($primes)->sum('montant');
        $totalRetenues = (int) collect($retenues)->sum('montant');

        return [
            'personnel_id' => $data['personnel_id'],
            'periode' => $data['periode'],
            'salaire_base' => (int) $data['salaire_base'],
            'primes' => $primes,
            'retenues' => $retenues,
            'total_primes' => $totalPrimes,
            'total_retenues' => $totalRetenues,
            'salaire_net' => (int) $data['salaire_base'] + $totalPrimes - $totalRetenues,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function vacationData(Vacation $vacation): array
    {
        $vacation->loadMissing(['personnel:id,nom,prenom,matricule', 'matiere:id,libelle', 'classe:id,nom']);

        return [
            'id' => $vacation->id,
            'personnel_id' => $vacation->personnel_id,
            'personnel' => $vacation->personnel ? trim($vacation->personnel->prenom.' '.$vacation->personnel->nom) : null,
            'matricule' => $vacation->personnel?->matricule,
            'annee_scolaire_id' => $vacation->annee_scolaire_id,
            'matiere_id' => $vacation->matiere_id,
            'matiere' => $vacation->matiere?->libelle,
            'classe_id' => $vacation->classe_id,
            'classe' => $vacation->classe?->nom,
            'periode' => $vacation->periode,
            'nombre_heures' => $vacation->nombre_heures,
            'taux_horaire' => $vacation->taux_horaire,
            'montant' => $vacation->montant,
            'statut' => $vacation->statut,
            'date_paiement' => $vacation->date_paiement?->format('Y-m-d'),
            'mode_paiement' => $vacation->mode_paiement,
            'reference' => $vacation->reference,
            'observation' => $vacation->observation,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ficheData(FicheSalaire $fiche): array
    {
        $fiche->loadMissing('personnel:id,nom,prenom,matricule,fonction,statut,type');

        return [
            'id' => $fiche->id,
            'personnel_id' => $fiche->personnel_id,
            'personnel' => $fiche->personnel ? trim($fiche->personnel->prenom.' '.$fiche->personnel->nom) : null,
            'matricule' => $fiche->personnel?->matricule,
            'fonction' => $fiche->personnel?->fonction,
            'statut_personnel' => $fiche->personnel?->statut,
            'periode' => $fiche->periode,
            'salaire_base' => $fiche->salaire_base,
            'primes' => $fiche->primes ?? [],
            'retenues' => $fiche->retenues ?? [],
            'total_primes' => $fiche->total_primes,
            'total_retenues' => $fiche->total_retenues,
            'salaire_net' => $fiche->salaire_net,
            'statut' => $fiche->statut,
            'date_paiement' => $fiche->date_paiement?->format('Y-m-d'),
            'mode_paiement' => $fiche->mode_paiement,
            'reference' => $fiche->reference,
        ];
    }
}
