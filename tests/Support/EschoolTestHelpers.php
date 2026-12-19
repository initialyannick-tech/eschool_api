<?php

use Illuminate\Support\Str;
use Modules\Admin\Models\Permission;
use Modules\Admin\Models\Role;
use Modules\Admin\Models\User;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Cycle;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\EmploiDuTemps;
use Modules\Pedagogie\Models\Inscription;
use Modules\Pedagogie\Models\Matiere;
use Modules\Pedagogie\Models\ParentModel;

/**
 * Helpers partagés par les tests des modules ajoutés.
 */
function eschoolUser(array $permissionCodes, string $roleCode = 'direction', array $attributes = []): User
{
    $role = Role::firstOrCreate(['code' => $roleCode], ['libelle' => Str::headline($roleCode)]);
    $permissions = collect($permissionCodes)->map(fn (string $code) => Permission::firstOrCreate(['code' => $code], ['libelle' => $code]));
    $role->permissions()->syncWithoutDetaching($permissions->pluck('id'));

    return User::create($attributes + [
        'nom' => 'Test',
        'prenom' => Str::ucfirst($roleCode),
        'email' => uniqid($roleCode.'-').'@example.com',
        'password' => 'secret',
        'role_id' => $role->id,
    ]);
}

function eschoolYear(string $libelle = '2026-2027', bool $active = true): AnneeScolaire
{
    [$debut, $fin] = array_map('intval', explode('-', $libelle));

    return AnneeScolaire::create([
        'libelle' => $libelle,
        'annee_debut' => $debut,
        'annee_fin' => $fin,
        'statut' => 'ouverte',
        'active' => $active,
    ]);
}

function eschoolClass(AnneeScolaire $year, string $name = '6e A', array $attributes = []): Classe
{
    $cycle = Cycle::firstOrCreate(['code' => 'COL'], ['libelle' => 'Collège', 'actif' => true]);

    return Classe::create($attributes + [
        'annee_scolaire_id' => $year->id,
        'cycle_id' => $cycle->id,
        'nom' => $name,
        'capacite' => 30,
        'actif' => true,
    ]);
}

function eschoolStudent(string $nom = 'Mabika', string $prenom = 'Aline', string $sexe = 'feminin'): Eleve
{
    return Eleve::create([
        'nom' => $nom,
        'prenom' => $prenom,
        'sexe' => $sexe,
        'date_naissance' => '2012-04-15',
        'lieu_naissance' => 'Libreville',
    ]);
}

function eschoolEnroll(Eleve $eleve, Classe $classe, string $statut = 'confirmee'): Inscription
{
    return Inscription::create([
        'eleve_id' => $eleve->id,
        'classe_id' => $classe->id,
        'annee_scolaire_id' => $classe->annee_scolaire_id,
        'date_inscription' => now()->toDateString(),
        'statut' => $statut,
    ]);
}

function eschoolParentOf(Eleve $eleve, ?User $account = null): ParentModel
{
    $parent = ParentModel::create([
        'nom' => 'Parent',
        'prenom' => $eleve->prenom,
        'telephone' => '077000000',
        'email' => $account?->email,
        'user_id' => $account?->id,
    ]);
    $eleve->parents()->attach($parent->id, ['relation' => 'pere', 'responsable_principal' => true, 'responsable_financier' => true]);

    return $parent;
}

function eschoolSchedule(Classe $classe, User $teacher, string $matiere = 'Mathématiques', string $jour = 'lundi'): EmploiDuTemps
{
    $subject = Matiere::firstOrCreate(['libelle' => $matiere], ['code' => Str::slug($matiere), 'coefficient' => 2, 'actif' => true]);

    return EmploiDuTemps::create([
        'annee_scolaire_id' => $classe->annee_scolaire_id,
        'classe_id' => $classe->id,
        'matiere_id' => $subject->id,
        'enseignant_id' => $teacher->id,
        'jour_semaine' => $jour,
        'heure_debut' => '08:00',
        'heure_fin' => '10:00',
        'actif' => true,
    ]);
}
