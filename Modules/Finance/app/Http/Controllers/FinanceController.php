<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Admin\Models\User;
use Modules\Finance\Models\CategorieDepense;
use Modules\Finance\Models\Depense;
use Modules\Finance\Models\Facture;
use Modules\Finance\Models\Paiement;
use Modules\Finance\Models\Tarif;
use Modules\Finance\Models\TypeFrais;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Parametre\Models\Etablissement;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Cycle;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\ParentModel;
use Modules\Pedagogie\Models\Serie;
use Modules\Pedagogie\Services\NotificationFamilleService;

class FinanceController
{
    private const MODES_PAIEMENT = ['especes', 'cheque', 'virement', 'mobile_money', 'carte'];

    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, [
            'facture.management',
            'facture.consulter',
            'paiement.management',
            'paiement.consulter',
            'depense.management',
            'depense.consulter',
        ]), 403);

        $factures = $this->visibleInvoices($user);
        $totalFacture = (clone $factures)->where('statut', '!=', 'annulee')->sum('montant_total');
        $totalPaye = (clone $factures)->where('statut', '!=', 'annulee')->sum('montant_paye');
        $impayees = (clone $factures)->whereIn('statut', ['impayee', 'partiellement_payee']);

        $depenses = $this->hasAnyPermission($user, ['depense.management', 'depense.consulter'])
            ? Depense::query()->where('statut', 'valide')
            : Depense::query()->whereRaw('1 = 0');

        return response()->json([
            'success' => true,
            'data' => [
                'montant_facture' => (int) $totalFacture,
                'montant_encaisse' => (int) $totalPaye,
                'reste_a_payer' => max(0, (int) $totalFacture - (int) $totalPaye),
                'impayes' => (clone $impayees)->count(),
                'montant_depenses' => (int) $depenses->sum('montant'),
                'solde' => (int) $totalPaye - (int) $depenses->sum('montant'),
                'factures_recentes' => (clone $factures)
                    ->with(['eleve:id,nom,prenom,matricule', 'anneeScolaire:id,libelle'])
                    ->latest('date_facture')
                    ->limit(5)
                    ->get()
                    ->map(fn (Facture $facture): array => $this->factureData($facture)),
            ],
        ]);
    }

    public function studentEnrollment(Request $request, int $eleveId): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), ['facture.management', 'facture.creer']), 403);
        $data = $request->validate([
            'annee_scolaire_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
        ]);
        Eleve::query()->findOrFail($eleveId);

        $inscription = Inscription::query()
            ->where('eleve_id', $eleveId)
            ->where('annee_scolaire_id', $data['annee_scolaire_id'])
            ->whereIn('statut', ['affectee', 'confirmee'])
            ->with(['classe:id,nom,cycle_id,serie_id', 'classe.cycle:id,libelle', 'classe.serie:id,libelle'])
            ->first();

        $tarifsApplicables = $inscription
            ? $this->applicableTariffs($inscription->classe, (int) $data['annee_scolaire_id'])
            : collect();

        return response()->json([
            'success' => true,
            'data' => [
                'inscription' => $inscription ? [
                    'id' => $inscription->id,
                    'classe_id' => $inscription->classe_id,
                    'classe' => [
                        'id' => $inscription->classe->id,
                        'nom' => $inscription->classe->nom,
                        'cycle_id' => $inscription->classe->cycle_id,
                        'cycle' => $inscription->classe->cycle?->libelle,
                        'serie_id' => $inscription->classe->serie_id,
                        'serie' => $inscription->classe->serie?->libelle,
                    ],
                ] : null,
                'tarifs' => $tarifsApplicables->values(),
            ],
        ]);
    }

    public function lookups(Request $request): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), [
            'frais_type.management', 'tarif.management', 'facture.management',
            'facture.creer', 'paiement.management', 'paiement.enregistrer',
            'depense.management', 'depense.creer',
        ]), 403);

        return response()->json([
            'success' => true,
            'data' => [
                'eleves' => Eleve::query()->orderBy('nom')->orderBy('prenom')
                    ->get(['id', 'matricule', 'nom', 'prenom']),
                'classes' => Classe::query()->with('anneeScolaire:id,libelle')
                    ->where('actif', true)->orderBy('nom')->get(['id', 'nom', 'annee_scolaire_id']),
                'cycles' => Cycle::query()->where('actif', true)->orderBy('libelle')->get(['id', 'libelle']),
                'series' => Serie::query()->where('actif', true)->orderBy('libelle')->get(['id', 'libelle']),
                'annees_scolaires' => AnneeScolaire::query()->orderByDesc('annee_debut')
                    ->get(['id', 'libelle', 'active', 'statut']),
                'types_frais' => TypeFrais::query()->where('actif', true)->orderBy('libelle')->get(['id', 'libelle']),
                'categories_depenses' => CategorieDepense::query()->where('actif', true)->orderBy('libelle')->get(['id', 'libelle']),
                'modes_paiement' => self::MODES_PAIEMENT,
            ],
        ]);
    }

    public function feeTypes(Request $request): JsonResponse
    {
        abort_unless($this->hasPermission($request->user(), 'frais_type.management'), 403);

        return response()->json([
            'success' => true,
            'data' => TypeFrais::query()->withCount('tarifs')->orderBy('libelle')->get(),
        ]);
    }

    public function storeFeeType(Request $request): JsonResponse
    {
        abort_unless($this->hasPermission($request->user(), 'frais_type.management'), 403);
        $data = $request->validate([
            'libelle' => ['required', 'string', 'max:120', 'unique:types_frais,libelle'],
            'description' => ['nullable', 'string'],
            'actif' => ['sometimes', 'boolean'],
        ]);
        $type = TypeFrais::create($data);

        return response()->json(['success' => true, 'message' => 'Type de frais créé.', 'data' => $type], 201);
    }

    public function updateFeeType(Request $request, int $id): JsonResponse
    {
        abort_unless($this->hasPermission($request->user(), 'frais_type.management'), 403);
        $type = TypeFrais::query()->findOrFail($id);
        $type->update($request->validate([
            'libelle' => ['sometimes', 'required', 'string', 'max:120', Rule::unique('types_frais', 'libelle')->ignore($type->id)],
            'description' => ['nullable', 'string'],
            'actif' => ['sometimes', 'boolean'],
        ]));

        return response()->json(['success' => true, 'message' => 'Type de frais modifié.', 'data' => $type]);
    }

    public function destroyFeeType(Request $request, int $id): JsonResponse
    {
        abort_unless($this->hasPermission($request->user(), 'frais_type.management'), 403);
        $type = TypeFrais::query()->findOrFail($id);
        if ($type->tarifs()->exists()) {
            return response()->json(['success' => false, 'message' => 'Ce type est utilisé par des tarifs. Désactivez-le plutôt que de le supprimer.'], 409);
        }
        $type->delete();

        return response()->json(['success' => true, 'message' => 'Type de frais supprimé.']);
    }

    public function tariffs(Request $request): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), ['tarif.management', 'facture.management', 'facture.creer']), 403);

        return response()->json([
            'success' => true,
            'data' => Tarif::query()
                ->with(['typeFrais:id,libelle', 'anneeScolaire:id,libelle', 'classe:id,nom', 'cycle:id,libelle', 'serie:id,libelle'])
                ->withCount('lignesFacture')
                ->latest()
                ->paginate(15),
        ]);
    }

    public function storeTariff(Request $request): JsonResponse
    {
        abort_unless($this->hasPermission($request->user(), 'tarif.management'), 403);
        $tariff = Tarif::create($this->validatedTariff($request));

        return response()->json([
            'success' => true,
            'message' => 'Tarif créé.',
            'data' => $tariff->load(['typeFrais:id,libelle', 'anneeScolaire:id,libelle', 'classe:id,nom', 'cycle:id,libelle', 'serie:id,libelle']),
        ], 201);
    }

    public function updateTariff(Request $request, int $id): JsonResponse
    {
        abort_unless($this->hasPermission($request->user(), 'tarif.management'), 403);
        $tariff = Tarif::query()->findOrFail($id);
        if ($tariff->lignesFacture()->exists()) {
            return response()->json(['success' => false, 'message' => 'Ce tarif figure déjà sur une facture et ne peut plus être modifié.'], 409);
        }
        $tariff->update($this->validatedTariff($request, true, $tariff));

        return response()->json([
            'success' => true,
            'message' => 'Tarif modifié.',
            'data' => $tariff->fresh()->load(['typeFrais:id,libelle', 'anneeScolaire:id,libelle', 'classe:id,nom', 'cycle:id,libelle', 'serie:id,libelle']),
        ]);
    }

    public function destroyTariff(Request $request, int $id): JsonResponse
    {
        abort_unless($this->hasPermission($request->user(), 'tarif.management'), 403);
        $tariff = Tarif::query()->findOrFail($id);
        if ($tariff->lignesFacture()->exists()) {
            return response()->json(['success' => false, 'message' => 'Ce tarif figure déjà sur une facture. Désactivez-le plutôt que de le supprimer.'], 409);
        }
        $tariff->delete();

        return response()->json(['success' => true, 'message' => 'Tarif supprimé.']);
    }

    public function invoices(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, ['facture.management', 'facture.consulter']), 403);
        $query = $this->visibleInvoices($user)
            ->with(['eleve:id,nom,prenom,matricule', 'parent:id,nom,prenom', 'anneeScolaire:id,libelle']);

        if ($request->filled('statut')) {
            $query->where('statut', $request->string('statut'));
        }
        if ($request->filled('recherche')) {
            $term = '%'.$request->string('recherche').'%';
            $query->where(function (Builder $builder) use ($term): void {
                $builder->where('numero', 'like', $term)
                    ->orWhereHas('eleve', fn (Builder $eleves) => $eleves
                        ->where('nom', 'like', $term)->orWhere('prenom', 'like', $term)->orWhere('matricule', 'like', $term));
            });
        }

        $factures = $query->latest('date_facture')->paginate(15);

        return response()->json([
            'success' => true,
            'data' => $factures->getCollection()->map(fn (Facture $facture): array => $this->factureData($facture)),
            'meta' => [
                'current_page' => $factures->currentPage(),
                'last_page' => $factures->lastPage(),
                'total' => $factures->total(),
            ],
        ]);
    }

    public function storeInvoice(Request $request, NotificationFamilleService $notifications): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, ['facture.management', 'facture.creer']), 403);
        $data = $request->validate([
            'eleve_id' => ['required', 'integer', 'exists:eleves,id'],
            'parent_id' => ['nullable', 'integer', 'exists:parents,id'],
            'annee_scolaire_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'date_facture' => ['nullable', 'date'],
            'date_echeance' => ['nullable', 'date', 'after_or_equal:date_facture'],
            'observation' => ['nullable', 'string'],
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*.tarif_id' => ['required', 'integer', 'exists:tarifs,id'],
            'lignes.*.quantite' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        $eleve = Eleve::query()->with('parents')->findOrFail($data['eleve_id']);
        $inscription = Inscription::query()
            ->where('eleve_id', $eleve->id)
            ->where('annee_scolaire_id', $data['annee_scolaire_id'])
            ->whereIn('statut', ['affectee', 'confirmee'])
            ->with('classe')
            ->first();
        if (! $inscription) {
            return response()->json([
                'message' => 'Cet élève doit être inscrit dans une classe pour l’année scolaire sélectionnée avant la facturation.',
            ], 422);
        }

        $selectedParentId = $data['parent_id'] ?? null;
        $parentId = $selectedParentId ?? $eleve->parents
            ->sortBy(fn (ParentModel $parent): int => $parent->pivot->responsable_principal ? 0 : 1)
            ->first()?->id;
        if ($selectedParentId && ! $eleve->parents->contains('id', $selectedParentId)) {
            return response()->json(['message' => 'Le parent sélectionné n’est pas associé à cet élève.'], 422);
        }

        $tariffs = Tarif::query()
            ->with('typeFrais:id,libelle')
            ->whereIn('id', collect($data['lignes'])->pluck('tarif_id'))
            ->where('annee_scolaire_id', $data['annee_scolaire_id'])
            ->where('actif', true)
            ->get()
            ->keyBy('id');
        if ($tariffs->count() !== collect($data['lignes'])->pluck('tarif_id')->unique()->count()) {
            return response()->json(['message' => 'Chaque tarif doit être actif et associé à l’année scolaire sélectionnée.'], 422);
        }
        $applicableTariffIds = $this->applicableTariffs($inscription->classe, (int) $data['annee_scolaire_id'])
            ->pluck('id')
            ->all();
        if ($tariffs->keys()->diff($applicableTariffIds)->isNotEmpty()) {
            return response()->json([
                'message' => 'Un ou plusieurs tarifs ne correspondent pas aux frais applicables à la classe de cet élève.',
            ], 422);
        }
        if ($tariffs->pluck('type_frais_id')->unique()->count() !== $tariffs->count()) {
            return response()->json(['message' => 'Un seul tarif par type de frais peut être ajouté à une facture.'], 422);
        }

        $facture = DB::transaction(function () use ($data, $user, $tariffs, $parentId): Facture {
            $facture = Facture::create([
                'eleve_id' => $data['eleve_id'],
                'parent_id' => $parentId,
                'annee_scolaire_id' => $data['annee_scolaire_id'],
                'date_facture' => $data['date_facture'] ?? now()->toDateString(),
                'date_echeance' => $data['date_echeance'] ?? null,
                'montant_total' => 0,
                'montant_paye' => 0,
                'statut' => 'impayee',
                'cree_par_id' => $user->id,
                'observation' => $data['observation'] ?? null,
            ]);

            $total = 0;
            foreach ($data['lignes'] as $line) {
                /** @var Tarif $tariff */
                $tariff = $tariffs->get($line['tarif_id']);
                $quantity = (int) $line['quantite'];
                $amount = $tariff->montant * $quantity;
                $total += $amount;
                $facture->lignes()->create([
                    'tarif_id' => $tariff->id,
                    'libelle' => $tariff->typeFrais->libelle,
                    'quantite' => $quantity,
                    'prix_unitaire' => $tariff->montant,
                    'montant' => $amount,
                ]);
            }

            $facture->update([
                'numero' => sprintf('FAC-%s-%06d', now()->format('Y'), $facture->id),
                'montant_total' => $total,
            ]);

            return $facture;
        });
        $notifications->notify(
            $eleve,
            'facture',
            'Nouvelle facture scolaire',
            sprintf(
                'Une facture de %s FCFA a été émise pour %s %s%s.',
                number_format((int) $facture->montant_total, 0, ',', ' '),
                $eleve->prenom,
                $eleve->nom,
                $facture->date_echeance ? ' avec échéance au '.$facture->date_echeance->format('d/m/Y') : '',
            ),
            ['database', 'mail'],
            sender: $user,
        );

        return response()->json([
            'success' => true,
            'message' => 'Facture créée.',
            'data' => $this->factureData($facture->fresh()->load([
                'eleve:id,nom,prenom,matricule', 'parent:id,nom,prenom',
                'anneeScolaire:id,libelle', 'lignes',
            ])),
        ], 201);
    }

    public function showInvoice(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, ['facture.management', 'facture.consulter']), 403);
        $facture = $this->visibleInvoices($user)->with([
            'eleve:id,nom,prenom,matricule',
            'parent:id,nom,prenom,telephone,email',
            'anneeScolaire:id,libelle',
            'lignes',
            'paiements' => fn (Builder $query) => $query->where('statut', 'valide')->latest('date_paiement'),
        ])->findOrFail($id);

        return response()->json(['success' => true, 'data' => $this->factureData($facture)]);
    }

    public function cancelInvoice(Request $request, int $id): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), ['facture.management', 'facture.annuler']), 403);
        $facture = Facture::query()->findOrFail($id);
        if ($facture->statut === 'annulee') {
            return response()->json(['success' => false, 'message' => 'Cette facture est déjà annulée.'], 409);
        }
        if ($facture->paiements()->where('statut', 'valide')->exists()) {
            return response()->json(['success' => false, 'message' => 'Une facture avec des paiements ne peut pas être annulée. Annulez d’abord ses paiements.'], 409);
        }
        $facture->update(['statut' => 'annulee']);

        return response()->json(['success' => true, 'message' => 'Facture annulée.']);
    }

    public function payments(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, ['paiement.management', 'paiement.consulter']), 403);
        $query = Paiement::query()
            ->with(['facture.eleve:id,nom,prenom,matricule', 'utilisateur:id,nom,prenom'])
            ->whereHas('facture', fn (Builder $factures) => $this->applyInvoiceVisibility($factures, $user));

        if ($request->filled('statut')) {
            $query->where('statut', $request->string('statut'));
        }

        $payments = $query->latest('date_paiement')->paginate(15);

        return response()->json([
            'success' => true,
            'data' => $payments->getCollection()->map(fn (Paiement $payment): array => $this->paiementData($payment)),
            'meta' => [
                'current_page' => $payments->currentPage(),
                'last_page' => $payments->lastPage(),
                'total' => $payments->total(),
            ],
        ]);
    }

    public function storePayment(Request $request, NotificationFamilleService $notifications): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, ['paiement.management', 'paiement.enregistrer']), 403);
        $data = $request->validate([
            'facture_id' => ['required', 'integer', 'exists:factures,id'],
            'montant' => ['required', 'integer', 'min:1'],
            'date_paiement' => ['required', 'date'],
            'mode_paiement' => ['required', Rule::in(self::MODES_PAIEMENT)],
            'reference' => ['nullable', 'string', 'max:120'],
            'payeur' => ['nullable', 'string', 'max:180'],
            'observation' => ['nullable', 'string'],
        ]);

        $paiement = DB::transaction(function () use ($data, $user): Paiement {
            $facture = Facture::query()->lockForUpdate()->findOrFail($data['facture_id']);
            if ($facture->statut === 'annulee') {
                abort(409, 'Impossible d’enregistrer un paiement sur une facture annulée.');
            }
            $reste = $facture->montantRestant();
            if ((int) $data['montant'] > $reste) {
                abort(422, 'Le paiement dépasse le reste à payer de la facture.');
            }

            $parent = $facture->parent;
            $payeur = $data['payeur'] ?? ($parent
                ? trim($parent->prenom.' '.$parent->nom)
                : trim($user->prenom.' '.$user->nom));
            $nouveauPaye = $facture->montant_paye + (int) $data['montant'];
            $solde = max(0, $facture->montant_total - $nouveauPaye);

            $paiement = Paiement::create([
                ...$data,
                'payeur' => $payeur,
                'solde_apres' => $solde,
                'utilisateur_id' => $user->id,
                'statut' => 'valide',
            ]);
            $paiement->update([
                'numero' => sprintf('REC-%s-%06d', now()->format('Y'), $paiement->id),
            ]);

            $facture->update([
                'montant_paye' => $nouveauPaye,
                'statut' => $solde === 0 ? 'reglee' : 'partiellement_payee',
            ]);

            return $paiement;
        });
        $paiement->load('facture.eleve');
        if ($paiement->facture?->eleve) {
            $notifications->notify(
                $paiement->facture->eleve,
                'paiement',
                'Paiement reçu',
                sprintf(
                    'Un paiement de %s FCFA a été reçu pour la facture %s. Reste à payer : %s FCFA.',
                    number_format((int) $paiement->montant, 0, ',', ' '),
                    $paiement->facture->numero,
                    number_format((int) $paiement->facture->montantRestant(), 0, ',', ' '),
                ),
                ['database', 'mail'],
                sender: $user,
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Paiement enregistré.',
            'data' => $this->paiementData($paiement->fresh()->load('facture.eleve:id,nom,prenom,matricule')),
        ], 201);
    }

    public function cancelPayment(Request $request, int $id): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), ['paiement.management', 'paiement.annuler']), 403);
        DB::transaction(function () use ($id): void {
            $paiement = Paiement::query()->lockForUpdate()->findOrFail($id);
            if ($paiement->statut !== 'valide') {
                abort(409, 'Ce paiement est déjà annulé.');
            }
            $facture = Facture::query()->lockForUpdate()->findOrFail($paiement->facture_id);
            $paiement->update(['statut' => 'annule']);
            $nouveauPaye = (int) $facture->paiements()->where('statut', 'valide')->sum('montant');
            $reste = max(0, $facture->montant_total - $nouveauPaye);
            $facture->update([
                'montant_paye' => $nouveauPaye,
                'statut' => $nouveauPaye === 0 ? 'impayee' : ($reste === 0 ? 'reglee' : 'partiellement_payee'),
            ]);
        });

        return response()->json(['success' => true, 'message' => 'Paiement annulé et solde de la facture recalculé.']);
    }

    public function receipt(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, [
            'recu.management', 'recu.generer', 'recu.consulter',
            'paiement.management', 'paiement.consulter',
        ]), 403);
        $paiement = Paiement::query()
            ->with(['facture.eleve:id,nom,prenom,matricule', 'facture.parent:id,nom,prenom', 'utilisateur:id,nom,prenom'])
            ->whereHas('facture', fn (Builder $factures) => $this->applyInvoiceVisibility($factures, $user))
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => [
                'numero' => $paiement->numero,
                'etablissement' => Etablissement::courant()->nom,
                'eleve' => $paiement->facture->eleve,
                'payeur' => $paiement->payeur,
                'numero_facture' => $paiement->facture->numero,
                'montant' => $paiement->montant,
                'montant_restant' => $paiement->solde_apres,
                'mode_paiement' => $paiement->mode_paiement,
                'date' => $paiement->date_paiement,
                'reference' => $paiement->reference,
                'statut' => $paiement->statut,
                'utilisateur' => $paiement->utilisateur,
            ],
        ]);
    }

    public function expenseCategories(Request $request): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), ['categorie_depense.management', 'depense.management']), 403);

        return response()->json([
            'success' => true,
            'data' => CategorieDepense::query()->withCount('depenses')->orderBy('libelle')->get(),
        ]);
    }

    public function storeExpenseCategory(Request $request): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), ['categorie_depense.management', 'depense.management']), 403);
        $category = CategorieDepense::create($request->validate([
            'libelle' => ['required', 'string', 'max:120', 'unique:categories_depenses,libelle'],
            'description' => ['nullable', 'string'],
            'actif' => ['sometimes', 'boolean'],
        ]));

        return response()->json(['success' => true, 'message' => 'Catégorie créée.', 'data' => $category], 201);
    }

    public function updateExpenseCategory(Request $request, int $id): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), ['categorie_depense.management', 'depense.management']), 403);
        $category = CategorieDepense::query()->findOrFail($id);
        $category->update($request->validate([
            'libelle' => ['sometimes', 'required', 'string', 'max:120', Rule::unique('categories_depenses', 'libelle')->ignore($category->id)],
            'description' => ['nullable', 'string'],
            'actif' => ['sometimes', 'boolean'],
        ]));

        return response()->json(['success' => true, 'message' => 'Catégorie modifiée.', 'data' => $category]);
    }

    public function expenses(Request $request): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), ['depense.management', 'depense.consulter']), 403);
        $expenses = Depense::query()
            ->with(['categorie:id,libelle', 'utilisateur:id,nom,prenom'])
            ->latest('date_depense')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'data' => $expenses->getCollection()->map(fn (Depense $depense): array => $this->depenseData($depense)),
            'meta' => [
                'current_page' => $expenses->currentPage(),
                'last_page' => $expenses->lastPage(),
                'total' => $expenses->total(),
            ],
        ]);
    }

    public function storeExpense(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->hasAnyPermission($user, ['depense.management', 'depense.creer']), 403);
        $data = $request->validate([
            'categorie_depense_id' => ['required', 'integer', 'exists:categories_depenses,id'],
            'beneficiaire' => ['required', 'string', 'max:180'],
            'montant' => ['required', 'integer', 'min:1'],
            'date_depense' => ['required', 'date'],
            'mode_paiement' => ['required', Rule::in(self::MODES_PAIEMENT)],
            'motif' => ['required', 'string', 'max:5000'],
            'justificatif' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx', 'max:10240'],
        ]);

        $path = $request->file('justificatif')?->store('justificatifs-depenses', 'local');
        if ($request->hasFile('justificatif') && ! $path) {
            throw new \RuntimeException('Le justificatif n’a pas pu être enregistré.');
        }

        try {
            $depense = DB::transaction(function () use ($data, $path, $request, $user): Depense {
                $file = $request->file('justificatif');
                $depense = Depense::create([
                    ...$data,
                    'justificatif_chemin' => $path,
                    'justificatif_nom' => $file?->getClientOriginalName(),
                    'utilisateur_id' => $user->id,
                    'statut' => 'valide',
                ]);
                $depense->update(['numero' => sprintf('DEP-%s-%06d', now()->format('Y'), $depense->id)]);

                return $depense;
            });
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        return response()->json([
            'success' => true,
            'message' => 'Dépense enregistrée.',
            'data' => $this->depenseData($depense->fresh()->load(['categorie:id,libelle', 'utilisateur:id,nom,prenom'])),
        ], 201);
    }

    public function expenseAttachment(Request $request, int $id)
    {
        abort_unless($this->hasAnyPermission($request->user(), ['depense.management', 'depense.consulter']), 403);
        $expense = Depense::query()->findOrFail($id);
        abort_unless($expense->justificatif_chemin && Storage::disk('local')->exists($expense->justificatif_chemin), 404);

        return Storage::disk('local')->download($expense->justificatif_chemin, $expense->justificatif_nom);
    }

    public function destroyExpense(Request $request, int $id): JsonResponse
    {
        abort_unless($this->hasAnyPermission($request->user(), ['depense.management', 'depense.supprimer']), 403);
        $expense = Depense::query()->findOrFail($id);
        $expense->update(['statut' => 'annule']);
        if ($expense->justificatif_chemin) {
            Storage::disk('local')->delete($expense->justificatif_chemin);
        }

        return response()->json(['success' => true, 'message' => 'Dépense annulée.']);
    }

    private function validatedTariff(Request $request, bool $partial = false, ?Tarif $tariff = null): array
    {
        $data = $request->validate([
            'type_frais_id' => [$partial ? 'sometimes' : 'required', 'integer', 'exists:types_frais,id'],
            'annee_scolaire_id' => [$partial ? 'sometimes' : 'required', 'integer', 'exists:annees_scolaires,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
            'cycle_id' => ['nullable', 'integer', 'exists:cycles,id'],
            'serie_id' => ['nullable', 'integer', 'exists:series,id'],
            'montant' => [$partial ? 'sometimes' : 'required', 'integer', 'min:1'],
            'actif' => ['sometimes', 'boolean'],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
        ]);

        $context = array_merge($tariff?->getAttributes() ?? [], $data);
        if (! empty($context['classe_id'])) {
            $classe = Classe::query()->findOrFail($context['classe_id']);
            if ((int) $classe->annee_scolaire_id !== (int) $context['annee_scolaire_id']) {
                throw ValidationException::withMessages([
                    'classe_id' => 'La classe doit appartenir à l’année scolaire du tarif.',
                ]);
            }
            if (! empty($context['cycle_id']) && (int) $context['cycle_id'] !== (int) $classe->cycle_id) {
                throw ValidationException::withMessages([
                    'cycle_id' => 'Le cycle indiqué ne correspond pas à celui de la classe.',
                ]);
            }
            if (! empty($context['serie_id']) && (int) $context['serie_id'] !== (int) $classe->serie_id) {
                throw ValidationException::withMessages([
                    'serie_id' => 'La série indiquée ne correspond pas à celle de la classe.',
                ]);
            }
        }

        return $data;
    }

    private function applicableTariffs(Classe $classe, int $anneeScolaireId)
    {
        $tarifs = Tarif::query()
            ->with(['typeFrais:id,libelle', 'anneeScolaire:id,libelle', 'classe:id,nom', 'cycle:id,libelle', 'serie:id,libelle'])
            ->where('annee_scolaire_id', $anneeScolaireId)
            ->where('actif', true)
            ->where(fn (Builder $query) => $query->whereNull('classe_id')->orWhere('classe_id', $classe->id))
            ->where(fn (Builder $query) => $query->whereNull('cycle_id')->orWhere('cycle_id', $classe->cycle_id))
            ->where(fn (Builder $query) => $query->whereNull('serie_id')->orWhere('serie_id', $classe->serie_id))
            ->orderBy('id')
            ->get();

        return $tarifs
            ->groupBy('type_frais_id')
            ->map(fn ($groupe) => $groupe
                ->sortByDesc(fn (Tarif $tarif): int => ($tarif->classe_id ? 4 : 0)
                    + ($tarif->cycle_id ? 2 : 0)
                    + ($tarif->serie_id ? 1 : 0))
                ->first())
            ->values();
    }

    private function visibleInvoices(User $user): Builder
    {
        $query = Facture::query();
        $this->applyInvoiceVisibility($query, $user);

        return $query;
    }

    private function applyInvoiceVisibility(Builder $query, User $user): void
    {
        if ($user->role?->code !== 'parent' || $this->hasAnyPermission($user, ['facture.management'])) {
            return;
        }

        $parentId = $user->parentProfile()->value('id');
        if (! $parentId) {
            $query->whereRaw('1 = 0');

            return;
        }

        $eleveIds = DB::table('eleve_parent')->where('parent_id', $parentId)->pluck('eleve_id');
        $query->whereIn('eleve_id', $eleveIds);
    }

    private function factureData(Facture $facture): array
    {
        return [
            'id' => $facture->id,
            'numero' => $facture->numero,
            'eleve' => $facture->eleve ? [
                'id' => $facture->eleve->id,
                'matricule' => $facture->eleve->matricule,
                'nom' => $facture->eleve->nom,
                'prenom' => $facture->eleve->prenom,
            ] : null,
            'parent' => $facture->parent ? [
                'id' => $facture->parent->id,
                'nom' => $facture->parent->nom,
                'prenom' => $facture->parent->prenom,
            ] : null,
            'annee_scolaire' => $facture->anneeScolaire?->libelle,
            'date_facture' => $facture->date_facture?->format('Y-m-d'),
            'date_echeance' => $facture->date_echeance?->format('Y-m-d'),
            'montant_total' => $facture->montant_total,
            'montant_paye' => $facture->montant_paye,
            'montant_restant' => $facture->montantRestant(),
            'statut' => $facture->statut,
            'observation' => $facture->observation,
            'lignes' => $facture->relationLoaded('lignes') ? $facture->lignes->map(fn ($line): array => [
                'libelle' => $line->libelle,
                'quantite' => $line->quantite,
                'prix_unitaire' => $line->prix_unitaire,
                'montant' => $line->montant,
            ]) : [],
            'paiements' => $facture->relationLoaded('paiements')
                ? $facture->paiements->map(fn (Paiement $payment): array => $this->paiementData($payment))
                : [],
        ];
    }

    private function paiementData(Paiement $payment): array
    {
        return [
            'id' => $payment->id,
            'numero' => $payment->numero,
            'facture_id' => $payment->facture_id,
            'facture' => $payment->facture ? [
                'numero' => $payment->facture->numero,
                'eleve' => $payment->facture->eleve ? [
                    'nom' => $payment->facture->eleve->nom,
                    'prenom' => $payment->facture->eleve->prenom,
                    'matricule' => $payment->facture->eleve->matricule,
                ] : null,
            ] : null,
            'montant' => $payment->montant,
            'date_paiement' => $payment->date_paiement?->format('Y-m-d'),
            'mode_paiement' => $payment->mode_paiement,
            'reference' => $payment->reference,
            'payeur' => $payment->payeur,
            'statut' => $payment->statut,
            'utilisateur' => $payment->utilisateur
                ? trim($payment->utilisateur->prenom.' '.$payment->utilisateur->nom)
                : null,
        ];
    }

    private function depenseData(Depense $depense): array
    {
        return [
            'id' => $depense->id,
            'numero' => $depense->numero,
            'categorie' => $depense->categorie?->libelle,
            'beneficiaire' => $depense->beneficiaire,
            'montant' => $depense->montant,
            'date_depense' => $depense->date_depense?->format('Y-m-d'),
            'mode_paiement' => $depense->mode_paiement,
            'motif' => $depense->motif,
            'justificatif_nom' => $depense->justificatif_nom,
            'justificatif_url' => $depense->justificatif_chemin
                ? route('api.finance.expenses.attachment', $depense->id)
                : null,
            'utilisateur' => $depense->utilisateur
                ? trim($depense->utilisateur->prenom.' '.$depense->utilisateur->nom)
                : null,
            'statut' => $depense->statut,
        ];
    }

    private function hasPermission(User $user, string $permission): bool
    {
        return $user->role?->permissions()->where('code', $permission)->exists() ?? false;
    }

    private function hasAnyPermission(User $user, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($user, $permission)) {
                return true;
            }
        }

        return false;
    }
}
