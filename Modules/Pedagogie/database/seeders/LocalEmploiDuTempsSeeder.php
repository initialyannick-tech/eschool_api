<?php

namespace Modules\Pedagogie\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Admin\Models\Role;
use Modules\Admin\Models\User;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Cycle;
use Modules\Pedagogie\Models\EmploiDuTemps;
use Modules\Pedagogie\Models\Matiere;
use Modules\Pedagogie\Models\Salle;
use RuntimeException;

class LocalEmploiDuTempsSeeder extends Seeder
{
    public function run(): void
    {
        $annee = AnneeScolaire::where('active', true)->orderByDesc('id')->first()
            ?? AnneeScolaire::orderByDesc('id')->first();
        $cycle = Cycle::where('code', 'premier')->first();
        $matieres = Matiere::where('actif', true)->orderBy('id')->get()->values();

        if (! $annee || ! $cycle || $matieres->isEmpty() || ! Role::find(User::ENSEIGNANT)) {
            throw new RuntimeException(
                'Le seeder local nécessite une année scolaire, le cycle premier, au moins une matière active et le rôle enseignant.'
            );
        }

        DB::transaction(function () use ($annee, $cycle, $matieres): void {
            $classes = collect([
                ['nom' => '6e - Démo PDF A', 'capacite' => 36],
                ['nom' => '5e - Démo PDF A', 'capacite' => 34],
                ['nom' => '4e - Démo PDF A', 'capacite' => 32],
            ])->map(function (array $data) use ($annee, $cycle): Classe {
                return Classe::updateOrCreate(
                    [
                        'annee_scolaire_id' => $annee->id,
                        'nom' => $data['nom'],
                    ],
                    [
                        'cycle_id' => $cycle->id,
                        'capacite' => $data['capacite'],
                        'description' => 'Classe de démonstration locale pour tester les emplois du temps PDF.',
                        'actif' => true,
                    ]
                );
            })->values();

            $enseignants = collect();
            $salles = collect();

            for ($index = 1; $index <= 3; $index++) {
                $enseignant = User::firstOrCreate(
                    ['email' => sprintf('demo.professeur.%02d@eschool.local', $index)],
                    [
                        'nom' => 'Professeur',
                        'prenom' => sprintf('Démo %d', $index),
                        'password' => Str::random(48),
                        'password_changed' => User::ACTIVE,
                        'role_id' => User::ENSEIGNANT,
                        'status' => User::ACTIVE,
                    ]
                );
                $enseignant->forceFill([
                    'role_id' => User::ENSEIGNANT,
                    'status' => User::ACTIVE,
                    'password_changed' => User::ACTIVE,
                ])->save();
                $enseignants->push($enseignant);

                $salle = Salle::updateOrCreate(
                    ['code' => sprintf('PDF-DEMO-%02d', $index)],
                    [
                        'nom' => sprintf('Salle de démonstration %d', $index),
                        'capacite' => 30 + ($index * 5),
                        'actif' => true,
                    ]
                );
                $salles->push($salle);
            }

            $jours = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi'];
            $horaires = [
                ['08:00:00', '09:30:00'],
                ['10:00:00', '11:30:00'],
            ];
            $created = 0;

            foreach ($classes as $classIndex => $classe) {
                foreach ($jours as $dayIndex => $jour) {
                    foreach ($horaires as $sessionIndex => [$start, $end]) {
                        $enseignant = $enseignants[$classIndex];
                        $salle = $salles[$classIndex];
                        $attributes = [
                            'annee_scolaire_id' => $annee->id,
                            'classe_id' => $classe->id,
                            'matiere_id' => $matieres[($dayIndex + $sessionIndex + $classIndex) % $matieres->count()]->id,
                            'enseignant_id' => $enseignant->id,
                            'salle_id' => $salle->id,
                            'jour_semaine' => $jour,
                            'heure_debut' => $start,
                            'heure_fin' => $end,
                        ];

                        if (EmploiDuTemps::where($attributes)->exists()) {
                            continue;
                        }

                        $hasConflict = EmploiDuTemps::where('annee_scolaire_id', $annee->id)
                            ->where('jour_semaine', $jour)
                            ->where('heure_debut', '<', $end)
                            ->where('heure_fin', '>', $start)
                            ->where(function ($query) use ($classe, $enseignant, $salle): void {
                                $query->where('classe_id', $classe->id)
                                    ->orWhere('enseignant_id', $enseignant->id)
                                    ->orWhere('salle_id', $salle->id);
                            })
                            ->exists();

                        if ($hasConflict) {
                            throw new RuntimeException(
                                "Conflit détecté en préparant la classe {$classe->nom}, le {$jour} à {$start}."
                            );
                        }

                        EmploiDuTemps::create($attributes + [
                            'type_cours' => $sessionIndex === 0 ? 'CM' : 'TD',
                            'actif' => true,
                        ]);
                        $created++;
                    }
                }
            }

            $this->command?->info(
                'Seeder local terminé : '
                .$classes->count().' classes, '
                .$enseignants->count().' enseignants, '
                .$salles->count().' salles; '
                .$created.' créneau(x) ajouté(s).'
            );
        });
    }
}
