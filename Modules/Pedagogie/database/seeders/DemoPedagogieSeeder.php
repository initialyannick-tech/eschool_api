<?php

namespace Modules\Pedagogie\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoPedagogieSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $anneeId = $this->requireValue('annees_scolaires', ['active' => true], 'id');
            $directionId = $this->requireUserId('direction@eschool.ga');
            $adminId = $this->requireUserId('administration@eschool.ga');
            $classes = $this->seedClasses($anneeId);
            $students = $this->seedStudents($anneeId, $classes, $directionId);
            $schedules = $this->seedSchedules($anneeId, $classes);
            $this->seedFollowUp($anneeId, $classes, $students, $schedules, $directionId);
            $this->seedPreinscriptions($anneeId, $classes, $adminId);
            $this->seedDocumentsAndDiscipline($anneeId, $classes, $students, $adminId, $directionId);
            $this->seedExams($anneeId, $classes, $students, $directionId);
        });

        $this->command?->info('Données pédagogiques de démonstration créées.');
    }

    /**
     * @return array<string, int>
     */
    private function seedClasses(int $anneeId): array
    {
        $teacherIds = DB::table('users')
            ->where('role_id', $this->requireValue('roles', ['code' => 'enseignant'], 'id'))
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if ($teacherIds === []) {
            throw new RuntimeException('Aucun enseignant disponible pour créer les classes de démonstration.');
        }

        $definitions = [
            ['nom' => '6e A', 'niveau' => '6e', 'cycle' => 'premier', 'serie' => null, 'capacite' => 36],
            ['nom' => '5e A', 'niveau' => '5e', 'cycle' => 'premier', 'serie' => null, 'capacite' => 36],
            ['nom' => '4e A', 'niveau' => '4e', 'cycle' => 'premier', 'serie' => null, 'capacite' => 36],
            ['nom' => '3e A', 'niveau' => '3e', 'cycle' => 'premier', 'serie' => null, 'capacite' => 36],
            ['nom' => '2nde A', 'niveau' => '2nde', 'cycle' => 'second', 'serie' => 'S', 'capacite' => 40],
            ['nom' => 'Tle A', 'niveau' => 'tle', 'cycle' => 'second', 'serie' => 'S', 'capacite' => 40],
        ];
        $classes = [];

        foreach ($definitions as $index => $definition) {
            $niveauId = $this->requireValue('niveaux', ['code' => $definition['niveau']], 'id');
            $cycleId = $this->requireValue('cycles', ['code' => $definition['cycle']], 'id');
            $serieId = $definition['serie']
                ? $this->requireValue('series', ['code' => $definition['serie']], 'id')
                : null;

            DB::table('classes')->updateOrInsert(
                ['annee_scolaire_id' => $anneeId, 'nom' => $definition['nom']],
                [
                    'annee_scolaire_id' => $anneeId,
                    'cycle_id' => $cycleId,
                    'niveau_id' => $niveauId,
                    'serie_id' => $serieId,
                    'professeur_principal_id' => $teacherIds[$index % count($teacherIds)],
                    'nom' => $definition['nom'],
                    'capacite' => $definition['capacite'],
                    'description' => 'Classe de démonstration avec données représentatives.',
                    'actif' => true,
                    'updated_at' => now(),
                ]
            );

            $classes[$definition['nom']] = (int) DB::table('classes')
                ->where('annee_scolaire_id', $anneeId)
                ->where('nom', $definition['nom'])
                ->value('id');
        }

        return $classes;
    }

    /**
     * @param  array<string, int>  $classes
     * @return array<string, array<int, int>>
     */
    private function seedStudents(int $anneeId, array $classes, int $directionId): array
    {
        $firstNames = [
            'Awa', 'Jean', 'Chloé', 'Marlon', 'Grace', 'Kévin', 'Sarah', 'Fabrice',
            'Inès', 'Rafael', 'Prisca', 'Boris', 'Merveille', 'Davy', 'Linda', 'Junior',
            'Nadine', 'Cedric', 'Christelle', 'Armel', 'Laure', 'Wilfried', 'Estelle', 'Patrick',
        ];
        $lastNames = ['Ndong', 'Mba', 'Obame', 'Minko', 'Ella', 'Zue'];
        $birthYears = [2014, 2013, 2012, 2011, 2010, 2009];
        $studentUserId = DB::table('users')->where('email', 'eleve@eschool.ga')->value('id');
        $parentUserId = DB::table('users')->where('email', 'parent@eschool.ga')->value('id');
        $parentNames = [
            ['nom' => 'NDONG', 'prenom' => 'Marie', 'email' => 'parent@eschool.ga', 'telephone' => '+241 06 11 10 01', 'profession' => 'Commerçante'],
            ['nom' => 'MBA', 'prenom' => 'Christine', 'email' => 'parent2@eschool.ga', 'telephone' => '+241 06 11 10 02', 'profession' => 'Infirmière'],
            ['nom' => 'OBAME', 'prenom' => 'Sylvie', 'email' => 'parent3@eschool.ga', 'telephone' => '+241 06 11 10 03', 'profession' => 'Enseignante'],
            ['nom' => 'MINKO', 'prenom' => 'André', 'email' => 'parent4@eschool.ga', 'telephone' => '+241 06 11 10 04', 'profession' => 'Ingénieur'],
            ['nom' => 'ELLA', 'prenom' => 'Sandrine', 'email' => 'parent5@eschool.ga', 'telephone' => '+241 06 11 10 05', 'profession' => 'Avocate'],
            ['nom' => 'ZUE', 'prenom' => 'Daniel', 'email' => 'parent6@eschool.ga', 'telephone' => '+241 06 11 10 06', 'profession' => 'Administrateur'],
        ];
        $students = [];

        foreach ($parentNames as $index => $parentData) {
            DB::table('parents')->updateOrInsert(
                ['email' => $parentData['email']],
                $parentData + [
                    'user_id' => $index === 0 ? $parentUserId : null,
                    'telephone_secondaire' => null,
                    'adresse' => 'Libreville, Gabon',
                    'statut' => 'actif',
                    'observation' => 'Responsable de démonstration.',
                    'updated_at' => now(),
                ]
            );
        }

        foreach (array_keys($classes) as $classIndex => $className) {
            $students[$className] = [];
            $parentId = (int) DB::table('parents')->where('email', $parentNames[$classIndex]['email'])->value('id');

            for ($index = 0; $index < 4; $index++) {
                $studentIndex = ($classIndex * 4) + $index;
                $matricule = sprintf('DEMO-2026-%03d', $studentIndex + 1);
                $birthDate = sprintf('%04d-%02d-%02d', $birthYears[$classIndex], 3 + $index, 7 + $index);

                DB::table('eleves')->updateOrInsert(
                    ['matricule' => $matricule],
                    [
                        'matricule' => $matricule,
                        'user_id' => $studentIndex === 0 ? $studentUserId : null,
                        'nom' => $lastNames[$studentIndex % count($lastNames)],
                        'prenom' => $firstNames[$studentIndex],
                        'sexe' => $studentIndex % 2 === 0 ? 'masculin' : 'feminin',
                        'date_naissance' => $birthDate,
                        'lieu_naissance' => 'Libreville',
                        'nationalite' => 'Gabonaise',
                        'adresse' => 'Libreville, Gabon',
                        'telephone' => sprintf('+241 07 20 10 %02d', $studentIndex + 1),
                        'email' => sprintf('eleve.%02d@eschool.local', $studentIndex + 1),
                        'photo' => null,
                        'situation_particuliere' => null,
                        'statut' => 'inscrit',
                        'updated_at' => now(),
                    ]
                );

                $studentId = (int) DB::table('eleves')->where('matricule', $matricule)->value('id');
                $students[$className][] = $studentId;

                DB::table('eleve_parent')->updateOrInsert(
                    ['eleve_id' => $studentId, 'parent_id' => $parentId],
                    [
                        'eleve_id' => $studentId,
                        'parent_id' => $parentId,
                        'relation' => 'tuteur',
                        'responsable_principal' => true,
                        'responsable_financier' => true,
                        'updated_at' => now(),
                    ]
                );

                DB::table('inscriptions')->updateOrInsert(
                    ['eleve_id' => $studentId, 'annee_scolaire_id' => $anneeId],
                    [
                        'eleve_id' => $studentId,
                        'classe_id' => $classes[$className],
                        'annee_scolaire_id' => $anneeId,
                        'date_inscription' => '2026-09-01',
                        'statut' => 'confirmee',
                        'numero' => sprintf('INS-2026-%06d', $studentIndex + 1),
                        'type' => 'inscription',
                        'updated_at' => now(),
                    ]
                );
            }
        }

        $this->command?->info('24 élèves, 6 responsables et leurs inscriptions ont été créés.');

        return $students;
    }

    /**
     * @param  array<string, int>  $classes
     * @return array<string, array<int, int>>
     */
    private function seedSchedules(int $anneeId, array $classes): array
    {
        $teacherIds = DB::table('users')
            ->where('role_id', $this->requireValue('roles', ['code' => 'enseignant'], 'id'))
            ->orderBy('id')
            ->pluck('id')
            ->all();
        $matiereIds = DB::table('matieres')->where('actif', true)->orderBy('id')->pluck('id')->all();
        $salleIds = DB::table('salles')->where('actif', true)->orderBy('id')->pluck('id')->all();
        $days = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi'];
        $slots = [['08:00:00', '09:30:00'], ['10:00:00', '11:30:00']];
        $schedules = [];

        if ($teacherIds === [] || $matiereIds === [] || $salleIds === []) {
            throw new RuntimeException('Les enseignants, matières et salles doivent être initialisés avant les emplois du temps.');
        }

        foreach (array_keys($classes) as $classIndex => $className) {
            $schedules[$className] = [];

            foreach ($days as $dayIndex => $day) {
                foreach ($slots as $slotIndex => [$start, $end]) {
                    $matiereId = $matiereIds[($dayIndex + $slotIndex + $classIndex) % count($matiereIds)];
                    $teacherId = $teacherIds[$classIndex % count($teacherIds)];
                    $salleId = $salleIds[($classIndex + $slotIndex) % count($salleIds)];

                    DB::table('emplois_du_temps')->updateOrInsert(
                        [
                            'annee_scolaire_id' => $anneeId,
                            'classe_id' => $classes[$className],
                            'jour_semaine' => $day,
                            'heure_debut' => $start,
                        ],
                        [
                            'annee_scolaire_id' => $anneeId,
                            'classe_id' => $classes[$className],
                            'matiere_id' => $matiereId,
                            'enseignant_id' => $teacherId,
                            'salle_id' => $salleId,
                            'jour_semaine' => $day,
                            'heure_debut' => $start,
                            'heure_fin' => $end,
                            'type_cours' => $slotIndex === 0 ? 'CM' : 'TD',
                            'actif' => true,
                            'updated_at' => now(),
                        ]
                    );

                    $scheduleId = (int) DB::table('emplois_du_temps')
                        ->where('annee_scolaire_id', $anneeId)
                        ->where('classe_id', $classes[$className])
                        ->where('jour_semaine', $day)
                        ->where('heure_debut', $start)
                        ->value('id');
                    $schedules[$className][] = $scheduleId;
                }
            }
        }

        return $schedules;
    }

    /**
     * @param  array<string, int>  $classes
     * @param  array<string, array<int, int>>  $students
     * @param  array<string, array<int, int>>  $schedules
     */
    private function seedFollowUp(
        int $anneeId,
        array $classes,
        array $students,
        array $schedules,
        int $directionId
    ): void {
        $subjectIds = [
            'MATH' => $this->requireValue('matieres', ['code' => 'MATH'], 'id'),
            'FRAN' => $this->requireValue('matieres', ['code' => 'FRAN'], 'id'),
        ];
        $firstNoteId = null;

        foreach (array_keys($classes) as $classIndex => $className) {
            $schedule = DB::table('emplois_du_temps')->where('id', $schedules[$className][0])->first();

            if (! $schedule) {
                throw new RuntimeException("Emploi du temps absent pour {$className}");
            }

            foreach ($subjectIds as $subjectCode => $subjectId) {
                DB::table('evaluations')->updateOrInsert(
                    [
                        'annee_scolaire_id' => $anneeId,
                        'classe_id' => $classes[$className],
                        'matiere_id' => $subjectId,
                        'libelle' => "Évaluation {$subjectCode} - Trimestre 1",
                    ],
                    [
                        'annee_scolaire_id' => $anneeId,
                        'classe_id' => $classes[$className],
                        'matiere_id' => $subjectId,
                        'cree_par_id' => $schedule->enseignant_id,
                        'libelle' => "Évaluation {$subjectCode} - Trimestre 1",
                        'type' => 'Devoir',
                        'periode' => 'Trimestre 1',
                        'date_evaluation' => '2026-12-10',
                        'bareme' => 20,
                        'coefficient' => 1,
                        'updated_at' => now(),
                    ]
                );

                $evaluationId = (int) DB::table('evaluations')
                    ->where('annee_scolaire_id', $anneeId)
                    ->where('classe_id', $classes[$className])
                    ->where('matiere_id', $subjectId)
                    ->where('libelle', "Évaluation {$subjectCode} - Trimestre 1")
                    ->value('id');

                foreach ($students[$className] as $studentIndex => $studentId) {
                    $value = 11 + (($classIndex + $studentIndex + ($subjectCode === 'MATH' ? 0 : 2)) % 8);

                    DB::table('notes')->updateOrInsert(
                        ['evaluation_id' => $evaluationId, 'eleve_id' => $studentId],
                        [
                            'evaluation_id' => $evaluationId,
                            'eleve_id' => $studentId,
                            'valeur' => $value,
                            'observation' => $value >= 15 ? 'Très bon travail.' : 'Résultats satisfaisants.',
                            'saisi_par_id' => $schedule->enseignant_id,
                            'statut' => 'valide',
                            'valide_par_id' => $directionId,
                            'valide_le' => '2026-12-12 10:00:00',
                            'updated_at' => now(),
                        ]
                    );

                    $noteId = (int) DB::table('notes')
                        ->where('evaluation_id', $evaluationId)
                        ->where('eleve_id', $studentId)
                        ->value('id');
                    $firstNoteId ??= $noteId;
                }
            }

            foreach ($students[$className] as $studentIndex => $studentId) {
                $presenceStatus = ['present', 'present', 'retard', 'absent'][$studentIndex % 4];
                DB::table('presences')->updateOrInsert(
                    [
                        'emploi_du_temps_id' => $schedule->id,
                        'eleve_id' => $studentId,
                        'date' => '2026-12-18',
                    ],
                    [
                        'emploi_du_temps_id' => $schedule->id,
                        'annee_scolaire_id' => $anneeId,
                        'classe_id' => $classes[$className],
                        'matiere_id' => $schedule->matiere_id,
                        'eleve_id' => $studentId,
                        'date' => '2026-12-18',
                        'statut' => $presenceStatus,
                        'minutes_retard' => $presenceStatus === 'retard' ? 15 : null,
                        'motif' => $presenceStatus === 'absent' ? 'Absence non justifiée' : null,
                        'heure' => $schedule->heure_debut,
                        'justification' => null,
                        'observation' => 'Saisie de démonstration.',
                        'saisi_par_id' => $schedule->enseignant_id,
                        'updated_at' => now(),
                    ]
                );

                $average = 12 + (($classIndex + $studentIndex) % 6);
                DB::table('bulletins')->updateOrInsert(
                    [
                        'annee_scolaire_id' => $anneeId,
                        'eleve_id' => $studentId,
                        'periode' => 'Trimestre 1',
                    ],
                    [
                        'annee_scolaire_id' => $anneeId,
                        'classe_id' => $classes[$className],
                        'eleve_id' => $studentId,
                        'periode' => 'Trimestre 1',
                        'date_debut' => '2026-09-01',
                        'date_fin' => '2026-12-18',
                        'moyenne_generale' => $average,
                        'rang' => $studentIndex + 1,
                        'decision' => $average >= 10 ? 'Admis' : 'Sous surveillance',
                        'appreciation' => 'Travail sérieux et participation régulière.',
                        'donnees' => json_encode([
                            'matieres' => [
                                ['code' => 'MATH', 'moyenne' => $average + 1],
                                ['code' => 'FRAN', 'moyenne' => $average - 1],
                            ],
                        ], JSON_THROW_ON_ERROR),
                        'statut' => 'valide',
                        'cree_par_id' => $directionId,
                        'valide_par_id' => $directionId,
                        'valide_le' => '2026-12-18 12:00:00',
                        'updated_at' => now(),
                    ]
                );
            }

            DB::table('cahier_textes')->updateOrInsert(
                [
                    'annee_scolaire_id' => $anneeId,
                    'classe_id' => $classes[$className],
                    'matiere_id' => $schedule->matiere_id,
                    'date_seance' => '2026-12-18',
                ],
                [
                    'annee_scolaire_id' => $anneeId,
                    'classe_id' => $classes[$className],
                    'matiere_id' => $schedule->matiere_id,
                    'enseignant_id' => $schedule->enseignant_id,
                    'emploi_du_temps_id' => $schedule->id,
                    'date_seance' => '2026-12-18',
                    'heure_debut' => $schedule->heure_debut,
                    'heure_fin' => $schedule->heure_fin,
                    'chapitre' => 'Séquence de démonstration',
                    'theme' => 'Révision et application',
                    'contenu' => 'Activités guidées, exercices d’application et synthèse du chapitre.',
                    'objectifs' => 'Renforcer les acquis et préparer l’évaluation.',
                    'devoirs' => 'Exercices 1 à 5',
                    'date_remise_devoirs' => '2026-12-21',
                    'exercices' => 'Exercices issus du manuel de référence.',
                    'observations' => 'Séance bien suivie.',
                    'vise_par_id' => $directionId,
                    'vise_le' => '2026-12-18 16:00:00',
                    'commentaire_direction' => 'Contenu conforme au programme.',
                    'updated_at' => now(),
                ]
            );
        }

        if ($firstNoteId) {
            DB::table('historique_notes')->updateOrInsert(
                ['note_id' => $firstNoteId],
                [
                    'note_id' => $firstNoteId,
                    'valeur_ancienne' => 10,
                    'valeur_nouvelle' => 12,
                    'motif' => 'Correction après vérification du devoir.',
                    'modifie_par_id' => $directionId,
                    'updated_at' => now(),
                ]
            );
        }
    }

    /**
     * @param  array<string, int>  $classes
     */
    private function seedPreinscriptions(int $anneeId, array $classes, int $adminId): void
    {
        $niveauId = $this->requireValue('niveaux', ['code' => '6e'], 'id');

        foreach ([1, 2] as $index) {
            $matricule = sprintf('DEMO-PRE-%03d', $index);
            DB::table('eleves')->updateOrInsert(
                ['matricule' => $matricule],
                [
                    'matricule' => $matricule,
                    'nom' => $index === 1 ? 'KOUASSI' : 'MENGUE',
                    'prenom' => $index === 1 ? 'Nora' : 'Emmanuel',
                    'sexe' => $index === 1 ? 'feminin' : 'masculin',
                    'date_naissance' => $index === 1 ? '2014-08-12' : '2014-11-03',
                    'lieu_naissance' => 'Libreville',
                    'nationalite' => 'Gabonaise',
                    'adresse' => 'Libreville, Gabon',
                    'telephone' => sprintf('+241 07 30 20 %02d', $index),
                    'email' => sprintf('preinscrit.%02d@eschool.local', $index),
                    'statut' => 'preinscrit',
                    'updated_at' => now(),
                ]
            );

            $studentId = (int) DB::table('eleves')->where('matricule', $matricule)->value('id');
            DB::table('preinscriptions')->updateOrInsert(
                ['numero' => sprintf('PRE-2026-%03d', $index)],
                [
                    'numero' => sprintf('PRE-2026-%03d', $index),
                    'eleve_id' => $studentId,
                    'annee_scolaire_id' => $anneeId,
                    'classe_souhaitee_id' => $classes['6e A'],
                    'niveau_souhaite_id' => $niveauId,
                    'etablissement_origine' => 'École primaire de démonstration',
                    'statut' => 'preinscrite',
                    'pieces' => json_encode(['acte_naissance', 'bulletin', 'photo'], JSON_THROW_ON_ERROR),
                    'observation' => 'Dossier complet à examiner.',
                    'motif_rejet' => null,
                    'inscription_id' => null,
                    'cree_par_id' => $adminId,
                    'verifie_par_id' => $adminId,
                    'verifie_le' => '2026-12-18 09:00:00',
                    'decide_par_id' => null,
                    'decide_le' => null,
                    'updated_at' => now(),
                ]
            );
        }
    }

    /**
     * @param  array<string, int>  $classes
     * @param  array<string, array<int, int>>  $students
     */
    private function seedDocumentsAndDiscipline(
        int $anneeId,
        array $classes,
        array $students,
        int $adminId,
        int $directionId
    ): void {
        $studentId = $students['6e A'][0];

        DB::table('documents_eleves')->updateOrInsert(
            ['eleve_id' => $studentId, 'categorie' => 'bulletin', 'libelle' => 'Bulletin du trimestre 1'],
            [
                'eleve_id' => $studentId,
                'annee_scolaire_id' => $anneeId,
                'categorie' => 'bulletin',
                'libelle' => 'Bulletin du trimestre 1',
                'fichier_chemin' => 'documents-eleves/demo/bulletin-trimestre-1.pdf',
                'fichier_nom' => 'bulletin-trimestre-1.pdf',
                'mime' => 'application/pdf',
                'taille' => 128000,
                'archive' => false,
                'archive_le' => null,
                'depose_par_id' => $adminId,
                'updated_at' => now(),
            ]
        );

        DB::table('evenements_disciplinaires')->updateOrInsert(
            ['eleve_id' => $studentId, 'date_evenement' => '2026-12-16', 'titre' => 'Retard répété'],
            [
                'eleve_id' => $studentId,
                'annee_scolaire_id' => $anneeId,
                'classe_id' => $classes['6e A'],
                'type' => 'retard',
                'date_evenement' => '2026-12-16',
                'titre' => 'Retard répété',
                'description' => 'Trois retards observés au cours de la semaine.',
                'gravite' => 'mineure',
                'sanction' => 'avertissement',
                'date_debut' => null,
                'date_fin' => null,
                'date_convocation' => null,
                'lieu' => 'Vie scolaire',
                'decision' => 'Avertissement oral et suivi par le professeur principal.',
                'statut' => 'cloture',
                'parent_notifie' => true,
                'signale_par_id' => $directionId,
                'cloture_par_id' => $directionId,
                'cloture_le' => '2026-12-17 14:00:00',
                'updated_at' => now(),
            ]
        );
    }

    /**
     * @param  array<string, int>  $classes
     * @param  array<string, array<int, int>>  $students
     */
    private function seedExams(int $anneeId, array $classes, array $students, int $directionId): void
    {
        DB::table('examens')->updateOrInsert(
            ['annee_scolaire_id' => $anneeId, 'libelle' => 'Examen trimestriel 1'],
            [
                'annee_scolaire_id' => $anneeId,
                'niveau_id' => null,
                'libelle' => 'Examen trimestriel 1',
                'type' => 'trimestriel',
                'date_debut' => '2026-12-14',
                'date_fin' => '2026-12-18',
                'moyenne_admission' => 10,
                'statut' => 'publie',
                'description' => 'Examen de démonstration couvrant les matières principales.',
                'cree_par_id' => $directionId,
                'publie_le' => '2026-12-18 15:00:00',
                'updated_at' => now(),
            ]
        );

        $examenId = (int) DB::table('examens')
            ->where('annee_scolaire_id', $anneeId)
            ->where('libelle', 'Examen trimestriel 1')
            ->value('id');
        $teacherIds = DB::table('users')
            ->where('role_id', $this->requireValue('roles', ['code' => 'enseignant'], 'id'))
            ->orderBy('id')
            ->pluck('id')
            ->all();
        $salleIds = DB::table('salles')->orderBy('id')->pluck('id')->all();
        $epreuves = [
            ['code' => 'MATH', 'date' => '2026-12-14', 'start' => '08:00:00', 'end' => '10:00:00'],
            ['code' => 'FRAN', 'date' => '2026-12-15', 'start' => '08:00:00', 'end' => '10:00:00'],
            ['code' => 'ANGL', 'date' => '2026-12-16', 'start' => '08:00:00', 'end' => '10:00:00'],
        ];

        foreach ($epreuves as $epreuveIndex => $epreuve) {
            $matiereId = $this->requireValue('matieres', ['code' => $epreuve['code']], 'id');
            DB::table('examen_epreuves')->updateOrInsert(
                ['examen_id' => $examenId, 'matiere_id' => $matiereId],
                [
                    'examen_id' => $examenId,
                    'matiere_id' => $matiereId,
                    'date_epreuve' => $epreuve['date'],
                    'heure_debut' => $epreuve['start'],
                    'heure_fin' => $epreuve['end'],
                    'coefficient' => 1,
                    'bareme' => 20,
                    'updated_at' => now(),
                ]
            );

            $epreuveId = (int) DB::table('examen_epreuves')
                ->where('examen_id', $examenId)
                ->where('matiere_id', $matiereId)
                ->value('id');

            DB::table('examen_surveillants')->updateOrInsert(
                ['epreuve_id' => $epreuveId, 'user_id' => $teacherIds[$epreuveIndex % count($teacherIds)]],
                [
                    'epreuve_id' => $epreuveId,
                    'user_id' => $teacherIds[$epreuveIndex % count($teacherIds)],
                    'salle_id' => $salleIds[$epreuveIndex % count($salleIds)],
                    'updated_at' => now(),
                ]
            );
        }

        $candidateIndex = 0;
        foreach (array_keys($classes) as $className) {
            foreach ($students[$className] as $studentId) {
                $candidateIndex++;
                DB::table('examen_candidats')->updateOrInsert(
                    ['examen_id' => $examenId, 'eleve_id' => $studentId],
                    [
                        'examen_id' => $examenId,
                        'eleve_id' => $studentId,
                        'classe_id' => $classes[$className],
                        'salle_id' => $salleIds[$candidateIndex % count($salleIds)],
                        'numero' => sprintf('EX-2026-%03d', $candidateIndex),
                        'moyenne' => 11 + ($candidateIndex % 8),
                        'rang' => $candidateIndex,
                        'decision' => 'Admis',
                        'mention' => $candidateIndex % 3 === 0 ? 'Bien' : 'Assez bien',
                        'updated_at' => now(),
                    ]
                );

                $candidateId = (int) DB::table('examen_candidats')
                    ->where('examen_id', $examenId)
                    ->where('eleve_id', $studentId)
                    ->value('id');

                foreach ($epreuves as $epreuveIndex => $epreuve) {
                    $matiereId = $this->requireValue('matieres', ['code' => $epreuve['code']], 'id');
                    $epreuveId = (int) DB::table('examen_epreuves')
                        ->where('examen_id', $examenId)
                        ->where('matiere_id', $matiereId)
                        ->value('id');

                    DB::table('examen_notes')->updateOrInsert(
                        ['epreuve_id' => $epreuveId, 'candidat_id' => $candidateId],
                        [
                            'epreuve_id' => $epreuveId,
                            'candidat_id' => $candidateId,
                            'note' => 10 + (($candidateIndex + $epreuveIndex) % 10),
                            'absent' => false,
                            'saisi_par_id' => $teacherIds[$epreuveIndex % count($teacherIds)],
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
            throw new RuntimeException("Référence absente dans {$table} pour ".json_encode($where, JSON_THROW_ON_ERROR));
        }

        return (int) $value;
    }
}
