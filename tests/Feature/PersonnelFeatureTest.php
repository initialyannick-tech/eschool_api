<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Admin\Models\Permission;
use Modules\Admin\Models\Personnel;
use Modules\Admin\Models\Role;
use Modules\Admin\Models\User;

uses(RefreshDatabase::class);

function personnelAccount(array $permissions = [], string $roleName = 'Administration'): User
{
    $role = Role::firstOrCreate(
        ['code' => Str::slug($roleName)],
        ['libelle' => $roleName],
    );
    $permissionModels = collect($permissions)->map(fn (string $code) => Permission::firstOrCreate(
        ['code' => $code],
        ['libelle' => $code],
    ));
    $role->permissions()->sync($permissionModels->pluck('id'));

    return User::create([
        'nom' => 'Nguema',
        'prenom' => 'Marie',
        'email' => uniqid('staff-').'@example.com',
        'password' => 'secret',
        'role_id' => $role->id,
    ]);
}

it('allows authorized staff records with an optional account and preserves employment details', function () {
    $admin = personnelAccount(['personnel.management']);
    $teacherRole = Role::create(['libelle' => 'Enseignant']);
    $teacher = User::create([
        'nom' => 'Mba',
        'prenom' => 'Jean',
        'email' => uniqid('teacher-').'@example.com',
        'password' => 'secret',
        'role_id' => $teacherRole->id,
    ]);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/personnels', [
            'utilisateur_id' => $teacher->id,
            'type' => 'enseignant',
            'matricule' => 'ENS-001',
            'nom' => 'Mba',
            'prenom' => 'Jean',
            'email' => $teacher->email,
            'fonction' => 'Enseignant de mathématiques',
            'service' => 'Sciences',
            'statut' => 'contractuel',
            'specialite' => 'Mathématiques',
            'date_embauche' => '2025-09-01',
            'actif' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.statut', 'contractuel')
        ->assertJsonPath('data.utilisateur_id', $teacher->id);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/personnels', [
            'type' => 'administratif',
            'matricule' => 'ADM-001',
            'nom' => 'Ondo',
            'prenom' => 'Alice',
            'fonction' => 'Secrétaire',
            'service' => 'Scolarité',
            'actif' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.utilisateur_id', null);

    $this->assertDatabaseCount('personnels', 2);
    expect(Personnel::query()->where('type', 'enseignant')->first()->utilisateur_id)->toBe($teacher->id);
});

it('restricts personnel endpoints to personnel permissions and validates account type', function () {
    $admin = personnelAccount(['personnel.management']);
    $nonTeacherRole = Role::create(['libelle' => 'Comptable']);
    $account = User::create([
        'nom' => 'Akoue',
        'prenom' => 'Paul',
        'email' => uniqid('account-').'@example.com',
        'password' => 'secret',
        'role_id' => $nonTeacherRole->id,
    ]);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/personnels', [
            'utilisateur_id' => $account->id,
            'type' => 'enseignant',
            'nom' => 'Akoue',
            'prenom' => 'Paul',
            'fonction' => 'Enseignant',
        ])
        ->assertUnprocessable();

    $reader = personnelAccount(['facture.consulter'], 'Parent');
    $this->actingAs($reader, 'sanctum')
        ->getJson('/api/personnels')
        ->assertForbidden();

    $this->assertDatabaseCount('personnels', 0);
});
