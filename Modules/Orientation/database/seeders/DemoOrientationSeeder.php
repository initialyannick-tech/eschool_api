<?php

namespace Modules\Orientation\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoOrientationSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $anneeId = $this->requireValue('annees_scolaires', ['active' => true], 'id');
            $directionId = $this->requireUserId('direction@eschool.ga');
            $this->seedCampaigns($anneeId, $directionId);
        });

        $this->command?->info('Données d’orientation de démonstration créées.');
    }

    private function seedCampaigns(int $anneeId, int $directionId): void
    {
        $campaigns = [
            [
                'palier' => '3e',
                'libelle' => 'Orientation des élèves de 3e',
                'filieres' => ['Seconde générale', 'Seconde technologique', 'CAP'],
            ],
            [
                'palier' => 'terminale',
                'libelle' => 'Orientation des élèves de Terminale',
                'filieres' => ['Université', 'École supérieure', 'Formation professionnelle'],
            ],
        ];

        foreach ($campaigns as $campaign) {
            DB::table('orientation_campagnes')->updateOrInsert(
                ['annee_scolaire_id' => $anneeId, 'palier' => $campaign['palier']],
                [
                    'annee_scolaire_id' => $anneeId,
                    'palier' => $campaign['palier'],
                    'libelle' => $campaign['libelle'],
                    'date_ouverture' => '2026-10-01',
                    'date_cloture' => '2026-12-20',
                    'filieres' => json_encode($campaign['filieres'], JSON_THROW_ON_ERROR),
                    'nombre_choix' => 3,
                    'description' => 'Campagne de démonstration avec dossiers complets.',
                    'statut' => 'cloturee',
                    'cree_par_id' => $directionId,
                    'updated_at' => now(),
                ]
            );

            $campaignId = (int) DB::table('orientation_campagnes')
                ->where('annee_scolaire_id', $anneeId)
                ->where('palier', $campaign['palier'])
                ->value('id');
            $className = $campaign['palier'] === '3e' ? '3e A' : 'Tle A';
            $classId = (int) DB::table('classes')
                ->where('annee_scolaire_id', $anneeId)
                ->where('nom', $className)
                ->value('id');
            $studentIds = DB::table('inscriptions')
                ->where('annee_scolaire_id', $anneeId)
                ->where('classe_id', $classId)
                ->orderBy('id')
                ->pluck('eleve_id');

            foreach ($studentIds as $index => $studentId) {
                $proposition = $campaign['palier'] === '3e'
                    ? ['Seconde générale', 'Seconde technologique', 'CAP'][$index % 3]
                    : ['Université', 'École supérieure', 'Formation professionnelle'][$index % 3];

                DB::table('orientations')->updateOrInsert(
                    ['campagne_id' => $campaignId, 'eleve_id' => $studentId],
                    [
                        'campagne_id' => $campaignId,
                        'eleve_id' => $studentId,
                        'classe_id' => $classId,
                        'moyenne_annuelle' => 12 + ($index % 6),
                        'resultats' => json_encode([
                            'moyenne_generale' => 12 + ($index % 6),
                            'moyenne_matiere_principale' => 13 + ($index % 5),
                            'assiduite' => 'bonne',
                        ], JSON_THROW_ON_ERROR),
                        'proposition' => $proposition,
                        'avis_conseil' => 'favorable',
                        'motivation_conseil' => 'Résultats réguliers et projet cohérent.',
                        'avis_famille' => 'accord',
                        'commentaire_famille' => 'La famille approuve la proposition.',
                        'decision_finale' => $proposition,
                        'decide_par_id' => $directionId,
                        'decide_le' => '2026-12-18 14:00:00',
                        'statut' => 'decidee',
                        'observations' => 'Dossier de démonstration complet.',
                        'updated_at' => now(),
                    ]
                );

                $orientationId = (int) DB::table('orientations')
                    ->where('campagne_id', $campaignId)
                    ->where('eleve_id', $studentId)
                    ->value('id');

                foreach ($campaign['filieres'] as $rank => $filiere) {
                    DB::table('orientation_choix')->updateOrInsert(
                        ['orientation_id' => $orientationId, 'rang' => $rank + 1],
                        [
                            'orientation_id' => $orientationId,
                            'rang' => $rank + 1,
                            'filiere' => $filiere,
                            'parcours' => $rank === 0 ? 'Parcours principal' : 'Choix alternatif',
                            'saisi_par_id' => $directionId,
                            'updated_at' => now(),
                        ]
                    );
                }
            }

            if ($campaign['palier'] === '3e') {
                $studentId = $studentIds->first();

                if ($studentId) {
                    $orientationId = (int) DB::table('orientations')
                        ->where('campagne_id', $campaignId)
                        ->where('eleve_id', $studentId)
                        ->value('id');

                    DB::table('reorientations')->updateOrInsert(
                        ['eleve_id' => $studentId, 'date_reorientation' => '2026-12-18'],
                        [
                            'eleve_id' => $studentId,
                            'orientation_id' => $orientationId,
                            'orientation_initiale' => 'Seconde générale',
                            'nouvelle_orientation' => 'Seconde technologique',
                            'motif' => 'Réorientation demandée après entretien avec la famille.',
                            'date_reorientation' => '2026-12-18',
                            'decision' => 'acceptee',
                            'responsable_id' => $directionId,
                            'observations' => 'Dossier validé par la direction.',
                            'updated_at' => now(),
                        ]
                    );
                }
            }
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
