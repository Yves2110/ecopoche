# EcoPoche

Application de gestion budgétaire personnelle (Laravel 12, Blade, Alpine.js). L’interface est en français et les montants sont affichés dans la devise choisie par l’utilisateur.

## Prérequis

- PHP 8.2+
- Composer
- Node.js 20+
- MySQL 8+

## Installation locale

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate
npm install
npm run build
php artisan serve
```

Renseigner dans `.env` : `APP_NAME=EcoPoche`, `APP_LOCALE=fr`, `APP_TIMEZONE=Africa/Abidjan`, la connexion MySQL, et `CRON_TOKEN`.

Les comptes de démonstration ne sont créés qu’en local via `php artisan db:seed`. Définir `SEED_PASSWORD` ou laisser le seeder générer un mot de passe. Ne jamais lancer `db:seed` en production.

## Tests

```bash
php artisan test
```

Les tests utilisent la base MySQL `ecopoche_test` (voir `phpunit.xml`).

## Production

Voir [docs/DEPLOIEMENT.md](docs/DEPLOIEMENT.md) pour le déploiement, les sauvegardes et le cron HTTP.
