<?php

namespace Modules\Pedagogie\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\Admin\Models\User;
use Modules\Communication\Notifications\EvenementScolaireNotification;
use Modules\Pedagogie\Models\Eleve;
use Throwable;

/**
 * Envoie une notification aux comptes des responsables d'un élève (et à l'élève si demandé).
 */
class NotificationFamilleService
{
    /**
     * @param  array<int, string>  $channels
     */
    public function notify(Eleve $eleve, string $type, string $title, string $message, array $channels = ['database', 'mail'], bool $includeStudent = false, ?User $sender = null): int
    {
        $recipients = $this->recipients($eleve, $includeStudent);
        if ($recipients->isEmpty()) {
            return 0;
        }
        try {
            Notification::send($recipients, new EvenementScolaireNotification(
                $type,
                $title,
                $message,
                $channels,
                $sender ? trim($sender->prenom.' '.$sender->nom) : null,
            ));
        } catch (Throwable $exception) {
            // Une erreur d'envoi d'e-mail ne doit pas annuler l'opération métier.
            Log::warning('Notification famille non envoyée : '.$exception->getMessage());
        }

        return $recipients->count();
    }

    /**
     * @return Collection<int, User>
     */
    public function recipients(Eleve $eleve, bool $includeStudent = false): Collection
    {
        $eleve->loadMissing('parents.user', 'user');
        $users = $eleve->parents->map(fn ($parent) => $parent->user)->filter();
        if ($includeStudent && $eleve->user) {
            $users->push($eleve->user);
        }

        return $users->unique('id')->values();
    }
}
