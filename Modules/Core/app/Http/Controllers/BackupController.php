<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\BackupService;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Gestion des sauvegardes depuis l'interface (§12.5).
 */
class BackupController
{
    use ChecksPermissions;

    private const GERER = ['sauvegarde.management', 'setting.management'];

    public function __construct(private readonly BackupService $backups) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);

        return response()->json([
            'success' => true,
            'data' => $this->backups->list(),
            'configuration' => [
                'automatique' => (bool) config('core.backup.enabled', true),
                'heure' => config('core.backup.time', '02:00'),
                'conservation' => (int) config('core.backup.retention', 7),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        $data = $request->validate(['libelle' => ['nullable', 'string', 'max:40'], 'avec_fichiers' => ['sometimes', 'boolean']]);
        $backup = $this->backups->create($data['libelle'] ?? 'manuelle', $data['avec_fichiers'] ?? true);
        $this->backups->prune((int) config('core.backup.retention', 7));

        return response()->json(['success' => true, 'message' => 'Sauvegarde créée.', 'data' => $backup], 201);
    }

    public function download(Request $request, string $name): BinaryFileResponse
    {
        $this->authorizeAny($request->user(), self::GERER);

        return response()->download($this->backups->path($name));
    }

    public function verify(Request $request, string $name): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        $control = $this->backups->verify($this->backups->path($name));

        return response()->json([
            'success' => true,
            'message' => $control['valide'] ? 'Sauvegarde intègre et restaurable.' : 'Sauvegarde invalide.',
            'data' => ['valide' => $control['valide'], 'erreurs' => $control['erreurs'], 'date' => $control['manifeste']['date'] ?? null, 'tables' => $control['manifeste']['tables'] ?? []],
        ]);
    }

    public function restore(Request $request, string $name): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        $data = $request->validate(['confirmation' => ['required', 'in:RESTAURER'], 'avec_fichiers' => ['sometimes', 'boolean']], [
            'confirmation.in' => 'Saisissez RESTAURER pour confirmer la restauration.',
        ]);
        $path = $this->backups->path($name);
        try {
            // Sauvegarde de sécurité de l'état actuel avant de le remplacer.
            $this->backups->create('avant-restauration');
            $result = $this->backups->restore($path, $data['avec_fichiers'] ?? true);
        } catch (RuntimeException $exception) {
            abort(422, $exception->getMessage());
        }

        return response()->json(['success' => true, 'message' => "Restauration terminée : {$result['tables']} table(s) et {$result['fichiers']} fichier(s). Une sauvegarde de l’état précédent a été créée."]);
    }

    public function destroy(Request $request, string $name): JsonResponse
    {
        $this->authorizeAny($request->user(), self::GERER);
        $this->backups->delete($name);

        return response()->json(['success' => true, 'message' => 'Sauvegarde supprimée.']);
    }
}
