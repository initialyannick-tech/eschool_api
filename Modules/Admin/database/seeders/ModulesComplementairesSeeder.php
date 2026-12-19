<?php

namespace Modules\Admin\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Admin\Models\Permission;
use Modules\Admin\Models\Role;

/**
 * Permissions des modules ajoutés (préinscriptions, dossier scolaire, discipline,
 * cahier de textes, examens, finances complémentaires, orientation, reporting,
 * journal d'activité et sauvegardes).
 *
 * Idempotent : peut être relancé sans dupliquer les permissions ni les attributions.
 *   php artisan db:seed --class="Modules\Admin\Database\Seeders\ModulesComplementairesSeeder"
 */
class ModulesComplementairesSeeder extends Seeder
{
    /** Nouvelles permissions qui n'existaient pas dans le référentiel initial. */
    private const NOUVELLES = [
        'sauvegarde.management' => 'Gestion des sauvegardes et restaurations',
    ];

    /**
     * Permissions accordées par rôle (en plus de celles déjà attribuées).
     *
     * @var array<string, array<int, string>>
     */
    private const ATTRIBUTIONS = [
        'direction' => [
            'preinscription.consulter', 'preinscription.valider', 'preinscription.rejeter', 'inscription.consulter', 'inscription.valider',
            'reinscription.valider', 'dossier_scolaire.consulter', 'document_eleve.consulter',
            'discipline.management', 'sanction.management', 'convocation.management', 'incident.management', 'observation.management', 'avertissement.management',
            'cahier_texte.consulter', 'examen.consulter', 'resultat_examen.consulter', 'examen_session.management',
            'bourse.valider', 'bourse.beneficiaires', 'vacation.consulter', 'vacation.valider', 'salaire.consulter', 'salaire.valider',
            'orientation.management', 'orientation.valider', 'reorientation.management',
            'statistique.scolaire', 'statistique.financiere', 'export.pdf', 'export.excel', 'export.csv', 'audit.consulter',
            'annee_scolaire.consulter',
        ],
        'administration' => [
            'preinscription.creer', 'preinscription.consulter', 'preinscription.modifier', 'inscription.creer', 'inscription.consulter',
            'inscription.modifier', 'reinscription.creer', 'classe.affecter_eleve', 'document_eleve.creer', 'document_eleve.consulter',
            'document_eleve.supprimer', 'carte_scolaire.generer', 'incident.management', 'observation.management', 'convocation.management',
            'examen_candidat.management', 'examen_salle.management', 'surveillant.management', 'orientation.3e', 'orientation.5e', 'orientation.terminale',
            'statistique.scolaire', 'export.pdf', 'export.excel', 'export.csv', 'etablissement.management', 'annee_scolaire.management',
        ],
        'enseignant' => [
            'cahier_texte.consulter', 'cahier_texte.creer', 'cahier_texte.modifier', 'incident.management', 'observation.management',
            'dashboard.consulter',
        ],
        'comptable' => [
            'echeancier.management', 'echeancier.creer', 'echeancier.modifier', 'bourse.criteres', 'bourse.eligibilite',
            'vacation.consulter', 'vacation.creer', 'vacation.modifier', 'salaire.consulter', 'salaire.prime', 'salaire.retenue',
            'statistique.financiere', 'export.pdf', 'export.excel', 'export.csv', 'categorie_depense.management',
        ],
        'parent' => ['espace_parent.consulter', 'resultat_examen.consulter'],
        'eleve' => ['espace_eleve.consulter', 'resultat_examen.consulter'],
    ];

    public function run(): void
    {
        foreach (self::NOUVELLES as $code => $libelle) {
            Permission::query()->firstOrCreate(['code' => $code], ['libelle' => $libelle]);
        }

        $superAdmin = Role::query()->where('code', 'super_admin')->first();
        $superAdmin?->permissions()->syncWithoutDetaching(Permission::query()->pluck('id'));

        foreach (self::ATTRIBUTIONS as $roleCode => $codes) {
            $role = Role::query()->where('code', $roleCode)->first();
            if (! $role) {
                continue;
            }
            $ids = collect($codes)->map(fn (string $code) => Permission::query()->firstOrCreate(['code' => $code], ['libelle' => $code])->id);
            $role->permissions()->syncWithoutDetaching($ids->all());
        }
    }
}
