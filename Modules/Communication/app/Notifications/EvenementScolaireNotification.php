<?php

namespace Modules\Communication\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notification générique d'un événement scolaire (§9.2 / §20) : convocation, sanction,
 * échéance, décision d'orientation, résultat d'examen…
 * Elle apparaît dans la boîte de notifications existante et, si demandé, par e-mail (§9.3).
 */
class EvenementScolaireNotification extends Notification
{
    use Queueable;

    /**
     * @param  array<int, string>  $channels
     */
    public function __construct(
        private readonly string $type,
        private readonly string $title,
        private readonly string $message,
        private readonly array $channels = ['database'],
        private readonly ?string $senderName = null,
    ) {}

    public function via(object $notifiable): array
    {
        return array_values(array_filter(
            $this->channels,
            fn (string $channel): bool => $channel !== 'mail' || ! empty($notifiable->email),
        ));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type,
            'title' => $this->title,
            'message' => $this->message,
            'sender_name' => $this->senderName,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->greeting('Bonjour '.$notifiable->prenom.' '.$notifiable->nom.',')
            ->line($this->message)
            ->salutation('L’équipe eSchool');
    }
}
