# Déploiement EcoPoche (Infomaniak / mutualisé)

## Avant mise en ligne

1. Sauvegarde MySQL (export phpMyAdmin).
2. Ne jamais exécuter `migrate:fresh` ni `db:seed` en production.
3. Vérifier `.env` : `APP_ENV=production`, `APP_DEBUG=false`, `APP_TIMEZONE=Africa/Abidjan`, `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`, `CRON_TOKEN` long et unique, secrets hors git.
4. Si le site est derrière le proxy HTTPS d’Infomaniak : `TRUSTED_PROXIES=*`. En production, les URL HTTPS restent forcées même sans cette variable.

## Mise à jour de la production

Dans le répertoire de l’application, en SSH :

```bash
php artisan down --retry=60
git pull origin main
composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan up
```

`public/build` n’est pas versionné. Si Node.js n’est pas disponible sur l’hébergement, lancer `npm ci && npm run build` en local puis envoyer le dossier `public/build` sur le serveur.

## Cron (tâches planifiées + file d'attente)

Configurer un appel HTTP **POST chaque minute** vers `https://votre-domaine.com/cron` avec l’en-tête :

```
Authorization: Bearer VOTRE_CRON_TOKEN
```

Exemple :

```bash
curl -X POST https://votre-domaine.com/cron -H "Authorization: Bearer VOTRE_CRON_TOKEN"
```

Le jeton ne doit plus figurer dans l’URL. L’ancien appel `GET /cron/{token}` n’est plus accepté.

Cela exécute `schedule:run` et traite les jobs en attente (`queue:work --stop-when-empty`).

## Tests locaux

```bash
php artisan test
```

Utiliser uniquement `php artisan test` (base `ecopoche_test`).
