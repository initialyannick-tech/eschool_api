<?php

namespace Modules\Admin\Repositories;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Admin\Emails\NewUserMail;
use Modules\Admin\Models\Personnel;
use Modules\Admin\Models\User;
use Modules\Admin\Transformers\AuthResource;
use Modules\Admin\Transformers\EnseignantResource;
use Modules\Admin\Transformers\UserResource;

class UserRepository
{
    /**
     * Liste des users sans pagination
     */
    public function index(): AnonymousResourceCollection
    {
        $users = User::orderBy('id', 'desc')->with(['role'])->get();

        return UserResource::collection($users);
    }

    public function paginate(): AnonymousResourceCollection
    {
        $users = User::orderBy('id', 'desc')->with(['role'])->paginate(10);

        return UserResource::collection($users);
    }

    public function show($id)
    {
        return User::whereId($id)->with(['role'])->first();
    }

    public function store(array $data)
    {
        $password = $this->generatePassword();
        $data['password'] = $password;
        $data['status'] = $data['status'] ?? User::ACTIVE;
        $data['password_changed'] = $data['password_changed'] ?? User::ACTIVE;

        /** @var User $user */
        $user = new User;
        $user->fill($data);
        if ($user->save()) {
            $this->ensurePersonnelProfile($user);
            DB::afterCommit(function () use ($user, $password): void {
                Mail::to($user->email)->send(new NewUserMail($user, $password));
            });

            return $user;
        }

        return false;
    }

    public function update(array $data, int $id)
    {
        /** @var User|null $user */
        $user = User::whereId($id)->first();
        if (! $user) {
            return false;
        }

        $user->fill($data);
        if ($user->save()) {
            $this->ensurePersonnelProfile($user);

            return $user;
        }

        return false;
    }

    public function destroy(int $id): bool
    {
        /** @var User|null $user */
        $user = User::whereId($id)->first();
        if (! $user) {
            return false;
        }

        if ($user->delete()) {
            return true;
        }

        return false;
    }

    private function generatePassword(): string
    {
        return Str::random(6);
    }

    private function ensurePersonnelProfile(User $user): void
    {
        $user->unsetRelation('role');
        if ($user->role?->code !== 'enseignant') {
            return;
        }

        Personnel::query()->firstOrCreate(
            ['utilisateur_id' => $user->id],
            [
                'type' => 'enseignant',
                'nom' => $user->nom,
                'prenom' => $user->prenom,
                'email' => $user->email,
                'fonction' => 'Enseignant',
                'actif' => $user->status === User::ACTIVE,
            ],
        );
    }

    public function updatePassword($data)
    {
        $user = User::whereId($data->user_id)->first();
        $user->password = $data->password;
        $user->password_changed = User::ACTIVE;
        if ($user->save()) {
            return AuthResource::make($user);
        }

        return false;
    }

    public function enseignants(): AnonymousResourceCollection
    {
        $enseignants = User::where('role_id', User::ENSEIGNANT)->where('status', User::ACTIVE)->with(['specialite'])->get();

        return EnseignantResource::collection($enseignants);
    }
}
