<?php

namespace Modules\Pedagogie\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\AuditLogger;
use Modules\Finance\Models\Facture;
use Modules\Finance\Services\FacturationScolariteService;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\Niveau;
use Modules\Pedagogie\Models\Preinscription;
use Modules\Pedagogie\Services\CompteFamilleService;
use Modules\Pedagogie\Services\InscriptionService;

/**
 * Processus d'inscription (§6.3) : préinscription, dépôt, vérification, validation/rejet,
 * affectation, facturation et confirmation.
 */
class PreinscriptionController
{
    use ChecksPermissions;

    private const CONSULTER = ['preinscription.management', 'preinscription.consulter', 'inscription.management', 'inscription.consulter'];

    private const GERER = ['preinscription.management', 'preinscription.creer', 'preinscription.modifier', 'inscription.management'];

    public function __construct(
        private readonly CompteFamilleService $familles,
        private readonly InscriptionService $inscriptions,
        private readonly FacturationScolariteService $facturation,
    ) {}

    public function references(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::CONSULTER);

        return response()->json([
            'success' => true,
            'data' => [
                'annees_scolaires' => AnneeScolaire::query()->where('statut', '!=', 'cloturee')->orderByDesc('annee_debut')->get(['id', 'libelle', 'active', 'statut']),
                'classes' => Classe::query()->where('actif', true)->with(['anneeScolaire:id,libelle', 'niveau:id,libelle'])
                    ->withCount(['inscriptions as effectif' => fn (Builder $query) => $query->whereIn('statut', InscriptionService::STATUTS_ACTIFS)])
                    ->orderBy('nom')->get(['id', 'nom', 'annee_scolaire_id', 'niveau_id', 'capacite']),
                'niveaux' => Niveau::query()->where('actif', true)->orderBy('ordre')->get(['id', 'libelle']),
                'pieces' => collect(Preinscription::PIECES)->map(fn (string $libelle, string $code): array => [
                    'code' => $code,
                    'libelle' => $libelle,
                    'obligatoire' => in_array($code, Preinscription::PIECES_OBLIGATOIRES, true),
                ])->values(),
                'statuts' => Preinscription::STATUTS,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::CONSULTER);
        $filters = $request->validate([
            'annee_scolaire_id' => ['nullable', 'integer'],
            'statut' => ['nullable', Rule::in(Preinscription::STATUTS)],
            'recherche' => ['nullable', 'string', 'max:120'],
        ]);

        $base = Preinscription::query()
            ->when($filters['annee_scolaire_id'] ?? null, fn (Builder $query, int $year) => $query->where('annee_scolaire_id', $year));
        $compteurs = (clone $base)->select('statut', DB::raw('COUNT(*) as total'))->groupBy('statut')->pluck('total', 'statut');

        $items = (clone $base)
            ->with(['eleve.parents:id,nom,prenom,telephone', 'anneeScolaire:id,libelle', 'classeSouhaitee:id,nom', 'niveauSouhaite:id,libelle', 'inscription.classe:id,nom'])
            ->when($filters['statut'] ?? null, fn (Builder $query, string $statut) => $query->where('statut', $statut))
            ->when($filters['recherche'] ?? null, function (Builder $query, string $term): void {
                $like = '%'.$term.'%';
                $query->where(fn (Builder $search) => $search->where('numero', 'like', $like)
                    ->orWhereHas('eleve', fn (Builder $eleves) => $eleves->where('nom', 'like', $like)->orWhere('prenom', 'like', $like)->orWhere('matricule', 'like', $like)));
            })
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $items->getCollection()->map(fn (Preinscription $item): array => $this->data($item)),
            'compteurs' => collect(Preinscription::STATUTS)->mapWithKeys(fn (string $statut): array => [$statut => (int) ($compteurs[$statut] ?? 0)]),
            'meta' => ['current_page' => $items->currentPage(), 'last_page' => $items->lastPage(), 'total' => $items->total()],
        ]);
    }

    /**
     * Crée une préinscription pour un élève existant ou pour un nouvel élève (avec son responsable).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, ['preinscription.management', 'preinscription.creer', 'inscription.management']);
        $data = $request->validate([
            'annee_scolaire_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'classe_souhaitee_id' => ['nullable', 'integer', 'exists:classes,id'],
            'niveau_souhaite_id' => ['nullable', 'integer', 'exists:niveaux,id'],
            'etablissement_origine' => ['nullable', 'string', 'max:180'],
            'observation' => ['nullable', 'string', 'max:5000'],
            'pieces' => ['nullable', 'array'],
            'pieces.*' => ['boolean'],
            'eleve_id' => ['nullable', 'integer', 'exists:eleves,id', 'required_without:eleve'],
            'eleve' => ['nullable', 'array', 'required_without:eleve_id'],
            'eleve.nom' => ['required_with:eleve', 'string', 'max:100'],
            'eleve.prenom' => ['required_with:eleve', 'string', 'max:100'],
            'eleve.sexe' => ['required_with:eleve', 'in:masculin,feminin'],
            'eleve.date_naissance' => ['required_with:eleve', 'date', 'before:today'],
            'eleve.lieu_naissance' => ['required_with:eleve', 'string', 'max:150'],
            'eleve.nationalite' => ['nullable', 'string', 'max:100'],
            'eleve.adresse' => ['nullable', 'string'],
            'eleve.telephone' => ['nullable', 'string', 'max:30'],
            'eleve.email' => ['nullable', 'email', 'max:255'],
            'eleve.situation_particuliere' => ['nullable', 'string'],
            'parent' => ['nullable', 'array'],
            'parent.id' => ['nullable', 'integer', 'exists:parents,id'],
            'parent.nom' => ['required_without:parent.id', 'nullable', 'string', 'max:255'],
            'parent.prenom' => ['required_without:parent.id', 'nullable', 'string', 'max:255'],
            'parent.telephone' => ['required_without:parent.id', 'nullable', 'string', 'max:30'],
            'parent.email' => ['nullable', 'email', 'max:255'],
            'parent.profession' => ['nullable', 'string', 'max:255'],
            'parent.adresse' => ['nullable', 'string', 'max:255'],
            'parent.relation' => ['nullable', 'string', 'max:50'],
            'parent.responsable_principal' => ['sometimes', 'boolean'],
            'parent.responsable_financier' => ['sometimes', 'boolean'],
        ]);
        $this->assertClassInYear($data['classe_souhaitee_id'] ?? null, (int) $data['annee_scolaire_id']);

        $preinscription = DB::transaction(function () use ($data, $user): Preinscription {
            if (! empty($data['eleve_id'])) {
                $eleve = Eleve::query()->findOrFail($data['eleve_id']);
            } else {
                $eleve = Eleve::query()->create(collect($data['eleve'])->all() + [
                    'statut' => 'preinscrit',
                    'nationalite' => $data['eleve']['nationalite'] ?? 'Gabonaise',
                ]);
                $this->familles->linkStudentAccount($eleve);
            }
            if (! empty($data['parent'])) {
                $parent = $this->familles->createOrReuseParent($data['parent']);
                $this->familles->attachParent($eleve, $parent, $data['parent'] + ['responsable_principal' => true]);
            }

            abort_if(
                Preinscription::query()->where('eleve_id', $eleve->id)->where('annee_scolaire_id', $data['annee_scolaire_id'])
                    ->whereNotIn('statut', ['rejetee'])->exists(),
                409,
                'Une préinscription est déjà en cours pour cet élève sur cette année scolaire.',
            );

            return Preinscription::query()->create([
                'eleve_id' => $eleve->id,
                'annee_scolaire_id' => $data['annee_scolaire_id'],
                'classe_souhaitee_id' => $data['classe_souhaitee_id'] ?? null,
                'niveau_souhaite_id' => $data['niveau_souhaite_id'] ?? null,
                'etablissement_origine' => $data['etablissement_origine'] ?? null,
                'observation' => $data['observation'] ?? null,
                'pieces' => $this->normalizePieces($data['pieces'] ?? []),
                'statut' => 'preinscrite',
                'cree_par_id' => $user->id,
            ]);
        });
        AuditLogger::log('creation', 'Administration', 'Préinscription enregistrée', $preinscription, [], ['statut' => 'preinscrite'], $preinscription->fresh()->numero);

        return response()->json([
            'success' => true,
            'message' => 'Préinscription enregistrée. L’attestation de préinscription est disponible.',
            'data' => $this->data($preinscription->fresh()),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        $preinscription = Preinscription::query()->findOrFail($id);
        abort_if(in_array($preinscription->statut, ['affectee', 'rejetee'], true), 409, 'Cette préinscription est clôturée.');
        $data = $request->validate([
            'classe_souhaitee_id' => ['nullable', 'integer', 'exists:classes,id'],
            'niveau_souhaite_id' => ['nullable', 'integer', 'exists:niveaux,id'],
            'etablissement_origine' => ['nullable', 'string', 'max:180'],
            'observation' => ['nullable', 'string', 'max:5000'],
            'pieces' => ['nullable', 'array'],
            'pieces.*' => ['boolean'],
        ]);
        $this->assertClassInYear($data['classe_souhaitee_id'] ?? null, (int) $preinscription->annee_scolaire_id);
        if (array_key_exists('pieces', $data)) {
            $data['pieces'] = $this->normalizePieces($data['pieces'] ?? []);
        }
        $preinscription->update($data);
        AuditLogger::logChanges('Administration', $preinscription, 'Dossier de préinscription mis à jour', $preinscription->numero);

        return response()->json(['success' => true, 'message' => 'Dossier mis à jour.', 'data' => $this->data($preinscription->fresh())]);
    }

    /**
     * Fait avancer le dossier dans le processus : deposer, verifier, valider, rejeter, confirmer.
     */
    public function transition(Request $request, int $id, string $etape): JsonResponse
    {
        $user = $request->user();
        $preinscription = Preinscription::query()->findOrFail($id);
        $data = $request->validate([
            'motif' => ['nullable', 'string', 'max:2000'],
            'pieces' => ['nullable', 'array'],
            'pieces.*' => ['boolean'],
        ]);
        if (array_key_exists('pieces', $data) && ! in_array($preinscription->statut, ['affectee', 'rejetee'], true)) {
            $preinscription->pieces = $this->normalizePieces($data['pieces'] ?? []);
        }

        $ancien = $preinscription->statut;
        switch ($etape) {
            case 'deposer':
                $this->authorizeAny($user, self::GERER);
                $this->assertStatus($preinscription, ['preinscrite']);
                $preinscription->statut = 'dossier_depose';
                break;
            case 'verifier':
                $this->authorizeAny($user, self::GERER);
                $this->assertStatus($preinscription, ['dossier_depose']);
                $manquantes = $preinscription->piecesManquantes();
                abort_if($manquantes !== [], 422, 'Pièces obligatoires manquantes : '.collect($manquantes)->map(fn ($code) => Preinscription::PIECES[$code])->join(', ').'.');
                $preinscription->fill(['statut' => 'verifiee', 'verifie_par_id' => $user->id, 'verifie_le' => now()]);
                break;
            case 'valider':
                $this->authorizeAny($user, ['preinscription.management', 'preinscription.valider', 'inscription.valider']);
                $this->assertStatus($preinscription, ['verifiee']);
                $preinscription->fill(['statut' => 'validee', 'decide_par_id' => $user->id, 'decide_le' => now(), 'motif_rejet' => null]);
                break;
            case 'rejeter':
                $this->authorizeAny($user, ['preinscription.management', 'preinscription.rejeter']);
                $this->assertStatus($preinscription, ['preinscrite', 'dossier_depose', 'verifiee', 'validee']);
                abort_if(trim((string) ($data['motif'] ?? '')) === '', 422, 'Le motif du rejet est obligatoire.');
                $preinscription->fill(['statut' => 'rejetee', 'motif_rejet' => trim($data['motif']), 'decide_par_id' => $user->id, 'decide_le' => now()]);
                break;
            case 'confirmer':
                $this->authorizeAny($user, ['inscription.management', 'inscription.valider', 'preinscription.valider']);
                $this->assertStatus($preinscription, ['affectee']);
                $inscription = $preinscription->inscription;
                abort_unless($inscription, 422, 'Aucune inscription n’est liée à ce dossier.');
                abort_if($inscription->statut === 'confirmee', 409, 'Cette inscription est déjà confirmée.');
                $this->inscriptions->assertPaymentThreshold((int) $inscription->eleve_id, (int) $inscription->annee_scolaire_id);
                $inscription->update(['statut' => 'confirmee']);
                AuditLogger::log('validation', 'Administration', 'Inscription confirmée', $inscription, ['statut' => 'affectee'], ['statut' => 'confirmee'], $inscription->numero);

                return response()->json(['success' => true, 'message' => 'Inscription confirmée.', 'data' => $this->data($preinscription->fresh())]);
            default:
                abort(404);
        }
        $preinscription->save();
        AuditLogger::log(
            $etape === 'valider' ? 'validation' : ($etape === 'rejeter' ? 'annulation' : 'modification'),
            'Administration',
            'Préinscription : '.$ancien.' → '.$preinscription->statut,
            $preinscription,
            ['statut' => $ancien],
            ['statut' => $preinscription->statut, 'motif' => $preinscription->motif_rejet],
            $preinscription->numero,
        );

        return response()->json(['success' => true, 'message' => $this->transitionMessage($preinscription->statut), 'data' => $this->data($preinscription->fresh())]);
    }

    /**
     * Affecte l'élève à une classe : crée l'inscription et, sur demande, la facture.
     */
    public function affecter(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, ['inscription.management', 'inscription.creer', 'classe.affecter_eleve']);
        $preinscription = Preinscription::query()->with('eleve')->findOrFail($id);
        $this->assertStatus($preinscription, ['validee']);
        $data = $request->validate([
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'date_inscription' => ['nullable', 'date'],
            'generer_facture' => ['sometimes', 'boolean'],
        ]);
        $this->assertClassInYear((int) $data['classe_id'], (int) $preinscription->annee_scolaire_id);

        [$inscription, $facture] = DB::transaction(function () use ($preinscription, $data, $user): array {
            $inscription = $this->inscriptions->enroll($preinscription->eleve, (int) $data['classe_id'], $data['date_inscription'] ?? null);
            $preinscription->update(['statut' => 'affectee', 'inscription_id' => $inscription->id]);
            $facture = ($data['generer_facture'] ?? false) ? $this->facturation->invoiceEnrollment($inscription, $user) : null;

            return [$inscription, $facture];
        });

        $message = "Élève affecté. Numéro d’inscription : {$inscription->numero}.";
        if ($data['generer_facture'] ?? false) {
            $message .= $facture ? " Facture {$facture->numero} générée." : ' Aucune facture générée (aucun tarif applicable ou facture déjà existante).';
        }

        return response()->json(['success' => true, 'message' => $message, 'data' => $this->data($preinscription->fresh())]);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Preinscription $item): array
    {
        $item->loadMissing(['eleve.parents:id,nom,prenom,telephone', 'anneeScolaire:id,libelle', 'classeSouhaitee:id,nom', 'niveauSouhaite:id,libelle', 'inscription.classe:id,nom']);
        $facture = $item->inscription
            ? Facture::query()->where('eleve_id', $item->eleve_id)->where('annee_scolaire_id', $item->annee_scolaire_id)->where('statut', '!=', 'annulee')->latest('id')->first()
            : null;

        return [
            'id' => $item->id,
            'numero' => $item->numero,
            'statut' => $item->statut,
            'eleve' => $item->eleve ? [
                'id' => $item->eleve->id,
                'matricule' => $item->eleve->matricule,
                'nom' => $item->eleve->nom,
                'prenom' => $item->eleve->prenom,
                'sexe' => $item->eleve->sexe,
                'date_naissance' => $item->eleve->date_naissance?->format('Y-m-d'),
                'lieu_naissance' => $item->eleve->lieu_naissance,
                'nationalite' => $item->eleve->nationalite,
            ] : null,
            'responsables' => $item->eleve?->parents->map(fn ($parent): array => [
                'id' => $parent->id,
                'nom' => trim($parent->prenom.' '.$parent->nom),
                'telephone' => $parent->telephone,
                'relation' => $parent->pivot->relation,
            ])->values() ?? [],
            'annee_scolaire_id' => $item->annee_scolaire_id,
            'annee_scolaire' => $item->anneeScolaire?->libelle,
            'classe_souhaitee_id' => $item->classe_souhaitee_id,
            'classe_souhaitee' => $item->classeSouhaitee?->nom,
            'niveau_souhaite_id' => $item->niveau_souhaite_id,
            'niveau_souhaite' => $item->niveauSouhaite?->libelle,
            'etablissement_origine' => $item->etablissement_origine,
            'pieces' => $this->normalizePieces($item->pieces ?? []),
            'pieces_manquantes' => $item->piecesManquantes(),
            'observation' => $item->observation,
            'motif_rejet' => $item->motif_rejet,
            'date' => $item->created_at?->format('Y-m-d'),
            'verifie_le' => $item->verifie_le?->format('Y-m-d H:i'),
            'decide_le' => $item->decide_le?->format('Y-m-d H:i'),
            'inscription' => $item->inscription ? [
                'id' => $item->inscription->id,
                'numero' => $item->inscription->numero,
                'statut' => $item->inscription->statut,
                'classe' => $item->inscription->classe?->nom,
                'date_inscription' => $item->inscription->date_inscription?->format('Y-m-d'),
            ] : null,
            'facture' => $facture ? [
                'numero' => $facture->numero,
                'statut' => $facture->statut,
                'montant_total' => $facture->montant_total,
                'montant_paye' => $facture->montant_paye,
            ] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $pieces
     * @return array<string, bool>
     */
    private function normalizePieces(array $pieces): array
    {
        return collect(Preinscription::PIECES)->mapWithKeys(fn ($libelle, string $code): array => [$code => (bool) ($pieces[$code] ?? false)])->all();
    }

    /**
     * @param  array<int, string>  $allowed
     */
    private function assertStatus(Preinscription $preinscription, array $allowed): void
    {
        abort_unless(in_array($preinscription->statut, $allowed, true), 409, 'Cette action n’est pas possible au statut actuel du dossier.');
    }

    private function assertClassInYear(?int $classeId, int $anneeId): void
    {
        if (! $classeId) {
            return;
        }
        abort_unless(
            Classe::query()->whereKey($classeId)->where('annee_scolaire_id', $anneeId)->exists(),
            422,
            'La classe doit appartenir à l’année scolaire de la préinscription.',
        );
    }

    private function transitionMessage(string $statut): string
    {
        return [
            'dossier_depose' => 'Dépôt du dossier enregistré.',
            'verifiee' => 'Dossier vérifié : il peut être validé par la direction.',
            'validee' => 'Préinscription validée : l’élève peut être affecté à une classe.',
            'rejetee' => 'Préinscription rejetée.',
        ][$statut] ?? 'Dossier mis à jour.';
    }
}
