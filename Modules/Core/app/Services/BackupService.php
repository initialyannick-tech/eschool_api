<?php

namespace Modules\Core\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Sauvegardes (§12.5) : base de données et documents dans une archive ZIP,
 * conservation de plusieurs sauvegardes, contrôle d'intégrité et restauration.
 *
 * Les données sont exportées table par table au format JSON, ce qui rend la
 * sauvegarde indépendante du moteur (MySQL ou SQLite). La restauration suppose
 * que le schéma (migrations) de l'application est le même que lors de la sauvegarde.
 */
class BackupService
{
    /** Tables techniques non sauvegardées. */
    private const EXCLUDED_TABLES = ['migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'personal_access_tokens'];

    public function directory(): string
    {
        $directory = storage_path('app/backups');
        File::ensureDirectoryExists($directory);

        return $directory;
    }

    /**
     * @return array<string, mixed>
     */
    public function create(?string $label = null, bool $withFiles = true): array
    {
        $name = 'eschool-'.now()->format('Ymd-His').($label ? '-'.Str::slug($label) : '').'.zip';
        $path = $this->directory().DIRECTORY_SEPARATOR.$name;
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible de créer l’archive de sauvegarde.');
        }

        $tables = [];
        $temporary = tempnam(sys_get_temp_dir(), 'eschool-db');
        $handle = fopen($temporary, 'wb');
        fwrite($handle, '{');
        $first = true;
        foreach ($this->tables() as $table) {
            $count = 0;
            fwrite($handle, ($first ? '' : ',').json_encode($table).':[');
            $first = false;
            $firstRow = true;
            foreach (DB::table($table)->orderBy($this->orderColumn($table))->lazy(500) as $row) {
                fwrite($handle, ($firstRow ? '' : ',').json_encode((array) $row, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
                $firstRow = false;
                $count++;
            }
            fwrite($handle, ']');
            $tables[$table] = $count;
        }
        fwrite($handle, '}');
        fclose($handle);
        $zip->addFile($temporary, 'database.json');

        $files = 0;
        $filesRoot = storage_path('app/private');
        if ($withFiles && File::isDirectory($filesRoot)) {
            foreach (File::allFiles($filesRoot) as $file) {
                $zip->addFile($file->getPathname(), 'files/'.str_replace('\\', '/', $file->getRelativePathname()));
                $files++;
            }
        }

        $manifest = [
            'application' => config('app.name'),
            'date' => now()->toIso8601String(),
            'driver' => DB::connection()->getDriverName(),
            'migrations' => DB::table('migrations')->orderBy('id')->pluck('migration')->all(),
            'tables' => $tables,
            'fichiers' => $files,
            'checksum' => hash_file('sha256', $temporary),
        ];
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $zip->close();
        @unlink($temporary);

        AuditLogger::log('sauvegarde', 'Sécurité', "Sauvegarde créée : {$name}", null, [], ['tables' => count($tables), 'fichiers' => $files], $name);

        return $this->describe($path);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(): array
    {
        return collect(File::files($this->directory()))
            ->filter(fn ($file) => $file->getExtension() === 'zip')
            ->sortByDesc(fn ($file) => $file->getMTime())
            ->map(fn ($file) => $this->describe($file->getPathname()))
            ->values()
            ->all();
    }

    public function path(string $name): string
    {
        abort_unless(preg_match('/^[A-Za-z0-9._-]+\.zip$/', $name) === 1, 404, 'Sauvegarde introuvable.');
        $path = $this->directory().DIRECTORY_SEPARATOR.$name;
        abort_unless(File::exists($path), 404, 'Sauvegarde introuvable.');

        return $path;
    }

    /**
     * Contrôle d'une sauvegarde : présence du manifeste, empreinte et nombre de lignes.
     *
     * @return array{valide: bool, erreurs: array<int, string>, manifeste: array<string, mixed>|null}
     */
    public function verify(string $path): array
    {
        $errors = [];
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return ['valide' => false, 'erreurs' => ['Archive illisible.'], 'manifeste' => null];
        }
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $database = $zip->getFromName('database.json');
        $zip->close();

        if (! is_array($manifest)) {
            $errors[] = 'Manifeste absent ou invalide.';
        }
        if ($database === false) {
            $errors[] = 'Données de la base absentes.';
        }
        if (is_array($manifest) && $database !== false) {
            if (hash('sha256', $database) !== ($manifest['checksum'] ?? null)) {
                $errors[] = 'L’empreinte des données ne correspond pas : archive altérée.';
            }
            $data = json_decode($database, true);
            if (! is_array($data)) {
                $errors[] = 'Données de la base illisibles.';
            } else {
                foreach ($manifest['tables'] ?? [] as $table => $count) {
                    if (count($data[$table] ?? []) !== $count) {
                        $errors[] = "Nombre de lignes incohérent pour la table {$table}.";
                    }
                }
            }
            $missing = array_diff($manifest['migrations'] ?? [], DB::table('migrations')->pluck('migration')->all());
            if ($missing !== []) {
                $errors[] = 'Schéma différent : '.count($missing).' migration(s) de la sauvegarde absente(s) de l’application.';
            }
        }

        return ['valide' => $errors === [], 'erreurs' => $errors, 'manifeste' => $manifest];
    }

    /**
     * Restaure la base (et, si demandé, les documents) à partir d'une sauvegarde contrôlée.
     *
     * @return array<string, mixed>
     */
    public function restore(string $path, bool $withFiles = true): array
    {
        $control = $this->verify($path);
        if (! $control['valide']) {
            throw new RuntimeException('Sauvegarde invalide : '.implode(' ', $control['erreurs']));
        }
        $zip = new ZipArchive;
        $zip->open($path);
        $data = json_decode((string) $zip->getFromName('database.json'), true);
        $currentTables = $this->tables();

        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($data, $currentTables): void {
                foreach ($currentTables as $table) {
                    if (array_key_exists($table, $data)) {
                        DB::table($table)->delete();
                    }
                }
                foreach ($data as $table => $rows) {
                    if (! in_array($table, $currentTables, true)) {
                        continue;
                    }
                    $columns = Schema::getColumnListing($table);
                    foreach (array_chunk($rows, 200) as $chunk) {
                        DB::table($table)->insert(array_map(fn (array $row) => array_intersect_key($row, array_flip($columns)), $chunk));
                    }
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $files = 0;
        if ($withFiles) {
            $root = storage_path('app/private');
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->getNameIndex($i);
                if (! str_starts_with($entry, 'files/') || str_contains($entry, '..')) {
                    continue;
                }
                $target = $root.DIRECTORY_SEPARATOR.substr($entry, 6);
                File::ensureDirectoryExists(dirname($target));
                File::put($target, $zip->getFromIndex($i));
                $files++;
            }
        }
        $zip->close();
        AuditLogger::resetCache();
        AuditLogger::log('restauration', 'Sécurité', 'Restauration de la sauvegarde '.basename($path), null, [], ['fichiers' => $files], basename($path));

        return ['tables' => count($data), 'fichiers' => $files];
    }

    /**
     * Supprime les sauvegardes les plus anciennes au-delà du nombre à conserver.
     */
    public function prune(int $keep): int
    {
        $deleted = 0;
        foreach (array_slice($this->list(), max(1, $keep)) as $backup) {
            File::delete($this->directory().DIRECTORY_SEPARATOR.$backup['nom']);
            $deleted++;
        }

        return $deleted;
    }

    public function delete(string $name): void
    {
        File::delete($this->path($name));
        AuditLogger::log('suppression', 'Sécurité', "Sauvegarde supprimée : {$name}", null, [], [], $name);
    }

    /**
     * @return array<int, string>
     */
    private function tables(): array
    {
        return collect(Schema::getTables())
            ->pluck('name')
            ->reject(fn (string $table) => in_array($table, self::EXCLUDED_TABLES, true) || str_starts_with($table, 'sqlite_'))
            ->values()
            ->all();
    }

    private function orderColumn(string $table): string
    {
        $columns = Schema::getColumnListing($table);

        return in_array('id', $columns, true) ? 'id' : $columns[0];
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(string $path): array
    {
        $zip = new ZipArchive;
        $manifest = null;
        if ($zip->open($path) === true) {
            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
            $zip->close();
        }

        return [
            'nom' => basename($path),
            'taille' => File::size($path),
            'date' => date('Y-m-d H:i:s', File::lastModified($path)),
            'tables' => is_array($manifest) ? count($manifest['tables'] ?? []) : null,
            'lignes' => is_array($manifest) ? array_sum($manifest['tables'] ?? []) : null,
            'fichiers' => $manifest['fichiers'] ?? null,
            'driver' => $manifest['driver'] ?? null,
        ];
    }
}
