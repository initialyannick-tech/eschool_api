<?php

namespace Modules\Core\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoCoreSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $directionId = $this->requireUserId('direction@eschool.ga');
            $adminId = $this->requireUserId('administration@eschool.ga');
            $comptableId = $this->requireUserId('comptable@eschool.ga');
            $logs = [
                ['utilisateur_id' => $directionId, 'action' => 'connexion', 'module' => 'auth', 'description' => 'Connexion à l’espace direction', 'sujet_libelle' => 'Direction'],
                ['utilisateur_id' => $adminId, 'action' => 'creation', 'module' => 'pedagogie', 'description' => 'Création d’une inscription', 'sujet_type' => 'Modules\\Pedagogie\\Models\\Inscription', 'sujet_libelle' => 'INS-2026-000001'],
                ['utilisateur_id' => $comptableId, 'action' => 'validation', 'module' => 'finance', 'description' => 'Validation d’un paiement', 'sujet_type' => 'Modules\\Finance\\Models\\Paiement', 'sujet_libelle' => 'PAY-2026-000001'],
                ['utilisateur_id' => $directionId, 'action' => 'mise_a_jour', 'module' => 'orientation', 'description' => 'Décision d’orientation enregistrée', 'sujet_type' => 'Modules\\Orientation\\Models\\Orientation', 'sujet_libelle' => 'Orientation 3e'],
                ['utilisateur_id' => $adminId, 'action' => 'publication', 'module' => 'communication', 'description' => 'Publication d’une annonce', 'sujet_type' => 'Modules\\Communication\\Models\\CommunicationMessage', 'sujet_libelle' => 'Bienvenue sur eSchool'],
            ];

            foreach ($logs as $index => $log) {
                DB::table('audit_logs')->updateOrInsert(
                    [
                        'utilisateur_id' => $log['utilisateur_id'],
                        'action' => $log['action'],
                        'module' => $log['module'],
                        'description' => $log['description'],
                    ],
                    $log + [
                        'sujet_id' => $index + 1,
                        'anciennes_valeurs' => null,
                        'nouvelles_valeurs' => json_encode(['statut' => 'valide'], JSON_THROW_ON_ERROR),
                        'adresse_ip' => '127.0.0.1',
                        'agent_utilisateur' => 'Demo Seeder',
                        'created_at' => sprintf('2026-12-18 1%d:00:00', $index),
                    ]
                );
            }
        });

        $this->command?->info('Journal d’activité de démonstration créé.');
    }

    private function requireUserId(string $email): int
    {
        $id = DB::table('users')->where('email', $email)->value('id');

        if (! $id) {
            throw new RuntimeException("Utilisateur de démonstration absent : {$email}");
        }

        return (int) $id;
    }
}
