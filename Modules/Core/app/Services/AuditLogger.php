<?php

namespace Modules\Core\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Models\AuditLog;
use Throwable;

/**
 * Journal d'activité (§12.4) : enregistre les opérations sensibles.
 */
class AuditLogger
{
    /** Champs jamais enregistrés dans le journal. */
    private const HIDDEN_FIELDS = ['password', 'remember_token', 'token', 'updated_at', 'created_at'];

    private static ?bool $tableExists = null;

    /**
     * @param  array<string, mixed>  $anciennes
     * @param  array<string, mixed>  $nouvelles
     */
    public static function log(
        string $action,
        string $module,
        ?string $description = null,
        ?Model $sujet = null,
        array $anciennes = [],
        array $nouvelles = [],
        ?string $sujetLibelle = null,
        ?int $utilisateurId = null,
    ): void {
        if (! self::tableExists()) {
            return;
        }

        try {
            $request = request();
            AuditLog::query()->create([
                'utilisateur_id' => $utilisateurId ?? Auth::id(),
                'action' => $action,
                'module' => $module,
                'description' => $description ? mb_substr($description, 0, 500) : null,
                'sujet_type' => $sujet ? class_basename($sujet) : null,
                'sujet_id' => $sujet?->getKey(),
                'sujet_libelle' => $sujetLibelle ? mb_substr($sujetLibelle, 0, 180) : null,
                'anciennes_valeurs' => self::clean($anciennes) ?: null,
                'nouvelles_valeurs' => self::clean($nouvelles) ?: null,
                'adresse_ip' => $request?->ip(),
                'agent_utilisateur' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            ]);
        } catch (Throwable $exception) {
            // Le journal ne doit jamais bloquer une opération métier.
            Log::warning('Journal d’activité indisponible : '.$exception->getMessage());
        }
    }

    /**
     * Journalise la modification d'un modèle en ne conservant que les champs changés.
     */
    public static function logChanges(string $module, Model $model, string $description, ?string $libelle = null): void
    {
        $changes = Arr::except($model->getChanges(), self::HIDDEN_FIELDS);
        if ($changes === []) {
            return;
        }
        $original = Arr::only($model->getOriginal(), array_keys($changes));
        self::log('modification', $module, $description, $model, $original, $changes, $libelle);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function clean(array $values): array
    {
        return collect(Arr::except($values, self::HIDDEN_FIELDS))
            ->map(fn ($value) => $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value)
            ->all();
    }

    private static function tableExists(): bool
    {
        if (self::$tableExists !== true) {
            self::$tableExists = Schema::hasTable('audit_logs');
        }

        return self::$tableExists;
    }

    /**
     * Réinitialise le cache (utile après migration dans les tests).
     */
    public static function resetCache(): void
    {
        self::$tableExists = null;
    }
}
