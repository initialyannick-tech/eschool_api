<?php

namespace Modules\Reporting\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Admin\Models\User;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Models\AuditLog;
use Modules\Finance\Models\Facture;
use Modules\Finance\Models\Paiement;
use Modules\Finance\Services\EcheancierService;
use Modules\Finance\Services\SituationFinanciereService;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\CahierTexte;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\DocumentEleve;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\EmploiDuTemps;
use Modules\Pedagogie\Models\Evaluation;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\Note;
use Modules\Pedagogie\Models\Preinscription;
use Modules\Pedagogie\Models\Presence;
use Modules\Pedagogie\Services\InscriptionService;
use Modules\Reporting\Services\StatistiqueService;

/**
 * Tableaux de bord par profil (§10.1 et §19) : chaque section n'est renvoyée
 * qu'aux utilisateurs disposant des permissions correspondantes.
 */
class TableauDeBordController
{
    use ChecksPermissions;

    private const JOURS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

    public function __construct(
        private readonly StatistiqueService $statistiques,
        private readonly SituationFinanciereService $situation,
        private readonly EcheancierService $echeancier,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $annee = $this->statistiques->annee($request->integer('annee_scolaire_id') ?: null);
        $sections = [];

        if ($this->hasAnyPermission($user, ['dashboard.consulter', 'statistique.consulter']) && ! $this->isTeacher($user) && $this->restrictedStudentIds($user) === null) {
            $sections['direction'] = $this->direction($user, $annee);
        }
        if ($this->hasAnyPermission($user, ['inscription.management', 'preinscription.management', 'eleve.management', 'document_eleve.management'])) {
            $sections['administration'] = $this->administration($annee);
        }
        if ($this->isTeacher($user)) {
            $sections['enseignant'] = $this->enseignant($user);
        }
        if ($this->hasAnyPermission($user, ['facture.management', 'paiement.management', 'paiement.enregistrer'])) {
            $sections['comptable'] = $this->comptable();
        }
        if ($this->restrictedStudentIds($user) !== null) {
            $sections['famille'] = $this->famille($user);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'annee_scolaire' => $annee ? ['id' => $annee->id, 'libelle' => $annee->libelle] : null,
                'utilisateur' => trim($user->prenom.' '.$user->nom),
                'sections' => $sections,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function direction(User $user, ?AnneeScolaire $annee): array
    {
        if (! $annee) {
            return ['vide' => true];
        }
        $effectifs = $this->statistiques->effectifs($annee);
        $resultats = $this->statistiques->resultats($annee);
        $assiduite = $this->statistiques->assiduite($annee);
        $mois = $this->situation->situation(now()->startOfMonth(), now()->endOfMonth());
        $finances = $this->hasAnyPermission($user, ['statistique.financiere', 'facture.management', 'facture.consulter', 'paiement.management', 'depense.management']);

        return [
            'eleves' => $effectifs['global']['total'],
            'filles' => $effectifs['global']['filles'],
            'garcons' => $effectifs['global']['garcons'],
            'inscriptions' => $effectifs['inscriptions'],
            'reinscriptions' => $effectifs['reinscriptions'],
            'enseignants' => User::query()->whereHas('role', fn ($query) => $query->where('code', 'enseignant'))->where('status', User::ACTIVE)->count(),
            'classes' => Classe::query()->where('annee_scolaire_id', $annee->id)->where('actif', true)->count(),
            'effectifs_par_classe' => $effectifs['par_classe'],
            'moyenne_generale' => $resultats['moyenne_generale'],
            'taux_reussite' => $resultats['taux_reussite'],
            'reussite_par_matiere' => collect($resultats['par_matiere'])->take(8)->values(),
            'absences' => $assiduite['absences'],
            'retards' => $assiduite['retards'],
            'taux_absenteisme' => $assiduite['taux_absenteisme'],
            'finances' => $finances ? [
                'recettes_mois' => $mois['total_recettes'],
                'depenses_mois' => $mois['total_depenses'],
                'solde_mois' => $mois['solde'],
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function administration(?AnneeScolaire $annee): array
    {
        $preinscriptions = Preinscription::query()
            ->when($annee, fn ($query) => $query->where('annee_scolaire_id', $annee->id))
            ->whereNotIn('statut', ['affectee', 'rejetee'])
            ->get();

        return [
            'inscriptions_en_cours' => $preinscriptions->count(),
            'par_statut' => $preinscriptions->countBy('statut'),
            'dossiers_incomplets' => $preinscriptions->filter(fn (Preinscription $item) => $item->piecesManquantes() !== [])->count(),
            'eleves' => Eleve::query()->count(),
            'classes' => $annee ? Classe::query()->where('annee_scolaire_id', $annee->id)->count() : Classe::query()->count(),
            'documents' => DocumentEleve::query()->where('archive', false)->count(),
            'attestations_mois' => AuditLog::query()->where('action', 'export')->where('module', 'Administration')
                ->where('created_at', '>=', now()->startOfMonth())->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function enseignant(User $user): array
    {
        $today = Carbon::today();
        $jour = self::JOURS[$today->dayOfWeekIso];
        $cours = EmploiDuTemps::query()->where('enseignant_id', $user->id)->where('actif', true)->where('jour_semaine', $jour)
            ->with(['classe:id,nom', 'matiere:id,libelle', 'salle:id,nom'])->orderBy('heure_debut')->get();
        $appelsFaits = Presence::query()->whereIn('emploi_du_temps_id', $cours->pluck('id'))->whereDate('date', $today)->distinct()->pluck('emploi_du_temps_id');
        $cahierFait = CahierTexte::query()->where('enseignant_id', $user->id)->whereDate('date_seance', $today)->pluck('emploi_du_temps_id');
        $evaluations = Evaluation::query()->where('cree_par_id', $user->id)->with(['classe:id,nom', 'matiere:id,libelle'])->withCount('notes')
            ->latest('date_evaluation')->limit(10)->get();
        $effectifs = Inscription::query()->whereIn('classe_id', $evaluations->pluck('classe_id')->unique())
            ->whereIn('statut', InscriptionService::STATUTS_ACTIFS)->selectRaw('classe_id, COUNT(*) as total')->groupBy('classe_id')->pluck('total', 'classe_id');

        return [
            'cours_du_jour' => $cours->map(fn (EmploiDuTemps $slot): array => [
                'id' => $slot->id,
                'heure_debut' => substr((string) $slot->heure_debut, 0, 5),
                'heure_fin' => substr((string) $slot->heure_fin, 0, 5),
                'classe' => $slot->classe?->nom,
                'matiere' => $slot->matiere?->libelle,
                'salle' => $slot->salle?->nom,
                'appel_fait' => $appelsFaits->contains($slot->id),
                'cahier_fait' => $cahierFait->contains($slot->id),
            ])->values(),
            'classes' => EmploiDuTemps::query()->where('enseignant_id', $user->id)->where('actif', true)->distinct()->count('classe_id'),
            'notes_a_saisir' => $evaluations->filter(fn (Evaluation $evaluation) => $evaluation->notes_count < ($effectifs[$evaluation->classe_id] ?? 0))
                ->map(fn (Evaluation $evaluation): array => [
                    'evaluation' => $evaluation->libelle,
                    'classe' => $evaluation->classe?->nom,
                    'matiere' => $evaluation->matiere?->libelle,
                    'date' => $evaluation->date_evaluation?->format('Y-m-d'),
                    'saisies' => $evaluation->notes_count,
                    'attendues' => (int) ($effectifs[$evaluation->classe_id] ?? 0),
                ])->values(),
            'absences_a_saisir' => $cours->reject(fn (EmploiDuTemps $slot) => $appelsFaits->contains($slot->id))->count(),
            'seances_sans_cahier_semaine' => max(0, EmploiDuTemps::query()->where('enseignant_id', $user->id)->where('actif', true)->count()
                - CahierTexte::query()->where('enseignant_id', $user->id)->whereBetween('date_seance', [$today->copy()->startOfWeek()->toDateString(), $today->toDateString()])->count()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function comptable(): array
    {
        $today = Carbon::today();
        $factures = Facture::query()->where('statut', '!=', 'annulee')->get(['id', 'statut', 'montant_total', 'montant_paye']);
        $mois = $this->situation->situation(now()->startOfMonth(), now()->endOfMonth());
        $enRetard = Facture::query()->whereHas('echeances')->where('statut', '!=', 'annulee')->get()
            ->flatMap(fn (Facture $facture) => $this->echeancier->suivi($facture))->where('statut', 'en_retard');

        return [
            'paiements_du_jour' => (int) Paiement::query()->where('statut', 'valide')->whereDate('date_paiement', $today)->sum('montant'),
            'nombre_paiements_du_jour' => Paiement::query()->where('statut', 'valide')->whereDate('date_paiement', $today)->count(),
            'factures' => $factures->count(),
            'factures_par_statut' => $factures->countBy('statut'),
            'impayes' => $factures->whereIn('statut', ['impayee', 'partiellement_payee'])->count(),
            'montant_impayes' => (int) $factures->sum(fn (Facture $facture) => $facture->montantRestant()),
            'echeances_en_retard' => $enRetard->count(),
            'montant_echeances_en_retard' => (int) $enRetard->sum('reste'),
            'recettes_mois' => $mois['total_recettes'],
            'depenses_mois' => $mois['total_depenses'],
            'solde_mois' => $mois['solde'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function famille(User $user): array
    {
        $eleves = Eleve::query()->whereIn('id', $this->restrictedStudentIds($user))->get();

        return [
            'enfants' => $eleves->map(function (Eleve $eleve): array {
                $inscription = Inscription::query()->where('eleve_id', $eleve->id)->whereIn('statut', InscriptionService::STATUTS_ACTIFS)
                    ->with('classe:id,nom')->latest('date_inscription')->first();
                $notes = Note::query()->where('eleve_id', $eleve->id)->where('statut', 'valide')
                    ->with('evaluation.matiere:id,libelle')->latest()->limit(5)->get();
                $factures = Facture::query()->where('eleve_id', $eleve->id)->where('statut', '!=', 'annulee')->get();

                return [
                    'id' => $eleve->id,
                    'nom' => trim($eleve->prenom.' '.$eleve->nom),
                    'classe' => $inscription?->classe?->nom,
                    'dernieres_notes' => $notes->map(fn (Note $note): array => [
                        'matiere' => $note->evaluation?->matiere?->libelle,
                        'valeur' => (float) $note->valeur,
                        'bareme' => (float) $note->evaluation?->bareme,
                    ])->values(),
                    'absences' => Presence::query()->where('eleve_id', $eleve->id)->whereIn('statut', ['absent_justifie', 'absent_non_justifie'])->count(),
                    'retards' => Presence::query()->where('eleve_id', $eleve->id)->where('statut', 'retard')->count(),
                    'reste_a_payer' => (int) $factures->sum(fn (Facture $facture) => $facture->montantRestant()),
                ];
            })->values(),
        ];
    }
}
