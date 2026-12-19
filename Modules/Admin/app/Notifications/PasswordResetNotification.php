<?php

namespace Modules\Admin\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordResetNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $token,
        private readonly string $frontendUrl,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim($this->frontendUrl, '/').'/?reset_token='.urlencode($this->token).'&email='.urlencode($notifiable->email);

        return (new MailMessage)
            ->subject('Réinitialisation de votre mot de passe eSchool')
            ->greeting('Bonjour,')
            ->line('Une demande de réinitialisation de mot de passe a été effectuée pour votre compte eSchool.')
            ->action('Choisir un nouveau mot de passe', $url)
            ->line('Ce lien est valable pendant une heure. Si vous n’êtes pas à l’origine de cette demande, ignorez ce message.');
    }
}
