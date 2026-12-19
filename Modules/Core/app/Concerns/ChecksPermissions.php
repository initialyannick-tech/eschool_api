<?php

namespace Modules\Core\Concerns;

use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\User;

/**
 * Contrôles de permissions partagés par les contrôleurs des modules.
 *
 * Reprend la logique utilisée dans les modules Finance et Pédagogie :
 * une permission est accordée lorsque le rôle de l'utilisateur la possède.
 */
trait ChecksPermissions
{
    protected function hasPermission(User $user, string $permission): bool
    {
        return $this->hasAnyPermission($user, [$permission]);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    protected function hasAnyPermission(User $user, array $permissions): bool
    {
        $user->loadMissing('role');

        return $user->role?->permissions()->whereIn('code', $permissions)->exists() ?? false;
    }

    /**
     * @param  array<int, string>  $permissions
     */
    protected function authorizeAny(User $user, array $permissions): void
    {
        abort_unless($this->hasAnyPermission($user, $permissions), 403, 'Action non autorisée.');
    }

    protected function roleCode(User $user): ?string
    {
        $user->loadMissing('role');

        return $user->role?->code;
    }

    protected function isTeacher(User $user): bool
    {
        return $this->roleCode($user) === 'enseignant';
    }

    protected function isParent(User $user): bool
    {
        return $this->roleCode($user) === 'parent';
    }

    protected function isStudent(User $user): bool
    {
        return $this->roleCode($user) === 'eleve';
    }

    /**
     * Identifiants des élèves visibles par un parent ou un élève (RG-11).
     * Retourne null lorsque l'utilisateur n'est pas restreint.
     *
     * @return array<int, int>|null
     */
    protected function restrictedStudentIds(User $user): ?array
    {
        if ($this->isParent($user)) {
            $parentId = $user->parentProfile()->value('id');

            return $parentId
                ? DB::table('eleve_parent')->where('parent_id', $parentId)->pluck('eleve_id')->map(fn ($id): int => (int) $id)->all()
                : [];
        }

        if ($this->isStudent($user)) {
            $studentId = $user->eleveProfile()->value('id');

            return $studentId ? [(int) $studentId] : [];
        }

        return null;
    }
}
