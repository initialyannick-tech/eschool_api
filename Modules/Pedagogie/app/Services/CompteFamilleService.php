<?php

namespace Modules\Pedagogie\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Admin\Emails\NewUserMail;
use Modules\Admin\Models\Role;
use Modules\Admin\Models\User;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\ParentModel;

/**
 * Création des dossiers famille (parent + élève) et des comptes de connexion associés.
 * Réutilisé par le dossier parent, la création d'élève et la préinscription.
 */
class CompteFamilleService
{
    /**
     * Crée ou relie le compte de connexion d'un profil (parent ou élève).
     * Retourne null lorsqu'aucun e-mail n'est fourni.
     *
     * @param  'parent'|'eleve'  $roleCode
     */
    public function ensureAccount(string $roleCode, ?string $email, string $nom, string $prenom, string $field = 'email'): ?User
    {
        $email = $email ? strtolower(trim($email)) : null;
        if (! $email) {
            return null;
        }

        $role = Role::query()->where('code', $roleCode)->first();
        $existing = User::query()->with('role')->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($existing) {
            if ($existing->role?->code !== $roleCode) {
                throw ValidationException::withMessages([
                    $field => 'Cette adresse e-mail est déjà utilisée par un autre type de compte.',
                ]);
            }

            return $existing;
        }

        if (! $role) {
            return null;
        }

        $password = Str::random(8);
        $user = User::query()->create([
            'nom' => $nom,
            'prenom' => $prenom,
            'email' => $email,
            'password' => $password,
            'role_id' => $role->id,
            'password_changed' => User::INACTIVE,
        ]);

        DB::afterCommit(function () use ($user, $password): void {
            Mail::to($user->email)->send(new NewUserMail($user, $password));
        });

        return $user;
    }

    /**
     * Relie un élève à son compte élève (créé si nécessaire).
     */
    public function linkStudentAccount(Eleve $eleve): ?User
    {
        if ($eleve->user_id) {
            return $eleve->user;
        }
        $user = $this->ensureAccount('eleve', $eleve->email, $eleve->nom, $eleve->prenom);
        if ($user) {
            $this->assertAccountFree('eleves', $user, $eleve->id);
            $eleve->forceFill(['user_id' => $user->id])->save();
        }

        return $user;
    }

    /**
     * Crée un parent (ou réutilise le parent existant ayant le même e-mail) avec son compte.
     *
     * @param  array<string, mixed>  $data
     */
    public function createOrReuseParent(array $data): ParentModel
    {
        $email = ! empty($data['email']) ? strtolower(trim($data['email'])) : null;
        if (! empty($data['id'])) {
            return ParentModel::query()->findOrFail($data['id']);
        }
        if ($email) {
            $existing = ParentModel::query()->whereRaw('LOWER(email) = ?', [$email])->first();
            if ($existing) {
                return $existing;
            }
        }

        $user = ! empty($data['user_id'])
            ? User::query()->findOrFail($data['user_id'])
            : $this->ensureAccount('parent', $email, $data['nom'], $data['prenom'], 'parent.email');
        if ($user) {
            $this->assertAccountFree('parents', $user);
        }

        return ParentModel::query()->create([
            'nom' => $data['nom'],
            'prenom' => $data['prenom'],
            'telephone' => $data['telephone'],
            'telephone_secondaire' => $data['telephone_secondaire'] ?? null,
            'email' => $email,
            'adresse' => $data['adresse'] ?? null,
            'profession' => $data['profession'] ?? null,
            'statut' => $data['statut'] ?? 'actif',
            'observation' => $data['observation'] ?? null,
            'user_id' => $user?->id,
        ]);
    }

    /**
     * Associe un parent à un élève (RG-04 : un parent peut avoir plusieurs enfants).
     *
     * @param  array<string, mixed>  $pivot
     */
    public function attachParent(Eleve $eleve, ParentModel $parent, array $pivot): void
    {
        $eleve->parents()->syncWithoutDetaching([
            $parent->id => [
                'relation' => $pivot['relation'] ?? 'tuteur',
                'responsable_principal' => (bool) ($pivot['responsable_principal'] ?? false),
                'responsable_financier' => (bool) ($pivot['responsable_financier'] ?? false),
            ],
        ]);
    }

    /**
     * Crée un dossier complet : parent, élève, comptes et lien de parenté.
     *
     * @param  array<string, mixed>  $parentData
     * @param  array<string, mixed>  $eleveData
     * @return array{parent: ParentModel, eleve: Eleve}
     */
    public function createFamilyDossier(array $parentData, array $eleveData): array
    {
        return DB::transaction(function () use ($parentData, $eleveData): array {
            $parent = $this->createOrReuseParent($parentData);
            $eleve = Eleve::query()->create(collect($eleveData)->except(['user_id'])->all() + [
                'nationalite' => $eleveData['nationalite'] ?? 'Gabonaise',
            ]);
            $this->linkStudentAccount($eleve);
            $this->attachParent($eleve, $parent, $parentData);

            return ['parent' => $parent->fresh(), 'eleve' => $eleve->fresh()];
        });
    }

    /**
     * Données de réponse d'un parent avec ses enfants et son compte.
     *
     * @return array<string, mixed>
     */
    public function parentData(ParentModel $parent): array
    {
        $parent->load(['eleves', 'user:id,email,status']);

        return [
            'id' => $parent->id,
            'user_id' => $parent->user_id,
            'nom' => $parent->nom,
            'prenom' => $parent->prenom,
            'telephone' => $parent->telephone,
            'telephone_secondaire' => $parent->telephone_secondaire,
            'email' => $parent->email,
            'adresse' => $parent->adresse,
            'profession' => $parent->profession,
            'statut' => $parent->statut,
            'compte' => $parent->user ? ['id' => $parent->user->id, 'email' => $parent->user->email, 'status' => $parent->user->status] : null,
            'nombre_enfants' => $parent->eleves->count(),
            'eleves' => $parent->eleves->map(fn (Eleve $eleve): array => [
                'id' => $eleve->id,
                'matricule' => $eleve->matricule,
                'nom' => $eleve->nom,
                'prenom' => $eleve->prenom,
                'statut' => $eleve->statut,
                'relation' => $eleve->pivot?->relation,
                'responsable_principal' => (bool) $eleve->pivot?->responsable_principal,
                'responsable_financier' => (bool) $eleve->pivot?->responsable_financier,
            ])->values(),
        ];
    }

    private function assertAccountFree(string $table, User $user, ?int $exceptId = null): void
    {
        $used = DB::table($table)->where('user_id', $user->id)
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))
            ->exists();
        if ($used) {
            throw ValidationException::withMessages([
                'email' => 'Ce compte de connexion est déjà rattaché à un autre dossier.',
            ]);
        }
    }
}
