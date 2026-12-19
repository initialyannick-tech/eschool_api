<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Models\AuditLog;

class AuditLogController
{
    use ChecksPermissions;

    public const ACTIONS = [
        'connexion', 'deconnexion', 'creation', 'modification', 'suppression',
        'validation', 'paiement', 'annulation', 'export', 'sauvegarde', 'restauration',
    ];

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), ['audit.consulter']);
        $filters = $request->validate([
            'module' => ['nullable', 'string', 'max:60'],
            'action' => ['nullable', 'string', 'max:40'],
            'utilisateur_id' => ['nullable', 'integer'],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
            'recherche' => ['nullable', 'string', 'max:120'],
        ]);

        $logs = AuditLog::query()
            ->with('utilisateur:id,nom,prenom,email')
            ->when($filters['module'] ?? null, fn (Builder $query, string $module) => $query->where('module', $module))
            ->when($filters['action'] ?? null, fn (Builder $query, string $action) => $query->where('action', $action))
            ->when($filters['utilisateur_id'] ?? null, fn (Builder $query, int $id) => $query->where('utilisateur_id', $id))
            ->when($filters['date_debut'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['date_fin'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '<=', $date))
            ->when($filters['recherche'] ?? null, function (Builder $query, string $term): void {
                $like = '%'.$term.'%';
                $query->where(fn (Builder $search) => $search
                    ->where('description', 'like', $like)
                    ->orWhere('sujet_libelle', 'like', $like)
                    ->orWhereHas('utilisateur', fn (Builder $users) => $users
                        ->where('nom', 'like', $like)->orWhere('prenom', 'like', $like)->orWhere('email', 'like', $like)));
            })
            ->latest('created_at')
            ->latest('id')
            ->paginate(25);

        return response()->json([
            'success' => true,
            'data' => $logs->getCollection()->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'date' => $log->created_at?->format('Y-m-d H:i:s'),
                'utilisateur' => $log->utilisateur ? trim($log->utilisateur->prenom.' '.$log->utilisateur->nom) : 'Système',
                'utilisateur_email' => $log->utilisateur?->email,
                'action' => $log->action,
                'module' => $log->module,
                'description' => $log->description,
                'sujet' => $log->sujet_libelle ?? ($log->sujet_type ? $log->sujet_type.' #'.$log->sujet_id : null),
                'anciennes_valeurs' => $log->anciennes_valeurs,
                'nouvelles_valeurs' => $log->nouvelles_valeurs,
                'adresse_ip' => $log->adresse_ip,
            ]),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'total' => $logs->total(),
            ],
        ]);
    }

    public function references(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), ['audit.consulter']);

        return response()->json([
            'success' => true,
            'data' => [
                'actions' => self::ACTIONS,
                'modules' => AuditLog::query()->distinct()->orderBy('module')->pluck('module'),
            ],
        ]);
    }
}
