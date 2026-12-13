# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

# E-Commerce Sandbox (Symfony 7.4 LTS)

## 1. Contexte et Objectif du Projet

Ce dépôt contient une présentation d'une liste de tous les instruments de musiques par familles et par nom ainsi qu'une plateforme e-commerce (sandbox / démonstrateur technique) construite avec **Symfony 7.4 LTS**.
L'objectif est de produire un code de qualité production (architecture propre, typage strict, transactions ACID) tout en simulant les processus externes lourds (paiement, expédition, emails). Elles se feront dans un deuxième temps.

**Langue** : tout en français — commentaires, messages de validation, commits, documentation, échanges. Des langues étrangères pourront être ajoutées dans un second temps au projet.

**État actuel du dépôt :** voir « Point de reprise » et « À faire » dans `.claude/MEMORY.md`, et la feuille de route par étapes dans `PLAN.md`. Le front public, le panier, la commande, le paiement factice et le back-office EasyAdmin (`/admin`) existent ; une partie de §4 décrit encore l'architecture **cible** : vérifier l'existence d'un fichier avant de s'y fier et créer les éléments manquants conformément à ce document.

---

## 2. Stack Technique & Environnement Docker (Mode Dev)
En mode développement, **toutes les briques importantes tournent dans des conteneurs Docker isolés** orchestrés via `compose.yaml` (`docker compose`), avec une séparation stricte entre le serveur HTTP et le runtime PHP :

### 2.1 Services Docker (`compose.yaml`)
Six services : `nginx`, `php` (8.5-fpm), `worker` (même image que `php`, `messenger:consume async` : remet les emails à Mailpit ; `docker compose restart worker` après une modification du code ou des gabarits d'email), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit). Détail : `compose.yaml` et `docs/devops/docker-setup.md`.

### 2.2 Stack Applicative
- **Langage :** PHP 8.5+ (`declare(strict_types=1);` obligatoire en haut de chaque fichier PHP).
- **ORM :** Doctrine ORM 3.x (Migrations obligatoires, aucun `doctrine:schema:update --force`).
- **Front-end :** Twig + **AssetMapper** (zéro Node.js / Webpack) + **Symfony UX** (`ux-twig-component`, `ux-live-component`, `ux-turbo`).
- **Gestion des Images :** `VichUploaderBundle` + `LiipImagineBundle` pour la génération de miniatures, stockées dans `public/uploads/products/`.
- **Back-office :** `EasyAdminBundle` 5.
- **Données de démo :** `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (factories), en dépendances `--dev`.

---

## 3. Commandes Utiles (Référence Agent — Exécution via le conteneur `php`)
Toutes les commandes CLI (Composer, Symfony Console, PHPUnit) doivent être exécutées **à l'intérieur du conteneur `php`** (`docker compose exec php ...`) :

- **Démarrer la stack Docker :** `docker compose up -d --build`
- **Accès aux interfaces de dev :**
  - Site Symfony (via Nginx) : `http://localhost:8000`
  - phpMyAdmin : `http://localhost:8080`
  - Mailpit (Emails) : `http://localhost:8025`
  - MariaDB depuis l'hôte : `127.0.0.1:3307` (3306 est réservé côté Windows) ; entre conteneurs : `database:3306`
- **Surcharger les variables Docker :** copier `.env.docker.dist` en `.env.docker` (non versionné) puis `docker compose --env-file .env.docker up -d`. Le `.env` racine est réservé à Symfony.
- **Installer une dépendance Composer :** `docker compose exec php composer require <package>`
- **Linter le conteneur, Twig et YAML :** `docker compose exec php php bin/console lint:container && docker compose exec php php bin/console lint:twig templates/ && docker compose exec php php bin/console lint:yaml config/`
- **Analyse statique (PHPStan niveau 8, sans baseline) :** `docker compose exec php vendor/bin/phpstan analyse --memory-limit=1G` (alias `phpstan` dans le conteneur ; vérifié en CI)
- **Style de code (php-cs-fixer, règles `@Symfony`) :** vérifier avec `docker compose exec php vendor/bin/php-cs-fixer fix --dry-run --diff`, corriger avec `docker compose exec php vendor/bin/php-cs-fixer fix` (alias `csfix` ; vérifié en CI)
- **Migrations :** `docker compose exec php php bin/console make:migration` puis `docker compose exec php php bin/console doctrine:migrations:migrate -n`
- **Recharger la base de démo (Fixtures Foundry) :** `docker compose exec php php bin/console doctrine:fixtures:load -n`
- **Vérifier le Workflow de commande** (une fois configuré) : `docker compose exec php php bin/console workflow:dump order_process` (graphe au format DOT ; `debug:config framework workflows` pour la configuration)
- **Lancer les tests :** `docker compose exec php php bin/phpunit` (une suite : `bin/phpunit tests/Unit`)
- **Lancer un seul test :** `docker compose exec php php bin/phpunit tests/Chemin/VersTest.php` ou `docker compose exec php php bin/phpunit --filter nomDeLaMethode`

**Organisation des tests** (`phpunit.dist.xml` échoue sur toute dépréciation, notice ou warning) :
- `tests/Unit` (sans base), `tests/Validation` (contraintes du validateur), `tests/Integration` (étendent `tests/Support/IntegrationTestCase`), `tests/Functional` (`WebTestCase`).
- La base `app_test` est reconstruite par les **migrations** (Foundry `ResetDatabase`, `reset.mode: migrate`), et non à partir du mapping : les `CHECK` SQL écrits à la main dans les migrations sont donc testés. Une nouvelle contrainte SQL doit figurer dans une migration pour exister en test.
- Données : factories dans `src/Factory`, jeu de démo dans `src/Story/DemoStory.php` (chargé par `AppFixtures`) ; images sources dans `fixtures/images/`, copiées dans `public/uploads/` au chargement.

---

## 4. Architecture & Règles Métier Strictes

### 4.1 Pages éditoriales : familles, instruments et menus
- **Entités :** `InstrumentFamily` (famille : cordes, vents, percussions…) et `Instrument` (relation `ManyToOne` vers sa famille). Chacune porte au minimum : nom, slug, texte de présentation (l'histoire pour un instrument), image, `position` (ordre d'affichage) et `isPublished`.
- **Une page par famille** : présentation de la famille et liste de ses instruments publiés.
- **Une page par instrument** : présentation et histoire de l'instrument, lien vers sa famille, et les produits en vente liés s'il y en a (`Product` → `Instrument`, relation optionnelle).
- **URLs :** construites sur les slugs (ex. : `/familles/{slug}`, `/instruments/{slug}`) ; un contenu non publié renvoie une 404.
- **Menus (entités à part) :** `Menu` (nom, slug, `position`, `isPublished`, famille rattachée optionnelle en `ManyToOne`) et `MenuItem` (libellé, cible = une `InstrumentFamily`, un `Instrument` ou une URL libre, `position`, `isPublished`, `ManyToOne` vers son `Menu`). Plusieurs menus, dont un menu principal et **au moins un menu par famille**. Affichage via un composant Twig (`#[AsTwigComponent]`) appelé avec le slug du menu ; les entrées pointant vers un contenu non publié sont masquées. Jamais de menu codé en dur dans les templates.
- **Administration :** familles, instruments, menus et leurs entrées, textes, images, ordre et publication sont entièrement modifiables dans EasyAdmin (CRUD `InstrumentFamily`, `Instrument`, `Menu` / `MenuItem`). Les textes riches saisis dans l'admin sont nettoyés à l'affichage (`symfony/html-sanitizer`, filtre Twig `sanitize_html`) ; jamais de `|raw` sur du contenu non nettoyé.
- **Images :** même règle que les produits (nom de fichier en base, Vich + Liip), dans `public/uploads/families/` et `public/uploads/instruments/`.

### 4.2 Modélisation des Données (Doctrine ORM) & Médias
- **Identifiants :**
  - **Slugs** (`VARCHAR`, uniques, non modifiables une fois créés) comme clés primaires pour `InstrumentFamily`, `Instrument`, `Menu` et `Product` : URLs lisibles.
  - **UUIDv7** (type Doctrine `uuid`) comme clés primaires pour `Order` et `User` : pas de nom naturel, et aucun identifiant devinable exposé. Un UUID n'est pas une autorisation : l'accès à une commande passe par un voter.
- **Montants financiers :** **INTERDICTION ABSOLUE d'utiliser le type `float`** pour les prix, taxes ou totaux. Stocker tous les montants en **centimes sous forme d'entiers (`int`)** (ex. : `1999` pour 19,99 €).
- **Images Produits :** Stocker uniquement le **nom du fichier ou le chemin relatif** en base de données (`imageFilename` en `VARCHAR(255)`), jamais de `BLOB` binaire dans MariaDB. Les fichiers physiques résident dans `public/uploads/products/` et sont servis directement par le conteneur `nginx`.
- **Isolation Historique (Snapshot) :** L'entité `OrderItem` (ligne de commande) doit figurer comme une archive immuable. Elle doit copier le nom du produit (`productName`), son image (`productImage`) et son prix unitaire HT (`unitPriceExclVatInCents`), son taux de TVA et les montants HT / TVA / TTC de la ligne au moment précis de l'achat ; `Order` fige de même ses adresses (snapshot) et ses totaux (ADR 0002).

### 4.2 bis Où se trouve la logique métier déjà écrite
- **TVA :** `App\Pricing\Vat` (arrondi par ligne au demi supérieur, taux en points de base). Ne jamais recalculer la TVA ailleurs.
- **Frais de port :** `App\Shipping\ShippingCostCalculator` (zones, tranches de tarif, ventilation de la TVA du port par taux).
- **Numéro de commande :** `App\Order\OrderReferenceGenerator` (table `order_sequence` lue en `SELECT … FOR UPDATE`, à appeler dans la transaction de la transition).
- **Affichage :** filtre Twig `money` (`App\Twig\MoneyExtension`, centimes → €) ; composant `Menu` (`App\Twig\Components\Menu`).
- **Comptes :** `App\Service\UserRegistrar` (inscription), `App\Security\UserChecker` (comptes anonymisés refusés).
- **Commande (workflow) :** `App\Order\OrderWorkflow` — seul point d'entrée des transitions (`apply()` dans une transaction en cours, `transition()` l'ouvre) ; `App\Order\OrderTransition` (enum) ; gardes dans `App\EventSubscriber\OrderWorkflowGuardSubscriber` ; numéro attribué par `OrderReferenceSubscriber` (`enter.pending_payment`).
- **Passage de commande :** `App\Order\OrderBuilder` (commande construite en mémoire depuis le panier), `App\Order\CheckoutHandler` (erreurs métier levées **avant** la transaction : Doctrine ORM 3 ferme l'EntityManager sur exception), `App\Order\CustomerOrderCanceller` (annulation par le client).
- **Paiement :** `App\Payment\PaymentResultHandler::handle()` — seul point d'entrée d'un résultat de paiement (issue `PaymentOutcome`, sans exception ; verrou de la commande, pré-contrôle du stock `FOR UPDATE`, **annulation d'office sur rupture**) ; `pay` exige un `PaymentResult` réussi (montant TTC + `EUR`) vérifié par `OrderPaymentRecorder` ; stock décrémenté par `App\Inventory\StockKeeper` et email par `App\Mailer\OrderConfirmationMailer` dans `OrderPaidSubscriber` (`completed.pay`, email via Messenger `async`) ; passerelle factice refusée en `prod` sauf `APP_ALLOW_FAKE_PAYMENT=1` ; limiteurs `commande` / `paiement_factice`.
- **Back-office (`/admin`, EasyAdmin) :** tableau de bord `App\Controller\Admin\DashboardController` et CRUD dans `src/Controller/Admin/` (chacun en `#[IsGranted('ROLE_ADMIN')]`) ; transitions `ship` / `cancel` par `App\Admin\AdminOrderTransitioner` (jamais `pay` ni `refund`) ; stock modifié seulement par `App\Inventory\StockAdjuster` (stock attendu + nouveau, sous verrou) ; rôle admin par `App\Security\AdminRoleManager` (commande `app:utilisateur:role-admin`) ; suppression refusée si l'élément est référencé (`App\Admin\DeletionGuard` + `DeletionGuardSubscriber`) ; prix saisis en euros par `App\Form\Type\EuroCentsType` (jamais `MoneyField`) ; expédition enregistrée par `App\EventSubscriber\OrderShipmentRecorder` et email `App\Mailer\OrderShippedMailer` (`completed.ship`) ; actions admin journalisées sur le canal Monolog `admin` (sans email) ; messages flash échappés (`templates/bundles/EasyAdminBundle/flash_messages.html.twig`). Guide : `docs/admin/back-office.md`.
- **Accès :** voters `OrderVoter` / `AddressVoter`, refus en **404** (jamais 403) pour la ressource d'un autre ; CSRF des POST via `App\Controller\CsrfProtectedTrait::denyUnlessCsrfValid()` (vraie 403) — pas `#[IsCsrfTokenValid]`, qui redirige vers la connexion.
- **RGPD :** `App\Gdpr\AccountAnonymizer` (compte anonymisé, jamais supprimé), `App\Gdpr\RetentionPolicy` (dates limites), `App\Gdpr\OrderAddressPurger` + commande `app:rgpd:anonymiser-adresses-commandes` (délais `app.gdpr.order_retention_years` et `app.gdpr.unpaid_order_retention_months`).
- Le détail des règles (TVA, port, adresses snapshot, RGPD) se trouve dans les ADR `docs/architecture/decisions/0001-*`, `0002-*` et `0003-*` (workflow, checkout, RGPD) ; le schéma dans `docs/architecture/database-schema.md`.

### 4.3 Panier & Réactivité UI (Symfony UX)
- **Stockage :** Le panier actif est géré par un service dédié `App\Service\CartService` qui manipule la session via `RequestStack::getSession()`. Il ne stocke que les paires `[productSlug => quantity]` pour rester léger.
- **Composants Live :** L'affichage et la modification du panier (incrémentation, suppression, calcul du sous-total) passent exclusivement par un `#[AsLiveComponent]` (`CartLiveComponent` et `AddToCartButtonComponent`). Ne pas écrire de requêtes `fetch()` / AJAX manuelles en JavaScript.

### 4.4 Cycle de Vie de la Commande (`symfony/workflow`)
- **Interdiction des conditions d'état manuelles :** Ne jamais modifier le statut d'une commande via un simple `$order->setStatus('paid')`.
- **Machine à états :** Utiliser le composant Workflow configuré en `state_machine` (nommé `order_process`) avec une `BackedEnum` PHP (`App\Enum\OrderStatus`).
- **États autorisés :** `cart` -> `pending_payment` -> `paid` -> `shipped` (ainsi que `cancelled` et `refunded`).
- **Événements :** La décrémentation des stocks et l'envoi de l'email de confirmation (capturé par le conteneur Mailpit) doivent être déclenchés via un `EventSubscriber` écoutant l'événement `workflow.order_process.completed.pay`.

### 4.5 Paiement Factice (Sandbox Payment)
- **Mode Simulation Interne :** Par défaut, un contrôleur `FakePaymentController` affiche une interface imitant une passerelle bancaire avec 3 boutons d'action :
  1. *Simuler Succès* (déclenche la transition `pay` du workflow).
  2. *Simuler Échec / Fonds insuffisants* (retour au checkout avec message Flash).
  3. *Simuler Abandon* (transition vers `cancelled`).
- **Architecture Extensible :** Isoler la logique derrière une interface `PaymentGatewayInterface` pour permettre de basculer facilement vers Stripe Test Mode (via le composant `Webhook` de Symfony) sans toucher aux contrôleurs.

---

## 5. Conventions de Code & Bonnes Pratiques Symfony 7.4 / PHP 8.5+
1. **Contrôleurs maigres (Thin Controllers) :** Un contrôleur ne contient aucune logique métier ni requête Doctrine complexe. Il délègue aux Services ou Handlers.
2. **Validation automatique des entrées :** Utiliser les attributs Symfony 7 (`#[MapRequestPayload]`, `#[MapQueryString]`, `#[MapEntity]`) associés à des DTOs en `readonly class` validés par `Symfony\Component\Validator\Constraints`.
3. **Injection de dépendances :** Utiliser exclusivement la promotion de propriétés dans le constructeur (`private readonly ...`). Utiliser `#[Autowire]` ou `#[AutowireIterator]` si nécessaire.

---

## 6. Agents spécialisés

Déléguer aux sous-agents de `.claude/agents/` (modèle de chacun dans son en-tête ; règles de choix, enchaînements types et règles transverses : `.claude/models.md` ; en cas de doute entre deux niveaux, prendre le plus élevé).

Toute modification de code se termine par un passage de `verificateur`.

---

## 7. Commits et documentation

Claude ne peut pas faire de commits lui-même, ni créer de branche, ni pousser. À chaque action, **la session principale** (jamais un sous-agent) rédige une fiche dans `documentation-dev/` :
- **Une fiche par action ou par enchaînement d'agents**, écrite à la fin, à partir des comptes rendus « Fin de mission » des agents.
- **Nom du fichier :** `YYYY-MM-DD_HH-MM_Description-courte.md`.
- **Date et branche obtenues par commande au moment d'écrire** : `date +%Y-%m-%d_%H-%M` et `git branch --show-current` (jamais déduites ni reprises d'une fiche précédente).
- **Avant de créer le fichier :** lister `documentation-dev/`. L'horodatage sert d'ordre chronologique (aucune numérotation) ; si une fiche porte déjà le même horodatage, y regrouper les actions plutôt que d'en créer une seconde.
- **Contenu :** suivre le modèle `documentation-dev/_modele.md` — date, branche, agents intervenus dans l'ordre (dont la session principale, avec le modèle réellement utilisé) avec niveau et résultat, échecs et reprises, fichier(s) avec statut, résumé, raison, vérification (verdict de `verificateur` ou « sans objet »), message de commit proposé.


---

## 8. Mémoire du projet

Mémoire partagée et versionnée (décisions, préférences, points ouverts) — à consulter et à tenir à jour. **La session principale** met à jour le « Point de reprise » (date et branche obtenues par commande) à la fin de chaque tâche significative ; `architecte` ajoute ses décisions dans `.claude/memoire/decisions.md` (journal lu à la demande, hors contexte permanent).

@.claude/MEMORY.md

---

## 9. Documentation de référence

À lire seulement quand la tâche le demande. Les fichiers marqués « à créer » ne sont pas encore rédigés : les créer (agent `redacteur-docs` ; ADR de `decisions/` : agent `architecte`) au fur et à mesure que les éléments correspondants existent.
- Schéma BDD : `docs/architecture/database-schema.md`
- Décisions : `docs/architecture/decisions/` (ADR 0001 modèle de données, ADR 0002 adresses / TVA / port / numérotation / RGPD, ADR 0003 workflow / checkout / annulation / RGPD, ADR 0004 paiement factice / stock / email, ADR 0005 back-office)
- Plans d'implémentation : `docs/architecture/plans/` (étape 9 : `etape-09-commande.md` ; étape 10 : `etape-10-paiement.md` ; étape 11 : `etape-11-back-office.md`)
- Back-office : `docs/admin/back-office.md`
- Charte graphique : `docs/design/charte.md` (à créer, étape 12) ; source : projet Google Stitch « instruments-de-musique.net » (id `17688454438812429589`, serveur MCP `stitch`), copie versionnée prévue dans `docs/design/stitch-resonance.md` (à créer). Stitch sert de référence visuelle : son HTML (Tailwind, polices et icônes par CDN) n'est jamais copié tel quel. Le site public aura deux thèmes : clair et sombre (palettes `light` / `dark` de la charte).
- Architecture : `docs/architecture/overview.md` (à créer)
- Docker : `docs/devops/docker-setup.md`
- GitHub Actions : `docs/devops/github-actions.md` (workflow « Qualité » : PHPStan + php-cs-fixer)
- Déploiement VPS : `docs/devops/vps-preprod.md` (à créer)