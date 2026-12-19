<?php

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\File;
use Modules\Core\Services\BackupService;
use Modules\Pedagogie\Models\Eleve;

uses(DatabaseMigrations::class);

afterEach(function () {
    File::deleteDirectory(storage_path('app/backups'));
    File::delete(storage_path('app/private/test-backup/document.txt'));
});

it('creates, verifies and restores a backup of the database and documents', function () {
    $admin = eschoolUser(['sauvegarde.management'], 'super_admin');
    $year = eschoolYear();
    $eleve = eschoolStudent('Original', 'Nom');
    eschoolEnroll($eleve, eschoolClass($year));
    File::ensureDirectoryExists(storage_path('app/private/test-backup'));
    File::put(storage_path('app/private/test-backup/document.txt'), 'version 1');

    $name = $this->actingAs($admin)->postJson('/api/sauvegardes', ['libelle' => 'test'])->assertCreated()->json('data.nom');
    $this->actingAs($admin)->postJson("/api/sauvegardes/{$name}/verifier")->assertOk()->assertJsonPath('data.valide', true);

    $eleve->update(['nom' => 'Modifié']);
    eschoolStudent('Nouvel', 'Eleve');
    File::put(storage_path('app/private/test-backup/document.txt'), 'version 2');

    $this->actingAs($admin)->postJson("/api/sauvegardes/{$name}/restaurer", ['confirmation' => 'oui'])->assertStatus(422);
    $this->actingAs($admin)->postJson("/api/sauvegardes/{$name}/restaurer", ['confirmation' => 'RESTAURER'])->assertOk();

    expect(Eleve::count())->toBe(1)
        ->and(Eleve::first()->nom)->toBe('Original')
        ->and(File::get(storage_path('app/private/test-backup/document.txt')))->toBe('version 1');
    expect(collect($this->actingAs($admin)->getJson('/api/sauvegardes')->json('data'))->pluck('nom'))->toContain($name);

    $this->actingAs(eschoolUser([], 'comptable'))->getJson('/api/sauvegardes')->assertForbidden();
});

it('detects a tampered backup and the scheduled command keeps only the configured number', function () {
    config(['core.backup.retention' => 2]);
    eschoolYear();
    foreach (range(1, 3) as $i) {
        $this->artisan('eschool:backup', ['--label' => "n{$i}", '--sans-fichiers' => true])->assertSuccessful();
        sleep(1);
    }
    $backups = File::files(storage_path('app/backups'));
    expect($backups)->toHaveCount(2);

    $path = $backups[0]->getPathname();
    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString('database.json', '{"annees_scolaires":[]}');
    $zip->close();
    $control = app(BackupService::class)->verify($path);
    expect($control['valide'])->toBeFalse()->and(implode(' ', $control['erreurs']))->toContain('altérée');
});
