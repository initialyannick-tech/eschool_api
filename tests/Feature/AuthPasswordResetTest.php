<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Modules\Admin\Models\Role;
use Modules\Admin\Models\User;
use Modules\Admin\Notifications\PasswordResetNotification;
use Modules\Parametre\Models\Etablissement;

uses(RefreshDatabase::class);

function passwordResetUser(): User
{
    $role = Role::create(['code' => 'password-reset-user', 'libelle' => 'Utilisateur']);

    return User::create([
        'nom' => 'Mabika',
        'prenom' => 'Aline',
        'email' => 'password-reset@example.com',
        'password' => 'old-password',
        'role_id' => $role->id,
    ]);
}

it('sends a generic password reset response and emails existing accounts', function () {
    Notification::fake();
    $user = passwordResetUser();

    $this->postJson('/api/auth/password/forgot', ['email' => $user->email])
        ->assertOk()
        ->assertJsonPath('success', true);
    Notification::assertSentTo($user, PasswordResetNotification::class);

    $this->postJson('/api/auth/password/forgot', ['email' => 'unknown@example.com'])
        ->assertOk()
        ->assertJsonPath('message', 'Si cette adresse est associée à un compte, un lien de réinitialisation sera envoyé.');
});

it('resets the password and revokes existing access tokens', function () {
    $user = passwordResetUser();
    $token = Password::broker()->createToken($user);
    $user->createToken('active-session');

    $this->postJson('/api/auth/password/reset', [
        'email' => $user->email,
        'token' => $token,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertOk();

    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
    expect($user->tokens()->count())->toBe(0);
});

it('creates an access token with the establishment session lifetime', function () {
    $user = passwordResetUser();
    Etablissement::create([
        'nom' => 'École Test',
        'statut' => 'prive_reconnu',
        'expiration_session_minutes' => 90,
    ]);

    $response = $this->postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'old-password',
    ])->assertOk()->assertJsonPath('data.expires_in_minutes', 90);

    $token = $user->tokens()->firstOrFail();
    expect($token->expires_at->between(now()->addMinutes(89), now()->addMinutes(91)))->toBeTrue();
    expect($response->json('data.expires_at'))->not->toBeNull();
});
