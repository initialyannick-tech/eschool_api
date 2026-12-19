<?php

namespace Modules\Reporting\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\AuditLogger;
use Modules\Core\Services\TabularExport;
use Modules\Reporting\Services\RapportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Rapports (§10.4) et exports PDF / Excel / CSV (§10.5) respectant les permissions.
 * Le PDF est produit côté navigateur à partir de l'aperçu (format json).
 */
class RapportController
{
    use ChecksPermissions;

    /** Permissions d'export par format. */
    private const EXPORT = [
        'pdf' => ['rapport.exporter', 'export.pdf'],
        'excel' => ['rapport.exporter', 'export.excel'],
        'csv' => ['rapport.exporter', 'export.csv'],
    ];

    public function __construct(private readonly RapportService $rapports) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'data' => [
                'rapports' => collect($this->rapports->catalogue())
                    ->filter(fn (array $definition) => $this->hasAnyPermission($user, $definition['permissions']))
                    ->map(fn (array $definition, string $code): array => ['code' => $code] + collect($definition)->except('permissions')->all())
                    ->values(),
                'formats' => collect(self::EXPORT)->filter(fn (array $codes) => $this->hasAnyPermission($user, $codes))->keys()->values(),
            ],
        ]);
    }

    public function show(Request $request, string $type): JsonResponse|StreamedResponse
    {
        $user = $request->user();
        $catalogue = $this->rapports->catalogue();
        abort_unless(isset($catalogue[$type]), 404, 'Rapport inconnu.');
        $this->authorizeAny($user, $catalogue[$type]['permissions']);
        $filtres = $request->validate([
            'format' => ['nullable', Rule::in(['json', 'pdf', 'csv', 'excel'])],
            'annee_scolaire_id' => ['nullable', 'integer', 'exists:annees_scolaires,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
        ]);
        $format = $filtres['format'] ?? 'json';
        if ($format !== 'json') {
            $this->authorizeAny($user, self::EXPORT[$format]);
        }
        $rapport = $this->rapports->build($type, $filtres);

        if (in_array($format, ['csv', 'excel'], true)) {
            return TabularExport::download($rapport['titre'], $rapport['colonnes'], $rapport['lignes'], $format);
        }
        if ($format === 'pdf') {
            AuditLogger::log('export', 'Reporting', 'Export pdf : '.$rapport['titre']);
        }

        return response()->json(['success' => true, 'data' => $rapport + ['total' => $rapport['lignes']->count()]]);
    }
}
