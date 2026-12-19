<?php

namespace Modules\Communication\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoCommunicationSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $directionId = $this->requireUserId('direction@eschool.ga');
            $this->seedAnnouncements($directionId);
            $this->seedNotifications();
            $this->seedConversations($directionId);
        });

        $this->command?->info('Données de communication de démonstration créées.');
    }

    private function seedAnnouncements(int $directionId): void
    {
        $announcements = [
            [
                'titre' => 'Bienvenue sur eSchool',
                'contenu' => 'La plateforme est prête. Consultez votre emploi du temps, vos notes et vos communications depuis votre espace.',
                'audience' => 'all',
                'role' => null,
                'canaux' => ['portail', 'email'],
                'destinataires' => 54,
            ],
            [
                'titre' => 'Réunion des parents',
                'contenu' => 'Une réunion générale des parents aura lieu le samedi 20 décembre à 9h00 dans la salle polyvalente.',
                'audience' => 'role',
                'role' => 'parent',
                'canaux' => ['portail', 'sms'],
                'destinataires' => 6,
            ],
            [
                'titre' => 'Examens trimestriels',
                'contenu' => 'Les résultats de l’examen trimestriel sont disponibles dans l’espace élève.',
                'audience' => 'role',
                'role' => 'eleve',
                'canaux' => ['portail'],
                'destinataires' => 24,
            ],
            [
                'titre' => 'Clôture financière',
                'contenu' => 'Veuillez finaliser les rapprochements financiers avant la clôture du mois.',
                'audience' => 'role',
                'role' => 'comptable',
                'canaux' => ['portail', 'email'],
                'destinataires' => 1,
            ],
        ];

        foreach ($announcements as $announcement) {
            $roleId = $announcement['role']
                ? $this->requireValue('roles', ['code' => $announcement['role']], 'id')
                : null;

            DB::table('communication_messages')->updateOrInsert(
                ['auteur_id' => $directionId, 'titre' => $announcement['titre']],
                [
                    'auteur_id' => $directionId,
                    'titre' => $announcement['titre'],
                    'contenu' => $announcement['contenu'],
                    'audience' => $announcement['audience'],
                    'role_cible_id' => $roleId,
                    'canaux' => json_encode($announcement['canaux'], JSON_THROW_ON_ERROR),
                    'nombre_destinataires' => $announcement['destinataires'],
                    'date_publication' => '2026-12-18 08:30:00',
                    'updated_at' => now(),
                ]
            );
        }
    }

    private function seedNotifications(): void
    {
        $notifications = [
            [
                'id' => '10000000-0000-4000-8000-000000000001',
                'email' => 'parent@eschool.ga',
                'title' => 'Nouvelle facture disponible',
                'body' => 'La facture de scolarité est disponible dans votre espace.',
                'read' => false,
            ],
            [
                'id' => '10000000-0000-4000-8000-000000000002',
                'email' => 'eleve@eschool.ga',
                'title' => 'Bulletin publié',
                'body' => 'Votre bulletin du trimestre 1 est disponible.',
                'read' => true,
            ],
            [
                'id' => '10000000-0000-4000-8000-000000000003',
                'email' => 'comptable@eschool.ga',
                'title' => 'Paiement reçu',
                'body' => 'Un nouveau paiement a été enregistré.',
                'read' => false,
            ],
        ];

        foreach ($notifications as $notification) {
            $userId = $this->requireUserId($notification['email']);
            DB::table('notifications')->updateOrInsert(
                ['id' => $notification['id']],
                [
                    'id' => $notification['id'],
                    'type' => 'Eschool\\Notifications\\DemoNotification',
                    'notifiable_type' => 'Modules\\Admin\\Models\\User',
                    'notifiable_id' => $userId,
                    'data' => json_encode([
                        'titre' => $notification['title'],
                        'contenu' => $notification['body'],
                        'module' => 'communication',
                    ], JSON_THROW_ON_ERROR),
                    'read_at' => $notification['read'] ? '2026-12-18 10:00:00' : null,
                    'updated_at' => now(),
                ]
            );
        }
    }

    private function seedConversations(int $directionId): void
    {
        $participants = [
            ['email' => 'parent@eschool.ga', 'message' => 'Bonjour, pouvez-vous me confirmer les prochaines échéances ?'],
            ['email' => 'ngoua.pierre@eschool.ga', 'message' => 'Bonjour, le cahier de texte est à jour pour cette semaine.'],
        ];

        foreach ($participants as $index => $participant) {
            $participantId = $this->requireUserId($participant['email']);
            DB::table('conversations')->updateOrInsert(
                ['cree_par_id' => $directionId, 'created_at' => sprintf('2026-12-18 0%d:00:00', $index + 8)],
                [
                    'cree_par_id' => $directionId,
                    'created_at' => sprintf('2026-12-18 0%d:00:00', $index + 8),
                    'updated_at' => now(),
                ]
            );

            $conversationId = (int) DB::table('conversations')
                ->where('cree_par_id', $directionId)
                ->where('created_at', sprintf('2026-12-18 0%d:00:00', $index + 8))
                ->value('id');

            foreach ([$directionId, $participantId] as $userId) {
                DB::table('conversation_participants')->updateOrInsert(
                    ['conversation_id' => $conversationId, 'user_id' => $userId],
                    [
                        'conversation_id' => $conversationId,
                        'user_id' => $userId,
                        'derniere_lecture_le' => '2026-12-18 11:00:00',
                        'archive_le' => null,
                        'updated_at' => now(),
                    ]
                );
            }

            DB::table('conversation_messages')->updateOrInsert(
                ['conversation_id' => $conversationId, 'auteur_id' => $participantId, 'contenu' => $participant['message']],
                [
                    'conversation_id' => $conversationId,
                    'auteur_id' => $participantId,
                    'contenu' => $participant['message'],
                    'piece_jointe_chemin' => null,
                    'piece_jointe_nom' => null,
                    'piece_jointe_mime' => null,
                    'piece_jointe_taille' => null,
                    'updated_at' => now(),
                ]
            );

            DB::table('conversation_messages')->updateOrInsert(
                ['conversation_id' => $conversationId, 'auteur_id' => $directionId, 'contenu' => 'Merci pour votre message. Je vous réponds sous peu.'],
                [
                    'conversation_id' => $conversationId,
                    'auteur_id' => $directionId,
                    'contenu' => 'Merci pour votre message. Je vous réponds sous peu.',
                    'piece_jointe_chemin' => null,
                    'piece_jointe_nom' => null,
                    'piece_jointe_mime' => null,
                    'piece_jointe_taille' => null,
                    'updated_at' => now(),
                ]
            );
        }
    }

    private function requireUserId(string $email): int
    {
        $id = DB::table('users')->where('email', $email)->value('id');

        if (! $id) {
            throw new RuntimeException("Utilisateur de démonstration absent : {$email}");
        }

        return (int) $id;
    }

    /**
     * @param  array<string, mixed>  $where
     */
    private function requireValue(string $table, array $where, string $column): int
    {
        $query = DB::table($table);

        foreach ($where as $key => $value) {
            $query->where($key, $value);
        }

        $value = $query->value($column);

        if (! $value) {
            throw new RuntimeException("Référence absente dans {$table}");
        }

        return (int) $value;
    }
}
