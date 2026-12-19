<?php

namespace Modules\Admin\Repositories;

use Modules\Admin\Models\User;
use Modules\Admin\Transformers\AuthResource;
use Modules\Parametre\Models\Etablissement;

class AuthRepository
{
    /**
     * Function de connexion
     *
     * @param [type] $data
     */
    public function login($data): array
    {
        $user = User::where('email', $data->email)->first();
        if ($user) {

            if (password_verify($data->password, $user->password)) {

                if ($user->status == User::INACTIVE) {
                    return [
                        'success' => false,
                        'message' => 'Votre compte a été désactivé.',
                    ];
                } else {
                    $expirationMinutes = (int) (Etablissement::courant()->expiration_session_minutes ?? 120);
                    $issuedToken = $user->createToken('auth_token', ['*'], now()->addMinutes($expirationMinutes));
                    $data = [
                        'success' => true,
                        'message' => 'Connexion réussie.',
                        'data' => [
                            'user' => AuthResource::make($user),
                            'token' => $issuedToken->plainTextToken,
                            'expires_at' => $issuedToken->accessToken->expires_at?->toIso8601String(),
                            'expires_in_minutes' => $expirationMinutes,
                            'permissions' => $user->role->permissions->pluck('code')->toArray(),
                        ],
                    ];

                    return $data;
                }
            } else {
                return [
                    'success' => false,
                    'message' => 'Mot de passe incorrect.',
                ];
            }
        } else {
            return [
                'success' => false,
                'message' => 'Informations de connexion incorrectes.',
            ];
        }
    }

    /**
     * Function de déconnexion
     *
     * @param [type] $request
     * @return void
     */
    public function logout($request)
    {
        return $request->user()->currentAccessToken()->delete();
    }
}
