# Étape 1 : stack Docker de dev

- **Date** : 2026-12-04 10:22
- **Branche** : feature/01-dockerisation

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, mise à jour de PLAN.md, CLAUDE.md et de la mémoire, rédaction de la fiche |
| devops | sonnet | création de la stack (5 services), build et démarrage, contrôles : OK |
| verificateur | haiku | vérification de la stack : OK (lints Symfony et PHPUnit non exécutables, squelette absent) |

**Échecs et reprises** : aucun au niveau des agents. En cours de mission, `devops` a corrigé trois points : `docker-php-ext-install opcache` échoue en PHP 8.5 (opcache intégré, ligne retirée) ; port hôte 3306 refusé par Docker Desktop (passé en 3307) ; préfixe `127.0.0.1:` du mapping refusé (retiré).

## Fichier(s) modifié(s)

- `compose.yaml` — créé
- `docker/php/Dockerfile` — créé
- `docker/php/conf.d/dev.ini` — créé
- `docker/nginx/default.conf` — créé
- `.env.docker.dist` — créé
- `.dockerignore` — créé
- `.gitignore` — modifié
- `PLAN.md` — modifié
- `CLAUDE.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-04_10-22_Etape-1-stack-Docker-dev.md` — créé

Remarque : une première version des fichiers Docker a été committée par l'utilisateur pendant la mission (commit `22eb24b` « first docker files ») ; il reste à committer les corrections de `compose.yaml`, `.env.docker.dist` et `docker/php/Dockerfile` (port 3307, opcache).

## Résumé des changements

- `compose.yaml` : `nginx` (8000, racine `public/`, dépôt monté en lecture seule), `php` (8.5-fpm construit localement), `database` (MariaDB 11.4, volume persistant, healthcheck), `phpmyadmin` (8080), `mailer` (Mailpit, 8025, SMTP 1025 interne).
- Image PHP : `intl`, `pdo_mysql`, `zip`, `gd` (jpeg/webp/freetype), opcache intégré, Composer 2.11, utilisateur `app` UID/GID 1000 ; `dev.ini` (512M, uploads 12M / post 16M, Europe/Brussels).
- Nginx : front controller Symfony, `/uploads/` servi directement, `client_max_body_size` 16M.
- Variables Compose préfixées `DEV_`, surchargeables via `.env.docker` (ignoré par git, modèle `.env.docker.dist`).
- PLAN.md : étape 1 cochée, étape 2 complétée (génération du squelette via `/tmp/skel`, `DATABASE_URL` et `MAILER_DSN`).
- CLAUDE.md §3 : port MariaDB hôte 3307 et usage de `.env.docker`.

## Raison

Étape 1 de PLAN.md : base d'exécution pour le squelette Symfony (étape 2).

## Vérification

`verificateur` : **OK**. `docker compose config -q` OK ; database et mailer healthy, nginx, php, phpmyadmin running ; PHP 8.5.13 avec les extensions attendues ; Composer 2.11.3 ; uid 1000 ; connexion PDO à MariaDB 11.4.10 OK ; phpMyAdmin et Mailpit 200, nginx 404 (attendu, pas de `public/`) ; `nginx -t` OK. Lints Symfony et PHPUnit non exécutables (squelette absent), à lancer dès l'étape 2.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire », « Décisions » et « Points ouverts » mis à jour.

## Message de commit proposé

```
feat: stack Docker de dev (nginx, php 8.5-fpm, MariaDB 11.4, phpMyAdmin, Mailpit)
```
