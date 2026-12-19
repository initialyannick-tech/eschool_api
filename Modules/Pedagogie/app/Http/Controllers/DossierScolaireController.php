<?php

namespace Modules\Pedagogie\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\User;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\AuditLogger;
use Modules\Orientation\Models\Orientation;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\Bulletin;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\EvenementDisciplinaire;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\Note;
use Modules\Pedagogie\Models\Presence;
use Modules\Pedagogie\Services\InscriptionService;

/**
 * Dossier scolaire (§6.5) : parcours, résultats, assiduité, carte scolaire (§6.6)
 * et données des attestations (§6.7).
 */
class DossierScolaireController
{
    use ChecksPermissions;

    private const CONSULTER = [
        'dossier_scolaire.management', 'dossier_scolaire.consulter', 'eleve.management', 'eleve.consulter',
    ];

    private const DOCUMENTS = [
        'carte_scolaire.management', 'carte_scolaire.generer', 'dossier_scolaire.management', 'inscription.management', 'eleve.management',
    ];

    /**
     * Parcours complet de l'élève : années, classes, résultats, décisions et assiduité.
     */
    public function parcours(Request $request, int $eleveId): JsonResponse
    {
        $eleve = $this->accessibleStudent($request->user(), $eleveId, self::CONSULTER);

        $inscriptions = Inscription::query()
            ->where('eleve_id', $eleve->id)
            ->with(['classe:id,nom,cycle_id,niveau_id,serie_id', 'classe.cycle:id,libelle', 'classe.niveau:id,libelle', 'classe.serie:id,libelle', 'anneeScolaire:id,libelle,annee_debut'])
            ->get()
            ->sortByDesc(fn (Inscription $inscription) => $inscription->anneeScolaire?->annee_debut)
            ->values();
        $bulletins = Bulletin::query()->where('eleve_id', $eleve->id)->where('statut', 'valide')->orderBy('date_debut')->get()->groupBy('annee_scolaire_id');
        $presences = Presence::query()->where('eleve_id', $eleve->id)->where('statut', '!=', 'present')
            ->with('matiere:id,libelle')->orderByDesc('date')->get();
        $notes = Note::query()->where('eleve_id', $eleve->id)->where('statut', 'valide')
            ->with(['evaluation:id,libelle,type,periode,date_evaluation,bareme,matiere_id,annee_scolaire_id', 'evaluation.matiere:id,libelle'])
            ->latest()->limit(30)->get();

        return response()->json([
            'success' => true,
            'data' => [
                'eleve' => [
                    'id' => $eleve->id,
                    'matricule' => $eleve->matricule,
                    'nom' => $eleve->nom,
                    'prenom' => $eleve->prenom,
                    'statut' => $eleve->statut,
                    'photo' => $this->photoDataUri($eleve),
                ],
                'annees' => $inscriptions->map(function (Inscription $inscription) use ($bulletins, $presences): array {
                    $anneeBulletins = $bulletins->get($inscription->annee_scolaire_id, collect());
                    $dernier = $anneeBulletins->last();
                    $presencesAnnee = $presences->where('annee_scolaire_id', $inscription->annee_scolaire_id);

                    return [
                        'inscription_id' => $inscription->id,
                        'numero' => $inscription->numero,
                        'type' => $inscription->type,
                        'statut' => $inscription->statut,
                        'date_inscription' => $inscription->date_inscription?->format('Y-m-d'),
                        'annee_scolaire_id' => $inscription->annee_scolaire_id,
                        'annee_scolaire' => $inscription->anneeScolaire?->libelle,
                        'classe' => $inscription->classe?->nom,
                        'niveau' => $inscription->classe?->niveau?->libelle,
                        'cycle' => $inscription->classe?->cycle?->libelle,
                        'serie' => $inscription->classe?->serie?->libelle,
                        'moyenne' => $dernier?->moyenne_generale,
                        'decision' => $dernier?->decision,
                        'bulletins' => $anneeBulletins->map(fn (Bulletin $bulletin): array => [
                            'id' => $bulletin->id,
                            'periode' => $bulletin->periode,
                            'moyenne_generale' => $bulletin->moyenne_generale,
                            'rang' => $bulletin->rang,
                            'decision' => $bulletin->decision,
                            'statut' => $bulletin->statut,
                        ])->values(),
                        'assiduite' => [
                            'absences_justifiees' => $presencesAnnee->where('statut', 'absent_justifie')->count(),
                            'absences_non_justifiees' => $presencesAnnee->where('statut', 'absent_non_justifie')->count(),
                            'retards' => $presencesAnnee->where('statut', 'retard')->count(),
                            'minutes_retard' => (int) $presencesAnnee->where('statut', 'retard')->sum('minutes_retard'),
                        ],
                    ];
                }),
                'absences' => $presences->take(50)->map(fn (Presence $presence): array => [
                    'id' => $presence->id,
                    'date' => $presence->date?->format('Y-m-d'),
                    'statut' => $presence->statut,
                    'minutes_retard' => $presence->minutes_retard,
                    'heure' => $presence->heure,
                    'motif' => $presence->motif,
                    'justification' => $presence->justification,
                    'observation' => $presence->observation,
                    'matiere' => $presence->matiere?->libelle,
                ])->values(),
                'notes' => $notes->map(fn (Note $note): array => [
                    'id' => $note->id,
                    'valeur' => $note->valeur,
                    'bareme' => $note->evaluation?->bareme,
                    'evaluation' => $note->evaluation?->libelle,
                    'type' => $note->evaluation?->type,
                    'periode' => $note->evaluation?->periode,
                    'date' => $note->evaluation?->date_evaluation?->format('Y-m-d'),
                    'matiere' => $note->evaluation?->matiere?->libelle,
                ])->values(),
                'suivi' => $this->complements($eleve),
            ],
        ]);
    }

    /**
     * Données de la carte scolaire d'un élève pour une année.
     */
    public function carte(Request $request, int $eleveId): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::DOCUMENTS);
        $data = $request->validate(['annee_scolaire_id' => ['nullable', 'integer', 'exists:annees_scolaires,id']]);
        $eleve = Eleve::query()->findOrFail($eleveId);
        $inscription = $this->enrollmentFor($eleve, $data['annee_scolaire_id'] ?? null);
        abort_unless($inscription, 422, 'Aucune inscription trouvée pour générer la carte scolaire.');
        AuditLogger::log('export', 'Administration', 'Génération de la carte scolaire', $eleve, [], [], $eleve->matricule);

        return response()->json(['success' => true, 'data' => $this->cardData($eleve, $inscription)]);
    }

    /**
     * Cartes scolaires de tous les élèves d'une classe.
     */
    public function cartesClasse(Request $request, int $classeId): JsonResponse
    {
        $this->authorizeAny($request->user(), self::DOCUMENTS);
        $classe = Classe::query()->findOrFail($classeId);
        $inscriptions = Inscription::query()
            ->where('classe_id', $classe->id)
            ->whereIn('statut', InscriptionService::STATUTS_ACTIFS)
            ->with(['eleve', 'classe:id,nom', 'anneeScolaire:id,libelle'])
            ->get()
            ->sortBy(fn (Inscription $inscription) => $inscription->eleve?->nom.' '.$inscription->eleve?->prenom);
        AuditLogger::log('export', 'Administration', "Génération des cartes scolaires de la classe {$classe->nom}", $classe, [], [], $classe->nom);

        return response()->json([
            'success' => true,
            'data' => $inscriptions->map(fn (Inscription $inscription): array => $this->cardData($inscription->eleve, $inscription))->values(),
        ]);
    }

    /**
     * Données nécessaires aux attestations et certificats (§6.7).
     */
    public function attestation(Request $request, int $eleveId): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, [...self::DOCUMENTS, 'dossier_scolaire.consulter']);
        $data = $request->validate([
            'annee_scolaire_id' => ['nullable', 'integer', 'exists:annees_scolaires,id'],
            'type' => ['nullable', 'string', 'max:40'],
        ]);
        $eleve = Eleve::query()->findOrFail($eleveId);
        $inscription = $this->enrollmentFor($eleve, $data['annee_scolaire_id'] ?? null);
        $absences = $inscription
            ? Presence::query()->where('eleve_id', $eleve->id)->where('annee_scolaire_id', $inscription->annee_scolaire_id)
                ->whereIn('statut', ['absent_justifie', 'absent_non_justifie'])->count()
            : null;
        AuditLogger::log('export', 'Administration', 'Génération d’un document : '.($data['type'] ?? 'attestation'), $eleve, [], [], $eleve->matricule);

        return response()->json([
            'success' => true,
            'data' => [
                'eleve' => [
                    'nom' => $eleve->nom,
                    'prenom' => $eleve->prenom,
                    'matricule' => $eleve->matricule,
                    'sexe' => $eleve->sexe,
                    'date_naissance' => $eleve->date_naissance?->format('Y-m-d'),
                    'lieu_naissance' => $eleve->lieu_naissance,
                    'nationalite' => $eleve->nationalite,
                ],
                'annee_scolaire' => $inscription?->anneeScolaire?->libelle,
                'classe' => $inscription?->classe?->nom,
                'numero' => $inscription?->numero,
                'date_inscription' => $inscription?->date_inscription?->format('Y-m-d'),
                'absences' => $absences,
            ],
        ]);
    }

    public function uploadPhoto(Request $request, int $eleveId): JsonResponse
    {
        $this->authorizeAny($request->user(), ['eleve.management', 'eleve.modifier', 'dossier_scolaire.management', 'carte_scolaire.management']);
        $eleve = Eleve::query()->findOrFail($eleveId);
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072']]);
        $path = $request->file('photo')->store('photos-eleves', 'local');
        $ancien = $eleve->photo;
        $eleve->update(['photo' => $path]);
        if ($ancien && $ancien !== $path && Storage::disk('local')->exists($ancien)) {
            Storage::disk('local')->delete($ancien);
        }

        return response()->json(['success' => true, 'message' => 'Photo mise à jour.', 'data' => ['photo' => $this->photoDataUri($eleve)]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function cardData(Eleve $eleve, Inscription $inscription): array
    {
        $annee = $inscription->anneeScolaire?->libelle;

        return [
            'eleve_id' => $eleve->id,
            'matricule' => $eleve->matricule,
            'nom' => $eleve->nom,
            'prenom' => $eleve->prenom,
            'sexe' => $eleve->sexe,
            'date_naissance' => $eleve->date_naissance?->format('Y-m-d'),
            'photo' => $this->photoDataUri($eleve),
            'classe' => $inscription->classe?->nom,
            'annee_scolaire' => $annee,
            'numero_inscription' => $inscription->numero,
            'qr' => implode('|', ['ESCHOOL', $eleve->matricule, $annee, $inscription->numero]),
        ];
    }

    private function enrollmentFor(Eleve $eleve, ?int $anneeId): ?Inscription
    {
        $anneeId ??= AnneeScolaire::query()->where('active', true)->value('id');

        return Inscription::query()
            ->where('eleve_id', $eleve->id)
            ->when($anneeId, fn ($query) => $query->where('annee_scolaire_id', $anneeId))
            ->with(['classe:id,nom', 'anneeScolaire:id,libelle,annee_debut'])
            ->get()
            ->sortByDesc(fn (Inscription $inscription) => $inscription->anneeScolaire?->annee_debut)
            ->first();
    }

    private function photoDataUri(Eleve $eleve): ?string
    {
        if (! $eleve->photo || ! Storage::disk('local')->exists($eleve->photo)) {
            return null;
        }
        $mime = Storage::disk('local')->mimeType($eleve->photo) ?: 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($eleve->photo));
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function accessibleStudent(User $user, int $eleveId, array $permissions): Eleve
    {
        $restricted = $this->restrictedStudentIds($user);
        if ($restricted !== null) {
            abort_unless(in_array($eleveId, $restricted, true), 403, 'Vous ne pouvez consulter que le dossier de vos enfants.');
        } else {
            $this->authorizeAny($user, $permissions);
        }

        return Eleve::query()->findOrFail($eleveId);
    }

    /**
     * Informations des modules complémentaires (discipline, orientation) rattachées au dossier.
     *
     * @return array<string, mixed>
     */
    private function complements(Eleve $eleve): array
    {
        return [
            'discipline' => EvenementDisciplinaire::query()
                ->where('eleve_id', $eleve->id)
                ->orderByDesc('date_evenement')
                ->limit(20)
                ->get()
                ->map(fn (EvenementDisciplinaire $event): array => [
                    'id' => $event->id,
                    'type' => EvenementDisciplinaire::TYPES[$event->type] ?? $event->type,
                    'titre' => $event->titre,
                    'sanction' => $event->sanction ? (EvenementDisciplinaire::SANCTIONS[$event->sanction] ?? $event->sanction) : null,
                    'date' => $event->date_evenement?->format('Y-m-d'),
                    'statut' => $event->statut,
                ])->values(),
            'orientations' => class_exists(Orientation::class)
                ? Orientation::query()
                    ->where('eleve_id', $eleve->id)
                    ->with('campagne.anneeScolaire:id,libelle')
                    ->latest()
                    ->get()
                    ->map(fn ($orientation): array => [
                        'id' => $orientation->id,
                        'palier' => $orientation->campagne?->palier,
                        'annee_scolaire' => $orientation->campagne?->anneeScolaire?->libelle,
                        'decision_finale' => $orientation->decision_finale,
                        'statut' => $orientation->statut,
                    ])->values()
                : [],
        ];
    }
}
