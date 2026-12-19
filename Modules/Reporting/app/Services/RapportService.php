<?php

namespace Modules\Reporting\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Finance\Models\BourseBeneficiaire;
use Modules\Finance\Models\Depense;
use Modules\Finance\Models\Facture;
use Modules\Finance\Models\Paiement;
use Modules\Finance\Services\SituationFinanciereService;
use Modules\Orientation\Models\Orientation;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\Bulletin;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\Note;
use Modules\Pedagogie\Models\Presence;
use Modules\Pedagogie\Services\InscriptionService;

/**
 * Rapports (§10.4) : définitions, permissions et construction des lignes.
 */
class RapportService
{
    public function __construct(private readonly SituationFinanciereService $situation) {}

    /**
     * Catalogue des rapports : titre, permissions d'accès et filtres disponibles.
     *
     * @return array<string, array{titre: string, groupe: string, permissions: array<int, string>, filtres: array<int, string>}>
     */
    public function catalogue(): array
    {
        $scolaire = ['rapport.consulter', 'statistique.scolaire', 'eleve.management', 'eleve.consulter'];
        $financier = ['rapport.consulter', 'statistique.financiere', 'facture.management', 'paiement.management', 'depense.management'];

        return [
            'eleves' => ['titre' => 'Liste des élèves', 'groupe' => 'Administration', 'permissions' => $scolaire, 'filtres' => ['annee_scolaire_id', 'classe_id']],
            'inscrits' => ['titre' => 'Liste des inscrits', 'groupe' => 'Administration', 'permissions' => [...$scolaire, 'inscription.management', 'inscription.consulter'], 'filtres' => ['annee_scolaire_id', 'classe_id']],
            'classes' => ['titre' => 'Liste des classes', 'groupe' => 'Administration', 'permissions' => [...$scolaire, 'classe.management', 'classe.consulter'], 'filtres' => ['annee_scolaire_id']],
            'absences' => ['titre' => 'Rapport d’absences', 'groupe' => 'Pédagogie', 'permissions' => [...$scolaire, 'absence.management', 'absence.consulter'], 'filtres' => ['annee_scolaire_id', 'classe_id', 'date_debut', 'date_fin']],
            'notes' => ['titre' => 'Rapport de notes', 'groupe' => 'Pédagogie', 'permissions' => [...$scolaire, 'note.management', 'note.consulter'], 'filtres' => ['annee_scolaire_id', 'classe_id', 'date_debut', 'date_fin']],
            'resultats' => ['titre' => 'Rapport de résultats', 'groupe' => 'Pédagogie', 'permissions' => [...$scolaire, 'bulletin.management', 'bulletin.consulter'], 'filtres' => ['annee_scolaire_id', 'classe_id']],
            'paiements' => ['titre' => 'État des paiements', 'groupe' => 'Finance', 'permissions' => [...$financier, 'paiement.consulter'], 'filtres' => ['date_debut', 'date_fin']],
            'impayes' => ['titre' => 'État des impayés', 'groupe' => 'Finance', 'permissions' => [...$financier, 'facture.consulter'], 'filtres' => ['annee_scolaire_id', 'classe_id']],
            'depenses' => ['titre' => 'Rapport des dépenses', 'groupe' => 'Finance', 'permissions' => [...$financier, 'depense.consulter'], 'filtres' => ['date_debut', 'date_fin']],
            'financier' => ['titre' => 'Rapport financier', 'groupe' => 'Finance', 'permissions' => $financier, 'filtres' => ['date_debut', 'date_fin']],
            'boursiers' => ['titre' => 'Liste des boursiers', 'groupe' => 'Finance', 'permissions' => ['rapport.consulter', 'bourse.management', 'bourse.beneficiaires'], 'filtres' => ['annee_scolaire_id']],
            'orientation' => ['titre' => 'Rapport d’orientation', 'groupe' => 'Orientation', 'permissions' => ['rapport.consulter', 'orientation.management', 'orientation.valider', 'orientation.3e', 'orientation.5e', 'orientation.terminale'], 'filtres' => ['annee_scolaire_id']],
        ];
    }

    /**
     * @param  array<string, mixed>  $filtres
     * @return array{titre: string, colonnes: array<int, string>, lignes: Collection<int, array<int, mixed>>, sous_titre: string}
     */
    public function build(string $type, array $filtres): array
    {
        $definition = $this->catalogue()[$type];
        [$colonnes, $lignes] = match ($type) {
            'eleves' => $this->eleves($filtres),
            'inscrits' => $this->inscrits($filtres),
            'classes' => $this->classes($filtres),
            'absences' => $this->absences($filtres),
            'notes' => $this->notes($filtres),
            'resultats' => $this->resultats($filtres),
            'paiements' => $this->paiements($filtres),
            'impayes' => $this->impayes($filtres),
            'depenses' => $this->depenses($filtres),
            'financier' => $this->financier($filtres),
            'boursiers' => $this->boursiers($filtres),
            'orientation' => $this->orientation($filtres),
        };

        return ['titre' => $definition['titre'], 'colonnes' => $colonnes, 'lignes' => $lignes->values(), 'sous_titre' => $this->sousTitre($filtres)];
    }

    private function inscriptionsQuery(array $filtres): Builder
    {
        return Inscription::query()
            ->whereIn('statut', InscriptionService::STATUTS_ACTIFS)
            ->when($filtres['annee_scolaire_id'] ?? null, fn (Builder $query, $id) => $query->where('annee_scolaire_id', $id))
            ->when($filtres['classe_id'] ?? null, fn (Builder $query, $id) => $query->where('classe_id', $id));
    }

    private function eleves(array $filtres): array
    {
        $classes = $this->inscriptionsQuery($filtres)->with('classe:id,nom')->get()->keyBy('eleve_id');
        $eleves = Eleve::query()
            ->when(($filtres['classe_id'] ?? null) || ($filtres['annee_scolaire_id'] ?? null), fn (Builder $query) => $query->whereIn('id', $classes->keys()))
            ->orderBy('nom')->orderBy('prenom')->get();

        return [
            ['Matricule', 'Nom', 'Prénom', 'Sexe', 'Date de naissance', 'Lieu de naissance', 'Statut', 'Classe'],
            $eleves->map(fn (Eleve $eleve): array => [
                $eleve->matricule, $eleve->nom, $eleve->prenom, $eleve->sexe, $eleve->date_naissance?->format('d/m/Y'),
                $eleve->lieu_naissance, $eleve->statut, $classes->get($eleve->id)?->classe?->nom,
            ]),
        ];
    }

    private function inscrits(array $filtres): array
    {
        $inscriptions = $this->inscriptionsQuery($filtres)->with(['eleve:id,matricule,nom,prenom,sexe', 'classe:id,nom', 'anneeScolaire:id,libelle'])->get()
            ->sortBy(fn (Inscription $item) => ($item->classe?->nom ?? '').' '.$item->eleve?->nom);

        return [
            ['N° inscription', 'Matricule', 'Élève', 'Sexe', 'Classe', 'Année', 'Type', 'Statut', 'Date'],
            $inscriptions->map(fn (Inscription $item): array => [
                $item->numero, $item->eleve?->matricule, trim(($item->eleve?->nom ?? '').' '.($item->eleve?->prenom ?? '')), $item->eleve?->sexe,
                $item->classe?->nom, $item->anneeScolaire?->libelle, $item->type === 'reinscription' ? 'Réinscription' : 'Inscription', $item->statut,
                $item->date_inscription?->format('d/m/Y'),
            ]),
        ];
    }

    private function classes(array $filtres): array
    {
        $classes = Classe::query()
            ->when($filtres['annee_scolaire_id'] ?? null, fn (Builder $query, $id) => $query->where('annee_scolaire_id', $id))
            ->with(['niveau:id,libelle', 'cycle:id,libelle', 'serie:id,libelle', 'professeurPrincipal:id,nom,prenom', 'anneeScolaire:id,libelle',
                'inscriptions' => fn ($query) => $query->whereIn('statut', InscriptionService::STATUTS_ACTIFS)->with('eleve:id,sexe')])
            ->orderBy('nom')->get();

        return [
            ['Classe', 'Année', 'Niveau', 'Cycle', 'Série', 'Capacité', 'Effectif', 'Filles', 'Garçons', 'Professeur principal'],
            $classes->map(fn (Classe $classe): array => [
                $classe->nom, $classe->anneeScolaire?->libelle, $classe->niveau?->libelle, $classe->cycle?->libelle, $classe->serie?->libelle, $classe->capacite,
                $classe->inscriptions->count(),
                $classe->inscriptions->filter(fn ($item) => $item->eleve?->sexe === 'feminin')->count(),
                $classe->inscriptions->filter(fn ($item) => $item->eleve?->sexe === 'masculin')->count(),
                $classe->professeurPrincipal ? trim($classe->professeurPrincipal->prenom.' '.$classe->professeurPrincipal->nom) : null,
            ]),
        ];
    }

    private function absences(array $filtres): array
    {
        $presences = Presence::query()
            ->where('statut', '!=', 'present')
            ->when($filtres['annee_scolaire_id'] ?? null, fn (Builder $query, $id) => $query->where('annee_scolaire_id', $id))
            ->when($filtres['classe_id'] ?? null, fn (Builder $query, $id) => $query->where('classe_id', $id))
            ->when($filtres['date_debut'] ?? null, fn (Builder $query, $date) => $query->whereDate('date', '>=', $date))
            ->when($filtres['date_fin'] ?? null, fn (Builder $query, $date) => $query->whereDate('date', '<=', $date))
            ->with(['eleve:id,matricule,nom,prenom', 'classe:id,nom', 'matiere:id,libelle'])
            ->orderByDesc('date')->get();
        $libelles = ['absent_justifie' => 'Absence justifiée', 'absent_non_justifie' => 'Absence non justifiée', 'retard' => 'Retard'];

        return [
            ['Date', 'Heure', 'Matricule', 'Élève', 'Classe', 'Matière', 'Type', 'Retard (min)', 'Motif', 'Justification', 'Observation'],
            $presences->map(fn (Presence $item): array => [
                $item->date?->format('d/m/Y'), $item->heure, $item->eleve?->matricule, trim(($item->eleve?->nom ?? '').' '.($item->eleve?->prenom ?? '')),
                $item->classe?->nom, $item->matiere?->libelle, $libelles[$item->statut] ?? $item->statut, $item->minutes_retard,
                $item->motif, $item->justification, $item->observation,
            ]),
        ];
    }

    private function notes(array $filtres): array
    {
        $notes = Note::query()
            ->where('statut', 'valide')
            ->whereHas('evaluation', fn (Builder $query) => $query
                ->when($filtres['annee_scolaire_id'] ?? null, fn (Builder $q, $id) => $q->where('annee_scolaire_id', $id))
                ->when($filtres['classe_id'] ?? null, fn (Builder $q, $id) => $q->where('classe_id', $id))
                ->when($filtres['date_debut'] ?? null, fn (Builder $q, $date) => $q->whereDate('date_evaluation', '>=', $date))
                ->when($filtres['date_fin'] ?? null, fn (Builder $q, $date) => $q->whereDate('date_evaluation', '<=', $date)))
            ->with(['eleve:id,matricule,nom,prenom', 'evaluation:id,libelle,type,periode,date_evaluation,bareme,coefficient,classe_id,matiere_id', 'evaluation.classe:id,nom', 'evaluation.matiere:id,libelle'])
            ->get()
            ->sortBy(fn (Note $note) => ($note->evaluation?->classe?->nom ?? '').' '.($note->evaluation?->date_evaluation?->format('Y-m-d') ?? '').' '.$note->eleve?->nom);

        return [
            ['Date', 'Classe', 'Matière', 'Évaluation', 'Période', 'Matricule', 'Élève', 'Note', 'Barème', 'Sur 20'],
            $notes->map(fn (Note $note): array => [
                $note->evaluation?->date_evaluation?->format('d/m/Y'), $note->evaluation?->classe?->nom, $note->evaluation?->matiere?->libelle,
                $note->evaluation?->libelle, $note->evaluation?->periode, $note->eleve?->matricule,
                trim(($note->eleve?->nom ?? '').' '.($note->eleve?->prenom ?? '')), (float) $note->valeur, (float) $note->evaluation?->bareme,
                $note->evaluation?->bareme ? round((float) $note->valeur / (float) $note->evaluation->bareme * 20, 2) : null,
            ]),
        ];
    }

    private function resultats(array $filtres): array
    {
        $bulletins = Bulletin::query()
            ->where('statut', 'valide')
            ->when($filtres['annee_scolaire_id'] ?? null, fn (Builder $query, $id) => $query->where('annee_scolaire_id', $id))
            ->when($filtres['classe_id'] ?? null, fn (Builder $query, $id) => $query->where('classe_id', $id))
            ->with(['eleve:id,matricule,nom,prenom', 'classe:id,nom'])
            ->orderBy('classe_id')->orderBy('periode')->orderBy('rang')->get();

        return [
            ['Classe', 'Période', 'Rang', 'Matricule', 'Élève', 'Moyenne générale', 'Décision', 'Statut du bulletin'],
            $bulletins->map(fn (Bulletin $item): array => [
                $item->classe?->nom, $item->periode, $item->rang, $item->eleve?->matricule, trim(($item->eleve?->nom ?? '').' '.($item->eleve?->prenom ?? '')),
                $item->moyenne_generale !== null ? (float) $item->moyenne_generale : null, $item->decision, $item->statut,
            ]),
        ];
    }

    private function paiements(array $filtres): array
    {
        $paiements = Paiement::query()
            ->when($filtres['date_debut'] ?? null, fn (Builder $query, $date) => $query->whereDate('date_paiement', '>=', $date))
            ->when($filtres['date_fin'] ?? null, fn (Builder $query, $date) => $query->whereDate('date_paiement', '<=', $date))
            ->with(['facture:id,numero,eleve_id', 'facture.eleve:id,matricule,nom,prenom', 'utilisateur:id,nom,prenom'])
            ->orderByDesc('date_paiement')->get();

        return [
            ['Reçu', 'Date', 'Facture', 'Matricule', 'Élève', 'Payeur', 'Montant', 'Mode', 'Référence', 'Statut', 'Enregistré par'],
            $paiements->map(fn (Paiement $item): array => [
                $item->numero, $item->date_paiement?->format('d/m/Y'), $item->facture?->numero, $item->facture?->eleve?->matricule,
                trim(($item->facture?->eleve?->nom ?? '').' '.($item->facture?->eleve?->prenom ?? '')), $item->payeur, (int) $item->montant,
                $item->mode_paiement, $item->reference, $item->statut, $item->utilisateur ? trim($item->utilisateur->prenom.' '.$item->utilisateur->nom) : null,
            ]),
        ];
    }

    private function impayes(array $filtres): array
    {
        $eleveIds = ($filtres['classe_id'] ?? null) ? $this->inscriptionsQuery($filtres)->pluck('eleve_id') : null;
        $factures = Facture::query()
            ->whereIn('statut', ['impayee', 'partiellement_payee'])
            ->when($filtres['annee_scolaire_id'] ?? null, fn (Builder $query, $id) => $query->where('annee_scolaire_id', $id))
            ->when($eleveIds, fn (Builder $query) => $query->whereIn('eleve_id', $eleveIds))
            ->with(['eleve:id,matricule,nom,prenom', 'parent:id,nom,prenom,telephone', 'anneeScolaire:id,libelle'])
            ->orderBy('date_echeance')->get();

        return [
            ['Facture', 'Année', 'Matricule', 'Élève', 'Responsable', 'Téléphone', 'Total', 'Payé', 'Reste', 'Échéance'],
            $factures->map(fn (Facture $item): array => [
                $item->numero, $item->anneeScolaire?->libelle, $item->eleve?->matricule, trim(($item->eleve?->nom ?? '').' '.($item->eleve?->prenom ?? '')),
                $item->parent ? trim($item->parent->prenom.' '.$item->parent->nom) : null, $item->parent?->telephone,
                (int) $item->montant_total, (int) $item->montant_paye, $item->montantRestant(), $item->date_echeance?->format('d/m/Y'),
            ]),
        ];
    }

    private function depenses(array $filtres): array
    {
        $depenses = Depense::query()
            ->when($filtres['date_debut'] ?? null, fn (Builder $query, $date) => $query->whereDate('date_depense', '>=', $date))
            ->when($filtres['date_fin'] ?? null, fn (Builder $query, $date) => $query->whereDate('date_depense', '<=', $date))
            ->with(['categorie:id,libelle', 'utilisateur:id,nom,prenom'])
            ->orderByDesc('date_depense')->get();

        return [
            ['Numéro', 'Date', 'Catégorie', 'Bénéficiaire', 'Motif', 'Montant', 'Mode', 'Statut', 'Saisi par'],
            $depenses->map(fn (Depense $item): array => [
                $item->numero, $item->date_depense?->format('d/m/Y'), $item->categorie?->libelle, $item->beneficiaire, $item->motif,
                (int) $item->montant, $item->mode_paiement, $item->statut, $item->utilisateur ? trim($item->utilisateur->prenom.' '.$item->utilisateur->nom) : null,
            ]),
        ];
    }

    private function financier(array $filtres): array
    {
        [$debut, $fin] = $this->situation->range('personnalisee', null, $filtres['date_debut'] ?? now()->startOfYear()->toDateString(), $filtres['date_fin'] ?? now()->toDateString());
        $data = $this->situation->situation($debut, $fin);
        $libelles = [
            'inscriptions' => 'Inscriptions', 'scolarite' => 'Scolarité', 'examens' => 'Examens', 'autres' => 'Autres recettes',
            'salaires' => 'Salaires', 'vacations' => 'Vacations', 'fournitures' => 'Fournitures', 'fonctionnement' => 'Fonctionnement',
        ];
        $lignes = collect();
        foreach ($data['recettes'] as $nature => $montant) {
            $lignes->push(['Recette', $libelles[$nature] ?? $nature, $montant]);
        }
        $lignes->push(['Total', 'Total des recettes', $data['total_recettes']]);
        foreach ($data['depenses'] as $nature => $montant) {
            $lignes->push(['Dépense', $nature === 'autres' ? 'Autres dépenses' : ($libelles[$nature] ?? $nature), $montant]);
        }
        $lignes->push(['Total', 'Total des dépenses', $data['total_depenses']]);
        $lignes->push(['Solde', 'Recettes − dépenses', $data['solde']]);

        return [['Nature', 'Poste', 'Montant'], $lignes];
    }

    private function boursiers(array $filtres): array
    {
        if (! class_exists(BourseBeneficiaire::class)) {
            return [['Information'], collect()];
        }
        $items = BourseBeneficiaire::query()
            ->where('statut', 'valide')
            ->whereHas('bourse', fn (Builder $query) => $query->when($filtres['annee_scolaire_id'] ?? null, fn (Builder $q, $id) => $q->where('annee_scolaire_id', $id)))
            ->with(['bourse:id,libelle,annee_scolaire_id', 'eleve:id,matricule,nom,prenom,sexe'])
            ->get();

        return [
            ['Bourse', 'Matricule', 'Élève', 'Sexe', 'Moyenne de référence', 'Montant accordé', 'Validé le'],
            $items->map(fn ($item): array => [
                $item->bourse?->libelle, $item->eleve?->matricule, trim(($item->eleve?->nom ?? '').' '.($item->eleve?->prenom ?? '')), $item->eleve?->sexe,
                $item->moyenne_reference, $item->montant_accorde, $item->valide_le?->format('d/m/Y'),
            ]),
        ];
    }

    private function orientation(array $filtres): array
    {
        if (! class_exists(Orientation::class)) {
            return [['Information'], collect()];
        }
        $items = Orientation::query()
            ->whereHas('campagne', fn (Builder $query) => $query->when($filtres['annee_scolaire_id'] ?? null, fn (Builder $q, $id) => $q->where('annee_scolaire_id', $id)))
            ->with(['campagne:id,libelle,palier', 'eleve:id,matricule,nom,prenom', 'classe:id,nom', 'choix'])
            ->get()
            ->sortBy(fn ($item) => ($item->campagne?->palier ?? '').' '.($item->classe?->nom ?? '').' '.$item->eleve?->nom);

        return [
            ['Campagne', 'Classe', 'Matricule', 'Élève', 'Moyenne', 'Vœux', 'Proposition', 'Avis famille', 'Décision finale'],
            $items->map(fn ($item): array => [
                $item->campagne?->libelle, $item->classe?->nom, $item->eleve?->matricule, trim(($item->eleve?->nom ?? '').' '.($item->eleve?->prenom ?? '')),
                $item->moyenne_annuelle, $item->choix->pluck('filiere')->join(' > '), $item->proposition, $item->avis_famille, $item->decision_finale,
            ]),
        ];
    }

    private function sousTitre(array $filtres): string
    {
        $parts = [];
        if ($filtres['annee_scolaire_id'] ?? null) {
            $parts[] = 'Année '.(AnneeScolaire::query()->whereKey($filtres['annee_scolaire_id'])->value('libelle') ?? '');
        }
        if ($filtres['classe_id'] ?? null) {
            $parts[] = 'Classe '.(Classe::query()->whereKey($filtres['classe_id'])->value('nom') ?? '');
        }
        if (($filtres['date_debut'] ?? null) || ($filtres['date_fin'] ?? null)) {
            $parts[] = 'Du '.(isset($filtres['date_debut']) ? Carbon::parse($filtres['date_debut'])->format('d/m/Y') : '…')
                .' au '.(isset($filtres['date_fin']) ? Carbon::parse($filtres['date_fin'])->format('d/m/Y') : '…');
        }

        return implode(' · ', $parts);
    }
}
