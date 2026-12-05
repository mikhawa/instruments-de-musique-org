# GitHub Actions — workflow « Qualité »

Ce document décrit le seul workflow du dépôt, `.github/workflows/qualite.yml`. Il lance l'analyse statique (PHPStan) et la vérification de style (php-cs-fixer). Il ne lance ni PHPUnit ni de base de données.

> Statut : le workflow est écrit mais **n'a pas encore été exécuté sur GitHub**. Sa première exécution reste à vérifier.

## 1. Déclencheurs, concurrence, permissions

- **Déclencheurs** : `push` sur la branche `main`, et tout `pull_request`. Les pushs sur les branches de travail ne déclenchent pas le workflow, ce qui évite un double run push + PR ; chaque branche reste vérifiée dès l'ouverture d'une PR.
- **`concurrency`** : groupe `${{ github.workflow }}-${{ github.ref }}` avec `cancel-in-progress: true`. Un nouveau commit annule le run précédent de la même branche ou PR.
- **`permissions`** : `contents: read` (lecture du dépôt seule).
- **Variables d'environnement** (`env`) :
  - `PHP_VERSION: '8.5'` ;
  - `PHP_EXTENSIONS: intl, pdo_mysql, zip, gd`, alignées sur l'image Docker de dev (`docker/php/Dockerfile`).

## 2. Les deux jobs

Les jobs sont indépendants et tournent en parallèle sur `ubuntu-latest`.

### Job `phpstan` (« PHPStan », 15 min max)

1. `actions/checkout@v4`.
2. `shivammathur/setup-php@v2` : PHP 8.5, extensions ci-dessus, Composer, sans couverture (`coverage: none`).
3. Calcul du chemin du cache Composer (`composer config cache-files-dir`).
4. `actions/cache@v4` sur ce chemin, clé `composer-<OS>-<hash de composer.lock>`.
5. `composer install --no-interaction --no-progress --prefer-dist`.
6. `php bin/console cache:warmup --env=dev` : génère le conteneur compilé dev (voir §3.2).
7. `actions/cache@v4` sur `var/cache/phpstan`, clé `phpstan-<OS>-<sha du commit>`, avec repli sur `phpstan-<OS>-`.
8. `vendor/bin/phpstan analyse --memory-limit=1G --no-progress`.

### Job `php-cs-fixer` (10 min max)

1. Checkout, PHP 8.5 et extensions, Composer (mêmes étapes que ci-dessus).
2. Cache Composer (même clé que le job PHPStan).
3. `composer install`.
4. `actions/cache@v4` sur `.php-cs-fixer.cache`, clé `php-cs-fixer-<OS>-<sha>`, avec repli sur `php-cs-fixer-<OS>-`.
5. `vendor/bin/php-cs-fixer fix --dry-run --diff --show-progress=none`.

Le job ne réécrit aucun fichier : il échoue si une modification de style serait nécessaire, et affiche le diff.

## 3. PHPStan

Configuration : `phpstan.dist.neon`.

### 3.1 Périmètre et niveau

- Niveau **8**.
- Chemins analysés : `src` et `tests`.
- Extensions `phpstan/phpstan-symfony` et `phpstan/phpstan-doctrine`, chargées automatiquement par `phpstan/extension-installer`.
- Cache : `tmpDir: var/cache/phpstan`.

### 3.2 Pourquoi `cache:warmup --env=dev` avant l'analyse

`phpstan.dist.neon` pointe `symfony.containerXmlPath` vers `var/cache/dev/App_KernelDevDebugContainer.xml`. L'extension Symfony lit ce conteneur compilé pour connaître les services. Sans l'étape de warmup, le fichier n'existe pas dans un checkout propre et l'analyse ne dispose pas du conteneur.

### 3.3 Pourquoi aucune base de données n'est nécessaire

Les chargeurs `tools/phpstan/object-manager.php` et `tools/phpstan/console-application.php` démarrent le kernel, mais Doctrine ne se connecte pas à la base pendant la compilation du conteneur. `serverVersion=11.4.0-MariaDB` est fixé dans `DATABASE_URL` (fichier `.env`), ce qui évite à Doctrine d'interroger le serveur pour connaître sa version. Le job n'a donc pas de service MariaDB.

### 3.4 Exclusion limitée aux entités (ADR 0001)

```neon
ignoreErrors:
    - identifier: doctrine.columnType   # path: src/Entity/*
    - identifier: doctrine.associationType   # path: src/Entity/*
```

Justification (commentaire dans le fichier et ADR 0001) : les entités sont construites vides, puis remplies par les formulaires ou EasyAdmin. Le slug, clé primaire, est posé une seule fois après construction. Les propriétés sont donc nullables avant persistance ; la contrainte NOT NULL est garantie par le validateur et par la base. L'exclusion ne doit pas être étendue hors de `src/Entity`.

### 3.5 Pas de baseline

Il n'existe **pas** de `phpstan-baseline.neon`. Toute nouvelle erreur de niveau 8 fait échouer la CI.

## 4. php-cs-fixer

Configuration : `.php-cs-fixer.dist.php`.

- Règle unique : `@Symfony` (jeu de règles officiel Symfony).
- Périmètre : tout le projet (`in(__DIR__)`), sauf `var/`, `config/bundles.php` et `config/reference.php` (fichiers réécrits par Flex).
- En CI : `--dry-run --diff` (vérification seule, aucune écriture).

## 5. Reproduire en local

Les commandes s'exécutent dans le conteneur `php` (voir `docs/devops/docker-setup.md`, à créer).

```bash
# Analyse statique, comme le job PHPStan
docker compose exec php vendor/bin/phpstan analyse --memory-limit=1G

# Vérification de style, comme le job php-cs-fixer
docker compose exec php vendor/bin/php-cs-fixer fix --dry-run --diff
```

Alias disponibles dans le shell du conteneur (`docker compose exec php bash`, définis dans `docker/php/bash_aliases`) :

```bash
docker compose exec php bash
phpstan        # vendor/bin/phpstan analyse --memory-limit=1G
csfix          # ./vendor/bin/php-cs-fixer fix (corrige les fichiers)
```

Pour corriger le style, lancer `csfix` (il modifie les fichiers), puis relancer la version `--dry-run` pour confirmer. PHPStan ne corrige rien : les erreurs se corrigent à la main.

Pour générer le conteneur dev si `var/cache/dev` est absent :

```bash
docker compose exec php php bin/console cache:warmup --env=dev
```

## 6. Limites et suite

- Le workflow **n'a pas encore été exécuté sur GitHub** : son premier run reste à vérifier.
- Les actions sont épinglées sur une **version majeure** (`@v4`, `@v2`), et non sur un SHA de commit.
- **Non couverts en CI** : PHPUnit, MariaDB et les migrations. La CI complète reste à faire (point « À faire » de `.claude/MEMORY.md`).
- **Déploiement en préproduction non couvert** : `docs/devops/vps-preprod.md` reste à créer.
