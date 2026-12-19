<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Modules\Core\Services\BackupService;

/**
 * Sauvegarde de la base de données et des documents, puis purge des anciennes sauvegardes.
 */
class BackupCommand extends Command
{
    protected $signature = 'eschool:backup {--label= : Libellé ajouté au nom du fichier} {--sans-fichiers : Ne sauvegarde que la base de données}';

    protected $description = 'Crée une sauvegarde eSchool (base de données et documents) et conserve les N plus récentes';

    public function handle(BackupService $backups): int
    {
        $backup = $backups->create($this->option('label'), ! $this->option('sans-fichiers') && config('core.backup.with_files', true));
        $control = $backups->verify($backups->path($backup['nom']));
        if (! $control['valide']) {
            $this->error('Sauvegarde créée mais invalide : '.implode(' ', $control['erreurs']));

            return self::FAILURE;
        }
        $deleted = $backups->prune((int) config('core.backup.retention', 7));
        $this->info("Sauvegarde {$backup['nom']} créée et contrôlée ({$backup['lignes']} lignes, {$backup['fichiers']} fichiers). {$deleted} ancienne(s) sauvegarde(s) supprimée(s).");

        return self::SUCCESS;
    }
}
