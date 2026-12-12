# TP-WEB2026-Symfony-With-Claude

Création d'un site de présentation et ecommerce sur les instruments de musique

## Projet instruments de musique

Tous les instruments de musique du monde, présentations, histoire, vente en ligne d'instruments rares

## URL de dev

  - Site Symfony (via Nginx) : http://localhost:8000
  - phpMyAdmin : http://localhost:8080
  - Mailpit (Emails) : http://localhost:8025

## Utilisateurs de dev

| Rôle | Email | Mot de passe |
|------|-------|--------------|
| Administrateur (`ROLE_ADMIN`) | `admin@example.test` | `admin-demo-2026` |
| Client (`ROLE_USER`) | `client@example.test` | `client-demo-2026` |

Back-office (`/admin`, rôle `ROLE_ADMIN`) : voir [docs/admin/back-office.md](docs/admin/back-office.md). Premier administrateur : `docker compose exec php php bin/console app:utilisateur:role-admin <email>`.

Comptes créés par les fixtures : `docker compose exec php php bin/console doctrine:fixtures:load -n` (alias `dfl` dans le conteneur). Le rechargement vide la base de dev.

## Raccourcis

Tous créés depuis la commande `nano ~/.bashrc` dans 

### WSL

```bash
# Lance Docker
alias dup='docker compose up -d --build'
# Rentre dans l'image PHP
alias uphp='docker compose exec php sh'
# Arrête Docker
alias ddo='docker compose down'
```

### GIT (Windows)

```bash
alias gs='git status'
alias ga='git add .'
alias gc='git commit'
alias gps='git push'
alias gpu='git pull'
alias gr='git remote -v'
alias gb='git branch'
alias gf='git fetch --all'
```

### Image Docker PHP en dev

Ces raccourcis sont intégrés à l'image PHP (`docker/php/bash_aliases`, copié dans `~/.bash_aliases`) : ils sont disponibles dans `docker compose exec php sh` comme dans `docker compose exec php bash` après un `docker compose up -d --build`.

```bash
# Dans l'image PHP 8.5-FPM, dans le bash de WSL après un uphp
# --- Symfony ---
alias pbc='php bin/console'
alias cc='php bin/console cache:clear'
# --- Doctrine ---
alias ddc='php bin/console doctrine:database:create'
alias mm='php bin/console make:migration'
alias dmm='php bin/console doctrine:migrations:migrate --no-interaction'
alias dfl='php bin/console doctrine:fixtures:load --no-interaction'
# --- Tests ---
alias test='php bin/phpunit --no-coverage'
alias testv='php bin/phpunit --no-coverage --testdox'
alias phpstan='vendor/bin/phpstan analyse --memory-limit=1G'
alias csfix='./vendor/bin/php-cs-fixer fix'
alias php-cs-fixer='./vendor/bin/php-cs-fixer fix'
alias lint='php bin/console lint:twig templates/ && php bin/console lint:yaml config/ && php bin/console lint:container'
alias asset='php bin/console cache:clear --env=dev && php bin/console importmap:install && php bin/console asset-map:compile --env=dev'
# --- Composer ---
alias ci='composer install'
alias cu='composer update'
alias cval='composer validate --strict'
alias caudit='composer audit'

```

## Liste des commandes claudes

- [Complètes](https://github.com/WebDevCF2m2026/Cours-Claude-Code-novembre-2026/blob/main/README.md)
- [Résumé](RESUME.md)

## Prérequis à installer

[Prérequis à installer pour le projet](PREREQUIS.md)

## Plan pour bien débuter

[Plan pour débuter](PLAN.md)

# E-Commerce Sandbox (Symfony 7.4 LTS)

**Objectif** : Présentation d'une liste de tous les instruments de musiques par familles et par nom. Ce dépôt contient aussi une plateforme e-commerce (sandbox / démonstrateur technique) construite avec **Symfony 7.4 LTS**.
L'objectif est de produire un code de qualité production (architecture propre, typage strict, transactions ACID) tout en simulant les processus externes lourds (paiement, expédition, emails). Le paiement réel (Stripe) viendra dans un deuxième temps

**Public cible** : Passionnés de musique et personnes à la recherche d'informations sur des instruments, vente d'instruments rares

**Langue du projet** : Ce projet se fait entièrement en français : code (commentaires, messages de validation, noms de commits), documentation, et échanges. Par contre, il sera dans un second temps mis en dans des langues étrangères :

- Anglais
- Espagnol
- Portugais

**Stack** : Symfony 7.4 LTS --webapp | PHP 8.5 | MariaDB 11.4 | Docker en development | ImportMap | AssetMapper | Symfony UX.

**Stack Docker de dev** : 

En `WSL` sous Windows 11, utilisation d'images Docker

6 services : `nginx`, `php` (8.5-fpm), `worker` (file d'emails Messenger), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit). 

**Base de test** : le script `docker/mariadb/initdb/01-grant-test.sh` (exécuté à la première création du volume) accorde à l'utilisateur `DEV_DB_USER` les droits sur `<base>_test%` (ParaTest inclus). Sur un volume existant, il faut appliquer le GRANT une fois à la main (non destructif, sans redémarrage).

- **Langage :** PHP 8.5+ (`declare(strict_types=1);` obligatoire en haut de chaque fichier PHP).
- **ORM :** Doctrine ORM 3.x (Migrations obligatoires, aucun `doctrine:schema:update --force`).
- **Front-end :** Twig + **AssetMapper** (zéro Node.js / Webpack) + **Symfony UX** (`ux-twig-component`, `ux-live-component`, `ux-turbo`).
- **Gestion des Images :** `VichUploaderBundle` + `LiipImagineBundle` pour la génération de miniatures, stockées dans `public/uploads/products/`.
- **Back-office :** `EasyAdminBundle` 5.

**Environnements** : dev (Docker local) → préproduction (GitHub CI) | La production se fera dans un second temps.

