# Stack Docker de développement

Stack de dev décrite par `compose.yaml` (projet Compose `instruments`) et les fichiers de `docker/`. Toutes les commandes Symfony, Composer et PHPUnit s'exécutent dans le conteneur `php`.

Référence : [CLAUDE.md §2–3](../../CLAUDE.md) (services et commandes), [ADR 0004](../architecture/decisions/0004-paiement-factice-stock-email.md) (worker et emails).

---

## 1. Services

| Service | Image | Rôle | Accès hôte |
|---|---|---|---|
| `nginx` | `nginx:1.27-alpine` | Serveur HTTP. Sert `public/` et transmet les `.php` à `php:9000` (FastCGI). Monte le dépôt en lecture seule. | http://localhost:8000 |
| `php` | build `docker/php` (`php:8.5-fpm`) | php-fpm (port 9000), Composer, console, PHPUnit. Point d'entrée des commandes `docker compose exec php …`. | — |
| `worker` | même image que `php` | Consommateur Messenger : `messenger:consume async` (emails). Voir §4. | — |
| `database` | `mariadb:11.4` | Base `app` (et bases `app_test*`). Healthcheck `healthcheck.sh --connect --innodb_initialized`. | `127.0.0.1:3307` → 3306 (voir note §2) |
| `phpmyadmin` | `phpmyadmin:5` | Administration de la base (`PMA_HOST=database`). | http://localhost:8080 |
| `mailer` | `axllent/mailpit:latest` | Serveur SMTP de dev (`mailer:1025`) et interface web. | http://localhost:8025 |

Ordre de démarrage : `database` (healthy) → `php` → `nginx` ; `worker` attend `database` (healthy) et `mailer`.

Volumes nommés : `database_data` (données MariaDB), `composer_cache` (cache Composer du conteneur `php`).

### Image `php`

`docker/php/Dockerfile` :

- `php:8.5-fpm` avec les extensions `intl`, `pdo_mysql`, `zip`, `gd` ; Composer 2 copié depuis `composer:2` ; opcache est intégré au noyau.
- Pas de Node.js (AssetMapper).
- Configuration de dev : `docker/php/conf.d/dev.ini` (`memory_limit = 512M`, `post_max_size = 16M`, fuseau `Europe/Brussels`, opcache avec `validate_timestamps = 1`).
- Utilisateur `app` d'UID/GID `1000` (`DEV_UID` / `DEV_GID`) : les fichiers créés depuis le conteneur appartiennent à l'utilisateur de l'hôte. Le dépôt n'accueille donc pas de fichiers `root`.
- Répertoire de travail `/var/www/html` (le dépôt est monté à cet endroit dans `php`, `worker` et `nginx`).
- Shell : `docker compose exec php bash` (ou `sh`) ; raccourcis de `docker/php/bash_aliases` (`pbc`, `dmm`, `dfl`, `test`, `phpstan`, `csfix`, `lint`…).

---

## 2. Démarrage et surcharge

```bash
docker compose up -d --build
docker compose exec php composer install          # premier démarrage d'un clone
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console doctrine:fixtures:load -n   # jeu de démo (facultatif)
```

Surcharge des variables Compose : copier le modèle, l'adapter, puis le passer à Compose.

```bash
cp .env.docker.dist .env.docker
docker compose --env-file .env.docker up -d
```

`.env.docker` est ignoré par git. Le modèle `.env.docker.dist` liste les variables et leurs valeurs par défaut :

| Variable | Défaut | Effet |
|---|---|---|
| `DEV_UID`, `DEV_GID` | `1000` | UID/GID de l'utilisateur `app` (build de `php` et `worker`) |
| `DEV_NGINX_PORT` | `8000` | Port hôte de `nginx` |
| `DEV_PMA_PORT` | `8080` | Port hôte de phpMyAdmin |
| `DEV_MAILPIT_PORT` | `8025` | Port hôte de Mailpit |
| `DEV_DB_PORT` | `3307` | Port hôte de MariaDB (3306 est réservé côté Windows) |
| `DEV_DB_NAME`, `DEV_DB_USER`, `DEV_DB_PASSWORD` | `app`, `app`, `app_dev_password` | Base et utilisateur applicatifs |
| `DEV_DB_ROOT_PASSWORD` | `root_dev_password` | Mot de passe root de MariaDB |

Le préfixe `DEV_` évite toute collision avec les variables Symfony. Le `.env` racine reste réservé à Symfony.

**Note** : le port MariaDB est publié sur toutes les interfaces de l'hôte (`"${DEV_DB_PORT}:3306"`, sans préfixe `127.0.0.1:`, qui posait problème sous Docker Desktop). À resserrer si nécessaire (point ouvert).

### Base de test `app_test`

Les tests (`bin/phpunit`) reconstruisent `app_test` à partir des migrations. L'utilisateur `app` doit donc avoir les droits sur `app_test*`. Le script `docker/mariadb/initdb/01-grant-test.sh` accorde ce droit :

```sql
GRANT ALL PRIVILEGES ON `app\_test%`.* TO 'app'@'%';
FLUSH PRIVILEGES;
```

Le script n'est exécuté **qu'à la première initialisation** du volume `database_data`. Sur un volume créé avant ce script, appliquer le GRANT à la main :

```bash
docker compose exec -T database sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD"' <<'SQL'
GRANT ALL PRIVILEGES ON `app\_test%`.* TO 'app'@'%';
FLUSH PRIVILEGES;
SQL
```

(Le nom de base `app` est celui de `DEV_DB_NAME` par défaut.)

Lancer les tests :

```bash
docker compose exec php php bin/phpunit
docker compose exec php php bin/phpunit tests/Unit
```

---

## 3. Commandes courantes

```bash
docker compose exec php php bin/console cache:clear
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console lint:container
docker compose exec php vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec php vendor/bin/php-cs-fixer fix --dry-run --diff
docker compose logs -f nginx php
docker compose down            # arrête et supprime les conteneurs (volumes conservés)
```

---

## 4. Worker et Mailpit

Les emails (`SendEmailMessage`) sont routés vers le transport `async` (`doctrine://default`, table `messenger_messages`). Ils ne partent donc pas pendant la requête HTTP : le service `worker` les consomme et les remet au SMTP `mailer:1025`. Mailpit les affiche ensuite dans son interface.

- **Démarrage** : `docker compose up -d` démarre `worker` avec la stack. Il tourne en `messenger:consume async --time-limit=3600 --memory-limit=128M -vv` et redémarre seul (`restart: unless-stopped`) à l'expiration de la limite de temps.
- **Après une modification du code ou d'un gabarit d'email** : le worker charge le code au démarrage, donc le redémarrer :

  ```bash
  docker compose restart worker
  ```

- **Vérifier la remise** : après un paiement, l'email apparaît sur http://localhost:8025. Les logs du worker se lisent avec `docker compose logs -f worker`.
- **Sans worker** : les emails restent dans `messenger_messages` (rien n'est perdu, rien n'est envoyé).
- **Échecs** : après trois tentatives (`retry_strategy.max_retries: 3`), un message passe dans le transport `failed` (`doctrine://default?queue_name=failed`).

  ```bash
  docker compose exec php php bin/console messenger:failed:show
  docker compose exec php php bin/console messenger:failed:show <id>
  docker compose exec php php bin/console messenger:failed:retry <id>
  ```

Les tables de Messenger sont créées par les migrations (`MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0`), pas par le transport.

---

## 5. Dépannage

**Erreur 502 de nginx après recréation du conteneur `php`.** nginx résout `php:9000` au démarrage et garde l'ancienne adresse IP. Redémarrer nginx :

```bash
docker compose restart nginx
```

**Échec de `bin/phpunit` (`Unknown database`, `doctrine:database:drop` en échec).** Foundry supprime et recrée `app_test` au démarrage des tests : deux exécutions simultanées se gênent. Ne jamais lancer deux `bin/phpunit` en même temps (y compris depuis un autre terminal ou un agent). En cas de doute :

```bash
docker compose restart php
docker compose exec php php bin/phpunit
```

**Création de `app_test` refusée.** Droits manquants sur un volume ancien : appliquer le GRANT de la section « Base de test `app_test` » (§2).

---

## 6. Variables utiles

Dans le `.env` racine (versionné, valeurs de dev) ou via l'environnement réel :

| Variable | Valeur de dev | Rôle |
|---|---|---|
| `DATABASE_URL` | `mysql://app:app_dev_password@database:3306/app?serverVersion=11.4.0-MariaDB&charset=utf8mb4` | Connexion Doctrine depuis les conteneurs |
| `MESSENGER_TRANSPORT_DSN` | `doctrine://default?auto_setup=0` | Transport `async` (file des emails) |
| `MAILER_DSN` | `smtp://mailer:1025` | SMTP de Mailpit |
| `MAILER_SENDER` | `"Instruments de musique <boutique@example.test>"` | Expéditeur des emails de la boutique |
| `DEFAULT_URI` | `http://localhost:8000` | Base des URL absolues générées hors requête (liens des emails, commandes) |
| `APP_ALLOW_FAKE_PAYMENT` | `0` | Autorise la passerelle de paiement factice en `prod` lorsque vaut `1`. Sans effet en dev et en test. En prod, sans `1`, le paiement factice répond 503 : à laisser à `0` en production réelle. |

---

## 7. Captures d'écran (Playwright)

Outil de dev pour le contrôle visuel du site (les agents lisent ensuite les PNG). Service `captures`, sous le profil `outils` : il ne démarre pas avec `docker compose up -d`. Aucun Node.js dans le dépôt : image officielle `mcr.microsoft.com/playwright/python:v1.58.0-noble` (Chromium inclus), à laquelle `docker/captures/Dockerfile` ajoute le paquet Python `playwright==1.58.0` (l'image officielle ne l'embarque pas) ; rien n'est installé à l'exécution. Le conteneur tourne avec l'uid de l'hôte (`DEV_UID`), les fichiers produits sont donc supprimables normalement.

```bash
docker compose --profile outils build captures          # première fois (ou après changement de version)
docker compose --profile outils run --rm captures python /scripts/captures.py [options]
```

| Option | Défaut | Rôle |
|---|---|---|
| `--pages` | toutes | noms séparés par des virgules ou chemins arbitraires (`/familles/cordes`) |
| `--largeurs` | `390,768,1280` | largeurs de viewport (capture pleine page) |
| `--themes` | `light,dark,auto-light,auto-dark` | `light` / `dark` = cookie `theme` ; `auto-*` = sans cookie, `prefers-color-scheme` émulé |
| `--sortie` | `/captures` (= `var/captures/`) | dossier de sortie |
| `--barre-debug` | non | garde la barre de débogage Symfony (masquée par défaut) |

Pages : `accueil`, `famille`, `instrument`, `catalogue`, `produit`, `panier-vide`, `panier-plein`, `connexion`, `inscription`, `erreur-404`, `erreur-403`, `erreur-500`, puis, connecté avec le compte de démo `client@example.test` : `compte`, `commandes`, `commande-detail`, `adresses`, `adresse-nouvelle`, `compte-supprimer`, `commande-adresses`, `commande-recap`. Les URL de famille, instrument et produit sont découvertes depuis l'accueil et le catalogue. Compte et URL de base surchargeables : `CAPTURES_EMAIL`, `CAPTURES_PASSWORD`, `CAPTURES_BASE_URL` (défaut `http://nginx`).

Sortie : `var/captures/<page>__<largeur>__<theme>.png` (dossier ignoré par Git ; les `.png` sont supprimés au début de chaque exécution) et `rapport.md` / `rapport.json` : code HTTP, débordement horizontal (`scrollWidth`), erreurs console, requêtes en échec, requêtes vers un autre hôte, nombre de `h1`, `data-theme`. Le code de sortie n'est non nul qu'en cas d'erreur de l'outil. Exécution complète par défaut : 240 captures, environ 4 minutes, 19 Mo.

Lecture seule : seuls la connexion et le clic réel sur « Ajouter au panier » sont soumis ; le récapitulatif de commande est un GET d'aperçu, aucune commande n'est créée.

Limites : base de **dev** (pas `app_test`) avec données de démo (`doctrine:fixtures:load -n` si elle est vide) et migrations à jour ; peut tourner pendant un PHPUnit ; pages dépendant des données (`commande-detail`) sautées avec mention dans le rapport si elles manquent ; le site étant en `APP_ENV=dev`, une page en erreur affiche la page d'exception Symfony.

---

## 8. Points ouverts

- Image `axllent/mailpit:latest` : à épingler sur une version précise avant la CI.
- MariaDB publiée sur toutes les interfaces de l'hôte : à resserrer si nécessaire (§2).
- Préproduction (Compose ou autre) : voir `docs/devops/vps-preprod.md` (à créer).
