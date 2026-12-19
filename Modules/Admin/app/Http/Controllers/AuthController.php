<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Modules\Admin\Http\Requests\AuthRequest;
use Modules\Admin\Models\User;
use Modules\Admin\Notifications\PasswordResetNotification;
use Modules\Admin\Repositories\AuthRepository;
use Modules\Core\Http\Controllers\CoreController;

class AuthController extends CoreController
{
    protected AuthRepository $repository;

    public function __construct(AuthRepository $repository)
    {
        $this->repository = $repository;
    }

    /**
     * Fonction connexion
     *
     * @unauthenticated
     */
    public function login(AuthRequest $request): array
    {
        $data = (object) $request->validated();

        return $this->repository->login($data);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $user = User::query()->where('email', $data['email'])->where('status', User::ACTIVE)->first();

        if ($user) {
            $token = Password::broker()->createToken($user);
            if (! in_array($token, [Password::RESET_THROTTLED, Password::INVALID_USER], true)) {
                $user->notify(new PasswordResetNotification($token, (string) config('app.frontend_url')));
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Si cette adresse est associée à un compte, un lien de réinitialisation sera envoyé.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::broker()->reset($data, function (User $user, string $password): void {
            $user->password = $password;
            $user->password_changed = User::ACTIVE;
            $user->save();
            $user->tokens()->delete();
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'success' => false,
                'message' => 'Le lien est invalide ou expiré. Demandez un nouveau lien de réinitialisation.',
            ], 422);
        }

        return response()->json(['success' => true, 'message' => 'Votre mot de passe a été réinitialisé.']);
    }

    /**
     * Fonction de déconnexion
     */
    public function logout(Request $request): JsonResponse
    {
        $logout = $this->repository->logout($request);
        if ($logout) {
            return $this->returnSuccess('Déconnexion réussie.');
        } else {
            return $this->returnError('Une erreur est survenue lors de la déconnexion.');
        }
    }
}
