<?php

namespace Modules\Pedagogie\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\Admin\Models\User;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\AuditLogger;
use Modules\Pedagogie\Models\DocumentEleve;
use Modules\Pedagogie\Models\Eleve;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gestion documentaire (§6.11) : import, classement, consultation, téléchargement,
 * archivage, recherche et suppression selon les permissions.
 */
class DocumentEleveController
{
    use ChecksPermissions;

    private const CONSULTER = ['document_eleve.management', 'document_eleve.consulter', 'dossier_scolaire.management', 'dossier_scolaire.consulter'];

    private const GERER = ['document_eleve.management', 'document_eleve.creer', 'dossier_scolaire.management'];

    public function categories(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => collect(DocumentEleve::CATEGORIES)->map(fn (string $libelle, string $code): array => ['code' => $code, 'libelle' => $libelle])->values(),
        ]);
    }

    /**
     * Recherche dans les documents (de tous les élèves visibles ou d'un élève).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::CONSULTER);
        $filters = $request->validate([
            'eleve_id' => ['nullable', 'integer'],
            'categorie' => ['nullable', Rule::in(array_keys(DocumentEleve::CATEGORIES))],
            'archive' => ['nullable', 'boolean'],
            'recherche' => ['nullable', 'string', 'max:120'],
        ]);

        $documents = $this->visibleDocuments($user)
            ->with(['eleve:id,matricule,nom,prenom', 'anneeScolaire:id,libelle', 'deposant:id,nom,prenom'])
            ->when($filters['eleve_id'] ?? null, fn (Builder $query, int $id) => $query->where('eleve_id', $id))
            ->when($filters['categorie'] ?? null, fn (Builder $query, string $categorie) => $query->where('categorie', $categorie))
            ->when(array_key_exists('archive', $filters) && $filters['archive'] !== null, fn (Builder $query) => $query->where('archive', (bool) $filters['archive']))
            ->when($filters['recherche'] ?? null, function (Builder $query, string $term): void {
                $like = '%'.$term.'%';
                $query->where(fn (Builder $search) => $search->where('libelle', 'like', $like)->orWhere('fichier_nom', 'like', $like)
                    ->orWhereHas('eleve', fn (Builder $eleves) => $eleves->where('nom', 'like', $like)->orWhere('prenom', 'like', $like)->orWhere('matricule', 'like', $like)));
            })
            ->latest()
            ->limit(200)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $documents->map(fn (DocumentEleve $document): array => $this->data($document)),
        ]);
    }

    public function store(Request $request, int $eleveId): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::GERER);
        $eleve = Eleve::query()->findOrFail($eleveId);
        $data = $request->validate([
            'categorie' => ['required', Rule::in(array_keys(DocumentEleve::CATEGORIES))],
            'libelle' => ['required', 'string', 'max:180'],
            'annee_scolaire_id' => ['nullable', 'integer', 'exists:annees_scolaires,id'],
            'fichier' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx', 'max:10240'],
        ]);

        $file = $request->file('fichier');
        $path = $file->store('documents-eleves/'.$eleve->id, 'local');
        abort_unless($path, 500, 'Le document n’a pas pu être enregistré.');

        $document = DocumentEleve::query()->create([
            'eleve_id' => $eleve->id,
            'annee_scolaire_id' => $data['annee_scolaire_id'] ?? null,
            'categorie' => $data['categorie'],
            'libelle' => $data['libelle'],
            'fichier_chemin' => $path,
            'fichier_nom' => $file->getClientOriginalName(),
            'mime' => $file->getClientMimeType(),
            'taille' => $file->getSize(),
            'depose_par_id' => $user->id,
        ]);
        AuditLogger::log('creation', 'Administration', 'Document ajouté au dossier élève', $document, [], ['libelle' => $document->libelle, 'categorie' => $document->categorie], $eleve->matricule);

        return response()->json(['success' => true, 'message' => 'Document ajouté au dossier.', 'data' => $this->data($document->load(['eleve:id,matricule,nom,prenom', 'deposant:id,nom,prenom']))], 201);
    }

    public function download(Request $request, int $id): StreamedResponse
    {
        $user = $request->user();
        $this->authorizeAny($user, self::CONSULTER);
        $document = $this->visibleDocuments($user)->findOrFail($id);
        abort_unless(Storage::disk('local')->exists($document->fichier_chemin), 404, 'Fichier introuvable.');

        return Storage::disk('local')->download($document->fichier_chemin, $document->fichier_nom);
    }

    public function archive(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        $document = DocumentEleve::query()->findOrFail($id);
        $data = $request->validate(['archive' => ['required', 'boolean']]);
        $document->update(['archive' => $data['archive'], 'archive_le' => $data['archive'] ? now() : null]);
        AuditLogger::log('modification', 'Administration', $data['archive'] ? 'Document archivé' : 'Document désarchivé', $document, [], [], $document->libelle);

        return response()->json(['success' => true, 'message' => $data['archive'] ? 'Document archivé.' : 'Document restauré.', 'data' => $this->data($document->fresh())]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->authorizeAny($request->user(), ['document_eleve.management', 'document_eleve.supprimer']);
        $document = DocumentEleve::query()->findOrFail($id);
        Storage::disk('local')->delete($document->fichier_chemin);
        $document->delete();
        AuditLogger::log('suppression', 'Administration', 'Document supprimé du dossier élève', $document, ['libelle' => $document->libelle, 'fichier' => $document->fichier_nom], [], $document->libelle);

        return response()->json(['success' => true, 'message' => 'Document supprimé.']);
    }

    private function visibleDocuments(User $user): Builder
    {
        $query = DocumentEleve::query();
        $restricted = $this->restrictedStudentIds($user);
        if ($restricted !== null) {
            $query->whereIn('eleve_id', $restricted)->where('archive', false);
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function data(DocumentEleve $document): array
    {
        return [
            'id' => $document->id,
            'eleve' => $document->eleve ? [
                'id' => $document->eleve->id,
                'matricule' => $document->eleve->matricule,
                'nom' => trim($document->eleve->prenom.' '.$document->eleve->nom),
            ] : null,
            'categorie' => $document->categorie,
            'categorie_libelle' => DocumentEleve::CATEGORIES[$document->categorie] ?? $document->categorie,
            'libelle' => $document->libelle,
            'fichier_nom' => $document->fichier_nom,
            'mime' => $document->mime,
            'taille' => $document->taille,
            'annee_scolaire' => $document->anneeScolaire?->libelle,
            'archive' => $document->archive,
            'date' => $document->created_at?->format('Y-m-d H:i'),
            'depose_par' => $document->deposant ? trim($document->deposant->prenom.' '.$document->deposant->nom) : null,
        ];
    }
}
