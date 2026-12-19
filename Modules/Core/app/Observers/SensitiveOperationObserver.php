<?php

namespace Modules\Core\Observers;

use Illuminate\Database\Eloquent\Model;
use Modules\Admin\Models\Role;
use Modules\Admin\Models\User;
use Modules\Core\Services\AuditLogger;
use Modules\Finance\Models\Depense;
use Modules\Finance\Models\Facture;
use Modules\Finance\Models\Paiement;
use Modules\Pedagogie\Models\Bulletin;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\Note;

/**
 * Observe les modèles sensibles des modules existants pour alimenter le journal
 * d'activité sans modifier leur code (§12.4 : création, modification, suppression,
 * validation, paiement, annulation, modification d'une note).
 */
class SensitiveOperationObserver
{
    /**
     * Configuration par classe : module, libellé lisible et champ de statut à surveiller.
     *
     * @var array<string, array{module: string, label: string}>
     */
    public const MODELS = [
        Note::class => ['module' => 'Pédagogie', 'label' => 'Note'],
        Bulletin::class => ['module' => 'Pédagogie', 'label' => 'Bulletin'],
        Inscription::class => ['module' => 'Administration', 'label' => 'Inscription'],
        Eleve::class => ['module' => 'Administration', 'label' => 'Élève'],
        Facture::class => ['module' => 'Finance', 'label' => 'Facture'],
        Paiement::class => ['module' => 'Finance', 'label' => 'Paiement'],
        Depense::class => ['module' => 'Finance', 'label' => 'Dépense'],
        User::class => ['module' => 'Sécurité', 'label' => 'Utilisateur'],
        Role::class => ['module' => 'Sécurité', 'label' => 'Rôle'],
    ];

    public function created(Model $model): void
    {
        $config = $this->config($model);
        $action = $model instanceof Paiement ? 'paiement' : 'creation';
        AuditLogger::log(
            $action,
            $config['module'],
            "{$config['label']} créé(e)",
            $model,
            [],
            $this->interesting($model->getAttributes()),
            $this->subjectLabel($model),
        );
    }

    public function updated(Model $model): void
    {
        $config = $this->config($model);
        $changes = $model->getChanges();
        $statut = $changes['statut'] ?? null;
        $action = match (true) {
            in_array($statut, ['annulee', 'annule'], true) => 'annulation',
            in_array($statut, ['valide', 'validee'], true) && ! $model instanceof Paiement => 'validation',
            default => 'modification',
        };
        if ($model instanceof Note && array_key_exists('valeur', $changes)) {
            $description = 'Modification d’une note';
        } else {
            $description = "{$config['label']} : {$action}";
        }

        $original = array_intersect_key($model->getOriginal(), $changes);
        unset($original['updated_at'], $changes['updated_at']);
        if ($changes === []) {
            return;
        }

        AuditLogger::log($action, $config['module'], $description, $model, $original, $changes, $this->subjectLabel($model));
    }

    public function deleted(Model $model): void
    {
        $config = $this->config($model);
        AuditLogger::log(
            'suppression',
            $config['module'],
            "{$config['label']} supprimé(e)",
            $model,
            $this->interesting($model->getAttributes()),
            [],
            $this->subjectLabel($model),
        );
    }

    /**
     * @return array{module: string, label: string}
     */
    private function config(Model $model): array
    {
        return self::MODELS[$model::class] ?? ['module' => 'Système', 'label' => class_basename($model)];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function interesting(array $attributes): array
    {
        unset($attributes['password'], $attributes['remember_token'], $attributes['created_at'], $attributes['updated_at'], $attributes['donnees']);

        return $attributes;
    }

    private function subjectLabel(Model $model): ?string
    {
        foreach (['numero', 'matricule', 'libelle', 'email'] as $field) {
            if (! empty($model->getAttribute($field))) {
                return (string) $model->getAttribute($field);
            }
        }
        if ($model->getAttribute('eleve_id')) {
            $matricule = Eleve::query()->whereKey($model->getAttribute('eleve_id'))->value('matricule');

            return $matricule ? 'Élève '.$matricule : null;
        }

        return null;
    }
}
