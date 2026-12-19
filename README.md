# eSchool API

API de gestion scolaire construite avec Laravel 13 et organisée en modules.

## Prérequis

- PHP 8.3 ou supérieur
- Composer
- MySQL

## Installation locale

Depuis le dossier `Back/eschool_api` :

```powershell
composer install
if (!(Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate
```

Configurez ensuite la connexion MySQL dans `.env` (`DB_HOST`, `DB_PORT`,
`DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD`), puis vérifiez la base ciblée et
appliquez les migrations :

```powershell
php artisan migrate:status
php artisan migrate
```

Pour les courriels de réinitialisation de mot de passe, de facturation et de
suivi scolaire, configurez le transport `MAIL_*` dans `.env` ainsi que
`FRONTEND_URL` (par exemple `http://127.0.0.1:4200` en développement).

### Initialisation des données

Deux seeders principaux sont disponibles :

- `DatabaseSeeder` initialise uniquement les données de référence nécessaires
  au fonctionnement de l'application : rôles, permissions, utilisateurs de
  départ, années scolaires, établissement, cycles, niveaux, séries, matières
  et salles.
- `DemoDatabaseSeeder` ajoute uniquement des données de démonstration
  représentatives : classes, élèves, inscriptions, emplois du temps, notes,
  factures, orientations, communications et journaux d'activité.

Pour une mise en production ou une installation réelle, utilisez uniquement le
seeder de référence :

```powershell
php artisan db:seed
```

Sur une base entièrement vide, vous pouvez aussi utiliser :

```powershell
php artisan migrate:fresh --seed
```

Pour une base locale destinée à découvrir l'application à 100 %, initialisez
d'abord les données de référence, puis lancez le jeu de démonstration :

```powershell
php artisan migrate:fresh --seed
php artisan db:seed --class="Database\Seeders\DemoDatabaseSeeder"
```

Le seeder de démonstration est idempotent : vous pouvez le relancer sans
dupliquer les données. Ne l'utilisez pas sur une base de production. Pour
ajouter uniquement les permissions des modules complémentaires sans recréer
les comptes, lancez :

```powershell
php artisan db:seed --class="Modules\Admin\Database\Seeders\ModulesComplementairesSeeder"
```

## Démarrage local

Lancez ces commandes dans des terminaux distincts depuis `Back/eschool_api` :

```powershell
php artisan queue:work --tries=1
php artisan serve
```

Pour le planificateur, utilisez `php artisan schedule:work` sous Windows. Sur un
serveur Linux, configurez le cron Laravel qui exécute `php artisan schedule:run`
chaque minute. La sauvegarde automatique est planifiée chaque jour à 2 h et
les rappels d’échéances de paiement chaque jour à 7 h.

Depuis `Web/eschool_web`, démarrez le frontend dans un autre terminal :

```powershell
npm install
npm start
```

## Modules

- **Admin** : utilisateurs, rôles, permissions, personnel et journal d'activité.
- **Paramètres** : établissement, années scolaires, cycles, niveaux et séries.
- **Pédagogie** : élèves, parents, inscriptions/réinscriptions, évaluations,
  notes, appels, bulletins, dossiers scolaires, discipline, cahier de textes
  et examens.
- **Finance** : frais, tarifs, factures, échéanciers, paiements, reçus, dépenses,
  bourses, vacations, paies et situations financières.
- **Communication** : annonces, notifications, messagerie et portail parent/élève.
- **Orientation** : campagnes, vœux, décisions et réorientations.
- **Reporting** : tableaux de bord, statistiques et rapports exportables.
- **Socle commun** : permissions, sauvegardes/restaurations, exports et journal
  d'activité.

Les routes API protégées utilisent Sanctum. La documentation technique des
routes est disponible avec `php artisan route:list`.

La page Paramètres permet de définir le seuil de paiement requis pour confirmer
une inscription et la durée de validité des sessions. Les notes saisies restent
en attente jusqu’à leur validation par la Direction; seuls les résultats validés
sont visibles dans les espaces famille et les bulletins.

## Tests

```powershell
php artisan test
```

Avant d’appliquer des migrations sur une base partagée, vérifiez toujours
`php artisan migrate:status` et effectuez une sauvegarde.
