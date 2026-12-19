<?php

namespace Modules\Parametre\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Parametre\Models\Etablissement;

class EtablissementSeeder extends Seeder
{
    public function run(): void
    {
        Etablissement::updateOrCreate(
            ['sigle' => 'ECOLE'],
            [
                'nom' => 'École Moderne du Gabon',
                'adresse' => 'Boulevard Léon Mba',
                'ville' => 'Libreville',
                'pays' => 'Gabon',
                'telephone' => '+241 01 23 45 67',
                'email' => 'contact@ecole-moderne.ga',
                'site_web' => 'https://ecole-moderne.ga',
                'directeur' => 'Yannick EDOU',
                'devise' => 'Excellence, discipline et réussite',
                'monnaie' => 'FCFA',
                'statut' => 'prive_reconnu',
                'informations_administratives' => 'Autorisation d’ouverture n° 2026-001',
                'informations_contact' => 'Accueil du lundi au vendredi, de 7h30 à 17h30.',
                'mode_seuil_paiement' => 'paiement_partiel',
                'valeur_seuil_paiement' => 50,
                'expiration_session_minutes' => 120,
            ]
        );
    }
}
