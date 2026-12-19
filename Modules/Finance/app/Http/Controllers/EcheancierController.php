<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\AuditLogger;
use Modules\Finance\Models\Echeance;
use Modules\Finance\Models\Facture;
use Modules\Finance\Services\EcheancierService;
use Modules\Pedagogie\Services\NotificationFamilleService;

/**
 * Échéanciers de paiement (§8.4) : définition des échéances d'une facture et suivi.
 */
class EcheancierController
{
    use ChecksPermissions;

    private const GERER = ['echeancier.management', 'echeancier.creer', 'echeancier.modifier', 'facture.management'];

    private const CONSULTER = ['echeancier.management', 'echeancier.creer', 'facture.management', 'facture.consulter'];

    public function __construct(
        private readonly EcheancierService $echeancier,
        private readonly NotificationFamilleService $notifications,
    ) {}

    public function show(Request $request, int $factureId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::CONSULTER);
        $facture = $this->visibleFacture($request, $factureId);

        return response()->json(['success' => true, 'data' => $this->factureData($facture)]);
    }

    /**
     * Remplace les échéances d'une facture. La somme doit être égale au montant total.
     */
    public function save(Request $request, int $factureId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        $facture = Facture::query()->findOrFail($factureId);
        abort_if($facture->statut === 'annulee', 409, 'Impossible de définir un échéancier pour une facture annulée.');
        $data = $request->validate([
            'echeances' => ['required', 'array', 'min:1', 'max:24'],
            'echeances.*.libelle' => ['required', 'string', 'max:120'],
            'echeances.*.date_echeance' => ['required', 'date'],
            'echeances.*.montant' => ['required', 'integer', 'min:1'],
        ]);
        $total = collect($data['echeances'])->sum('montant');
        abort_unless(
            $total === (int) $facture->montant_total,
            422,
            'La somme des échéances ('.number_format($total, 0, ',', ' ').') doit être égale au montant de la facture ('.number_format($facture->montant_total, 0, ',', ' ').').',
        );
        $dates = collect($data['echeances'])->pluck('date_echeance');
        abort_unless($dates->values()->all() === $dates->sort()->values()->all(), 422, 'Les échéances doivent être classées par date croissante.');

        DB::transaction(function () use ($facture, $data): void {
            $facture->echeances()->delete();
            foreach (array_values($data['echeances']) as $index => $ligne) {
                $facture->echeances()->create($ligne + ['ordre' => $index + 1]);
            }
            $facture->update(['date_echeance' => collect($data['echeances'])->last()['date_echeance']]);
        });
        AuditLogger::log('modification', 'Finance', 'Échéancier défini ('.count($data['echeances']).' échéances)', $facture, [], ['echeances' => $data['echeances']], $facture->numero);

        return response()->json(['success' => true, 'message' => 'Échéancier enregistré.', 'data' => $this->factureData($facture->fresh())]);
    }

    /**
     * Propose un découpage en échéances égales (non enregistré).
     */
    public function propose(Request $request, int $factureId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        $facture = Facture::query()->findOrFail($factureId);
        $data = $request->validate([
            'nombre' => ['required', 'integer', 'min:1', 'max:24'],
            'premiere_date' => ['required', 'date'],
            'intervalle_mois' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->echeancier->split($facture, (int) $data['nombre'], $data['premiere_date'], (int) $data['intervalle_mois']),
        ]);
    }

    /**
     * Suivi global : échéances en retard ou à venir.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::CONSULTER);
        $filters = $request->validate([
            'statut' => ['nullable', 'in:en_retard,a_venir,partiellement_payee,payee'],
            'jusqua' => ['nullable', 'date'],
            'annee_scolaire_id' => ['nullable', 'integer'],
        ]);
        $factures = Facture::query()
            ->whereHas('echeances')
            ->where('statut', '!=', 'annulee')
            ->when($filters['annee_scolaire_id'] ?? null, fn (Builder $query, int $id) => $query->where('annee_scolaire_id', $id))
            ->with(['eleve:id,matricule,nom,prenom', 'parent:id,nom,prenom,telephone', 'anneeScolaire:id,libelle'])
            ->get();
        $jusqua = isset($filters['jusqua']) ? Carbon::parse($filters['jusqua']) : null;

        $lignes = $factures->flatMap(fn (Facture $facture) => $this->echeancier->suivi($facture)->map(fn (array $echeance): array => $echeance + [
            'facture_id' => $facture->id,
            'facture' => $facture->numero,
            'eleve' => $facture->eleve ? trim($facture->eleve->prenom.' '.$facture->eleve->nom) : null,
            'matricule' => $facture->eleve?->matricule,
            'parent' => $facture->parent ? trim($facture->parent->prenom.' '.$facture->parent->nom) : null,
            'telephone' => $facture->parent?->telephone,
            'annee_scolaire' => $facture->anneeScolaire?->libelle,
        ]))
            ->when($filters['statut'] ?? null, fn ($items, string $statut) => $items->where('statut', $statut))
            ->when($jusqua, fn ($items) => $items->filter(fn (array $item): bool => Carbon::parse($item['date_echeance'])->lte($jusqua)))
            ->sortBy('date_echeance')
            ->values();

        return response()->json([
            'success' => true,
            'data' => $lignes,
            'resume' => [
                'en_retard' => $lignes->where('statut', 'en_retard')->count(),
                'montant_en_retard' => $lignes->where('statut', 'en_retard')->sum('reste'),
                'a_venir_30_jours' => $lignes->whereIn('statut', ['a_venir', 'partiellement_payee'])
                    ->filter(fn (array $item): bool => Carbon::parse($item['date_echeance'])->lte(now()->addDays(30)))->sum('reste'),
            ],
        ]);
    }

    /**
     * Relance les responsables d'une échéance non soldée (notification + e-mail).
     */
    public function remind(Request $request, int $echeanceId): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::GERER);
        $echeance = Echeance::query()->with('facture.eleve')->findOrFail($echeanceId);
        $suivi = $this->echeancier->suivi($echeance->facture)->firstWhere('id', $echeance->id);
        abort_if(($suivi['reste'] ?? 0) === 0, 422, 'Cette échéance est déjà réglée.');
        $nom = trim($echeance->facture->eleve->prenom.' '.$echeance->facture->eleve->nom);
        $count = $this->notifications->notify(
            $echeance->facture->eleve,
            'echeance',
            'Échéance de paiement — '.$nom,
            "L’échéance « {$echeance->libelle} » de la facture {$echeance->facture->numero} ("
                .number_format($suivi['reste'], 0, ',', ' ').' FCFA restant) est due le '.$echeance->date_echeance->format('d/m/Y').'.',
            ['database', 'mail'],
            false,
            $user,
        );
        abort_if($count === 0, 422, 'Aucun responsable de cet élève ne dispose d’un compte pour être relancé.');
        $echeance->update(['derniere_relance_le' => now()]);

        return response()->json(['success' => true, 'message' => "Relance envoyée à {$count} responsable(s)."]);
    }

    private function visibleFacture(Request $request, int $factureId): Facture
    {
        $restricted = $this->restrictedStudentIds($request->user());

        return Facture::query()
            ->when($restricted !== null, fn (Builder $query) => $query->whereIn('eleve_id', $restricted))
            ->with(['eleve:id,matricule,nom,prenom', 'anneeScolaire:id,libelle'])
            ->findOrFail($factureId);
    }

    /**
     * @return array<string, mixed>
     */
    private function factureData(Facture $facture): array
    {
        $facture->loadMissing(['eleve:id,matricule,nom,prenom', 'anneeScolaire:id,libelle']);

        return [
            'id' => $facture->id,
            'numero' => $facture->numero,
            'eleve' => $facture->eleve ? trim($facture->eleve->prenom.' '.$facture->eleve->nom) : null,
            'annee_scolaire' => $facture->anneeScolaire?->libelle,
            'montant_total' => $facture->montant_total,
            'montant_paye' => $facture->montant_paye,
            'statut' => $facture->statut,
            'echeances' => $this->echeancier->suivi($facture)->values(),
        ];
    }
}
