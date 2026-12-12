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
`DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD`), puis vérifiez la base ciblée :

```powershell
php artisan migrate:status
php artisan migrate
php artisan serve
```

Sur une base locale vide uniquement, les données de référence peuvent être
initialisées avec `php artisan db:seed`. Vérifiez les seeders avant de les
relancer sur une base contenant déjà des données.

## Modules

- **Admin** : utilisateurs, rôles, permissions et dossiers du personnel.
- **Pédagogie** : élèves, parents, classes, inscriptions, évaluations, notes,
  appels et bulletins.
- **Finance** : frais, factures et paiements.
- **Communication** : annonces, notifications, messagerie et espace parent/élève.

Les routes API protégées utilisent Sanctum. La documentation technique des
routes est disponible avec `php artisan route:list`.

## Tests

```powershell
php artisan test
```

Avant d’appliquer des migrations sur une base partagée, vérifiez toujours
`php artisan migrate:status` et effectuez une sauvegarde.
