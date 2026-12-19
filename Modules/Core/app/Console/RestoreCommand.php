<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Modules\Core\Services\BackupService;

/**
 * Restauration d'une sauvegarde eSchool après contrôle d'intégrité.
 */
class RestoreCommand extends Command
{
    protected $signature = 'eschool:backup:restore {fichier : Nom du fichier dans storage/app/backups} {--sans-fichiers : Ne restaure que la base de données} {--force : Ne pas demander de confirmation}';

    protected $description = 'Restaure une sauvegarde eSchool (remplace les données actuelles)';

    public function handle(BackupService $backups): int
    {
        $path = $backups->path($this->argument('fichier'));
        $control = $backups->verify($path);
        if (! $control['valide']) {
            $this->error('Sauvegarde invalide : '.implode(' ', $control['erreurs']));

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm('Les données actuelles seront remplacées par celles du '.$control['manifeste']['date'].'. Continuer ?')) {
            return self::FAILURE;
        }
        $result = $backups->restore($path, ! $this->option('sans-fichiers'));
        $this->info("Restauration terminée : {$result['tables']} table(s), {$result['fichiers']} fichier(s).");

        return self::SUCCESS;
    }
}
