# Étape 2 — Squelette Symfony 7.4 LTS (webapp)

- **Date** : 2026-12-04 10:32
- **Branche** : feature/02-symfony74-webapp

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, ajout de `declare(strict_types=1);` aux fichiers PHP générés, contre-vérification, rédaction de la fiche, mise à jour de MEMORY.md et PLAN.md |
| dev-symfony | sonnet | squelette `symfony/skeleton:7.4.*` + `webapp` généré dans le conteneur php puis copié dans le dépôt ; `.env` configuré ; OK |
| verificateur | haiku | lints container / Twig / YAML, PHPUnit (aucun test), connexion BDD, HTTP 404 « Welcome to Symfony! », contrôle git/secrets : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `.gitignore` — modifié
- `.editorconfig` — créé
- `.env` — créé
- `.env.dev` — créé
- `.env.test` — créé
- `assets/app.js` — créé
- `assets/controllers.json` — créé
- `assets/controllers/csrf_protection_controller.js` — créé
- `assets/controllers/hello_controller.js` — créé
- `assets/stimulus_bootstrap.js` — créé
- `assets/styles/app.css` — créé
- `bin/console` — créé
- `bin/phpunit` — créé
- `composer.json` — créé
- `composer.lock` — créé
- `config/bundles.php` — créé
- `config/packages/asset_mapper.yaml` — créé
- `config/packages/cache.yaml` — créé
- `config/packages/csrf.yaml` — créé
- `config/packages/debug.yaml` — créé
- `config/packages/doctrine.yaml` — créé
- `config/packages/doctrine_migrations.yaml` — créé
- `config/packages/framework.yaml` — créé
- `config/packages/mailer.yaml` — créé
- `config/packages/messenger.yaml` — créé
- `config/packages/monolog.yaml` — créé
- `config/packages/notifier.yaml` — créé
- `config/packages/property_info.yaml` — créé
- `config/packages/routing.yaml` — créé
- `config/packages/security.yaml` — créé
- `config/packages/translation.yaml` — créé
- `config/packages/twig.yaml` — créé
- `config/packages/ux_turbo.yaml` — créé
- `config/packages/validator.yaml` — créé
- `config/packages/web_profiler.yaml` — créé
- `config/preload.php` — créé
- `config/reference.php` — créé
- `config/routes.yaml` — créé
- `config/routes/framework.yaml` — créé
- `config/routes/security.yaml` — créé
- `config/routes/web_profiler.yaml` — créé
- `config/services.yaml` — créé
- `importmap.php` — créé
- `migrations/.gitignore` — créé
- `phpunit.dist.xml` — créé
- `public/index.php` — créé
- `src/Controller/.gitignore` — créé
- `src/Entity/.gitignore` — créé
- `src/Kernel.php` — créé
- `src/Repository/.gitignore` — créé
- `symfony.lock` — créé
- `templates/base.html.twig` — créé
- `tests/bootstrap.php` — créé
- `translations/.gitignore` — créé
- `.env.local` — créé (non versionné, contient l'APP_SECRET de dev)
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié

## Résumé des changements

- Symfony 7.4.25 (LTS) sur PHP 8.5.13, pack `webapp` (Doctrine, Twig, AssetMapper, Stimulus, Turbo, Security, Mailer, Messenger, PHPUnit…).
- `.env` : `DATABASE_URL` vers `database:3306` (MariaDB 11.4), `MAILER_DSN=smtp://mailer:1025`, `APP_SECRET` vide ; le secret de dev est déplacé dans `.env.local`.
- Les `compose.yaml` / `compose.override.yaml` générés par les recettes Flex ont été écartés : notre `compose.yaml` reste intact.
- `.gitignore` : ajout de `/config/secrets/prod/prod.decrypt.private.php` et `/assets/vendor/`.
- `declare(strict_types=1);` ajouté à `src/Kernel.php`, `public/index.php`, `tests/bootstrap.php` et `config/preload.php`. Les fichiers gérés par Flex (`config/bundles.php`, `config/reference.php`, `importmap.php`) ne l'ont pas : Flex les réécrit.

## Raison

Étape 2 de PLAN.md : poser le socle applicatif avant l'installation des bundles (étape 3).

## Vérification

`verificateur` : **OK** (lint:container, lint:twig, lint:yaml, PHPUnit sans test, `dbal:run-sql "SELECT 1"`, `http://localhost:8000` répond 404 « Welcome to Symfony! », aucun secret ni `.env.local`/`vendor/`/`var/` suivi). Après l'ajout de `strict_types`, la session principale a contre-vérifié : `php -l` sur les 4 fichiers, lint:container, HTTP et PHPUnit : OK.
Note : `.env.test` contient la valeur de test standard `APP_SECRET='$ecretf0rt3st'` (secret factice de la recette, versionnable).

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise, À faire, Décisions).

## Message de commit proposé

```
feat: squelette Symfony 7.4 LTS (webapp) connecté à MariaDB et Mailpit
```
