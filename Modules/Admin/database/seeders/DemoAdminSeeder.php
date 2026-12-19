<?php

namespace Modules\Admin\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Personnel;
use RuntimeException;

class DemoAdminSeeder extends Seeder
{
    public function run(): void
    {
        $personnels = [
            'direction@eschool.ga' => [
                'type' => 'administratif',
                'matricule' => 'PER-ADM-001',
                'fonction' => 'Directrice',
                'service' => 'Direction',
                'statut' => 'titulaire',
                'specialite' => null,
                'date_embauche' => '2018-09-01',
                'informations_contrat' => 'Contrat cadre - CDI',
            ],
            'administration@eschool.ga' => [
                'type' => 'administratif',
                'matricule' => 'PER-ADM-002',
                'fonction' => 'Responsable administrative',
                'service' => 'Administration',
                'statut' => 'titulaire',
                'specialite' => null,
                'date_embauche' => '2020-01-15',
                'informations_contrat' => 'Contrat administratif - CDI',
            ],
            'comptable@eschool.ga' => [
                'type' => 'administratif',
                'matricule' => 'PER-FIN-001',
                'fonction' => 'Comptable',
                'service' => 'Finance',
                'statut' => 'titulaire',
                'specialite' => 'Comptabilité',
                'date_embauche' => '2021-03-01',
                'informations_contrat' => 'Contrat comptable - CDI',
            ],
        ];

        DB::transaction(function () use ($personnels): void {
            foreach ($personnels as $email => $data) {
                $user = DB::table('users')->where('email', $email)->first();

                if (! $user) {
                    throw new RuntimeException("Utilisateur de démonstration absent : {$email}");
                }

                Personnel::updateOrCreate(
                    ['utilisateur_id' => $user->id],
                    $data + [
                        'utilisateur_id' => $user->id,
                        'nom' => $user->nom,
                        'prenom' => $user->prenom,
                        'email' => $user->email,
                        'telephone' => '+241 06 00 00 00',
                        'adresse' => 'Libreville, Gabon',
                        'actif' => true,
                    ]
                );
            }

            $teacherRoleId = $this->requireValue('roles', ['code' => 'enseignant'], 'id');
            $teachers = DB::table('users')
                ->where('role_id', $teacherRoleId)
                ->orderBy('id')
                ->get();

            foreach ($teachers as $index => $teacher) {
                Personnel::updateOrCreate(
                    ['utilisateur_id' => $teacher->id],
                    [
                        'utilisateur_id' => $teacher->id,
                        'type' => 'enseignant',
                        'matricule' => sprintf('PER-ENS-%03d', $index + 1),
                        'nom' => $teacher->nom,
                        'prenom' => $teacher->prenom,
                        'email' => $teacher->email,
                        'telephone' => '+241 06 00 00 00',
                        'adresse' => 'Libreville, Gabon',
                        'fonction' => 'Enseignant',
                        'service' => 'Pédagogie',
                        'statut' => 'titulaire',
                        'specialite' => $teacher->specialite_id
                            ? DB::table('specialites')->where('id', $teacher->specialite_id)->value('nom')
                            : null,
                        'date_embauche' => '2020-09-01',
                        'informations_contrat' => 'Contrat enseignant - CDI',
                        'actif' => true,
                    ]
                );
            }
        });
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
