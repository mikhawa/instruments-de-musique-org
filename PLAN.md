# Plan pour bien débuter

[Retour à l'accueil](README.md)

Feuille de route conseillée par Claude pour faire avancer le projet, de la stack Docker jusqu'à la préproduction.
Chaque étape indique l'agent à utiliser (voir `.claude/models.md`) et se termine par un passage de `verificateur`.

> **Méthode conseillée pour chaque étape**
> 1. Créer une branche dédiée (ex. : `feature/03-docker`) — Claude ne crée ni branche ni commit.
> 2. `/clear` avant de commencer : une étape = une conversation propre.
> 3. Pour une étape structurante, passer en mode plan (`Shift+Tab`) ou demander l'agent `architecte` avant de coder.
> 4. Terminer par `verificateur`, relire le `git diff`, puis committer soi-même.
> 5. Vérifier qu'une note a bien été ajoutée dans `documentation-dev/` et que `.claude/MEMORY.md` est à jour.

---

## Étape 0 — Décisions et préalables

Ces choix bloquent la suite du projet (modèle de données, fixtures, textes) : **à trancher avant l'étape 4**.

- [x] Choisir le **périmètre** : **tous les instruments de musique**, classés par familles (décidé le 2026-12-03).
- [x] Définir le **public cible** : passionnés de musique et personnes à la recherche d'informations sur des instruments ; vente d'instruments rares.
- [x] Lister les **langues étrangères** de la future traduction : anglais, espagnol, portugais.
- [x] Reporter ces décisions dans `.claude/MEMORY.md` (section « Décisions »).
- [x] Ajouter un `.gitattributes` (fins de ligne LF).
- [x] Mettre à jour le « Point de reprise » de `.claude/MEMORY.md` (fait le 2026-11-27, branche `feature/03-install-prerequis`).

## Étape 1 — Stack Docker de dev

**Agent :** `devops` (Sonnet)

- [x] `compose.yaml` avec les 5 services : `nginx`, `php` (8.5-fpm), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit).
- [x] Dossier `docker/` : `Dockerfile` PHP (extensions `intl`, `pdo_mysql`, `zip`, `gd` pour Liip, `opcache` intégré à PHP 8.5, Composer ; utilisateur `app` en UID/GID 1000), configuration Nginx.
- [x] Volumes persistants pour la base, healthcheck MariaDB.
- [x] Ports : site `8000`, phpMyAdmin `8080`, Mailpit `8025`, MariaDB `3307` côté hôte (3306 réservé par Windows).
- [x] Attention WSL : travailler dans le système de fichiers Linux (`/home/...`), pas dans `/mnt/c/...` (performances et droits).
- [x] Vérification : `docker compose up -d --build` puis `docker compose ps` (tous les services `healthy` / `running`).

## Étape 2 — Squelette Symfony 7.4 LTS

**Agent :** `dev-symfony` (Sonnet)

- [x] Générer le squelette `--webapp` **dans le conteneur `php`** : le dépôt n'est pas vide, donc `composer create-project symfony/skeleton:"7.4.*" /tmp/skel` puis `composer require webapp`, et copie dans `/var/www/html` sans écraser `.git` ni `.gitignore` (à fusionner).
- [x] Configurer `.env` / `.env.local` : `DATABASE_URL=mysql://app:app_dev_password@database:3306/app?serverVersion=11.4.0-MariaDB&charset=utf8mb4`, `MAILER_DSN=smtp://mailer:1025`.
- [x] Vérifier que `http://localhost:8000` affiche la page d'accueil Symfony.
- [x] Ne jamais committer `.env.local` ni de secrets.

## Étape 3 — Installation des bundles

**Agent :** `dev-symfony` (Sonnet)

- [x] `vich/uploader-bundle`, `liip/imagine-bundle`
- [x] `easycorp/easyadmin-bundle` (v5)
- [x] `symfony/ux-twig-component`, `symfony/ux-live-component`, `symfony/ux-turbo`
- [x] `symfony/workflow`
- [x] `symfony/html-sanitizer` (textes riches des pages familles / instruments)
- [x] En `--dev` : `doctrine/doctrine-fixtures-bundle`, `zenstruck/foundry`
- [x] Lints : `lint:container`, `lint:twig`, `lint:yaml` (via `verificateur`).

## Étape 4 — Modèle de données

**Agents :** `architecte` (Opus) → `dev-symfony` → `migrations` → `verificateur`

- [x] Faire concevoir le schéma par `architecte` (et le documenter dans `docs/architecture/database-schema.md`).
- [x] Entités prévues : `InstrumentFamily`, `Instrument`, `Menu`, `MenuItem`, `User`, `Product` (lié optionnellement à un `Instrument`), `Order`, `OrderItem`.
- [x] `InstrumentFamily` et `Instrument` (CLAUDE.md §4.1) : nom, slug, texte de présentation / histoire, image, `position`, `isPublished` ; `Instrument` → `InstrumentFamily` en `ManyToOne`.
- [x] `Menu` (nom, slug, `position`, `isPublished`, famille optionnelle) et `MenuItem` (libellé, cible famille / instrument / URL libre, `position`, `isPublished`) — CLAUDE.md §4.1.
- [x] Règles à respecter (CLAUDE.md §4.2) :
  - slugs comme clés primaires pour `InstrumentFamily`, `Instrument`, `Menu`, `Product` ;
  - UUIDv7 pour `Order` et `User` ;
  - montants en **centimes (`int`)**, jamais de `float` ;
  - `imageFilename` en `VARCHAR(255)`, jamais de BLOB ;
  - `OrderItem` = snapshot immuable (`productName`, `productImage`, `unitPriceInCents`).
- [x] Enum `App\Enum\OrderStatus` (BackedEnum).
- [x] Migrations uniquement (`make:migration` + `doctrine:migrations:migrate`), jamais de `schema:update --force`.

## Étape 5 — Données de démo

**Agent :** `testeur` (Sonnet) — propriétaire des factories / stories Foundry

- [x] Factories Foundry pour chaque entité, avec des données réalistes.
- [x] Familles et instruments de démo : plusieurs familles (cordes, vents, percussions, claviers…) avec leurs instruments, textes d'histoire et quelques contenus non publiés pour tester les 404 et les menus.
- [x] Menus de démo : un menu principal (familles) et un menu par famille (ses instruments).
- [x] Story de démo + `doctrine:fixtures:load -n`.
- [x] Quelques images de démo dans `public/uploads/products/`, `public/uploads/families/` et `public/uploads/instruments/`.

## Étape 6 — Front public : familles, instruments, menus et catalogue

**Agents :** `dev-symfony` (Sonnet) → `testeur`

- [x] Layout Twig de base (AssetMapper, zéro Node.js).
- [x] Page d'une famille (`/familles/{slug}`) : présentation et liste de ses instruments publiés.
- [x] Page d'un instrument (`/instruments/{slug}`) : présentation, histoire, lien vers la famille, produits en vente liés.
- [x] Composant Twig d'affichage d'un `Menu` (par son slug) : entrées triées par `position`, entrées vers un contenu non publié masquées. Menu principal dans le layout, menu de la famille sur les pages famille / instrument.
- [x] Textes riches affichés via `sanitize_html` (`symfony/html-sanitizer`), jamais `|raw` seul.
- [x] Contenu non publié ou slug inconnu → 404.
- [x] Liste des produits, page détail (URL avec slug), miniatures LiipImagine.
- [x] Tests fonctionnels : pages familles / instruments, 404, contenu des menus, chaque famille publiée a au moins un menu.
- [x] Contrôleurs maigres : la logique va dans des services / repositories.

## Étape 7 — Authentification

**Agents :** `dev-symfony` → `auditeur-securite` (Opus)

- [x] Inscription, connexion, déconnexion, rôles `ROLE_USER` / `ROLE_ADMIN`.
- [x] Protection CSRF, hachage des mots de passe, contrôle d'accès.

## Étape 8 — Panier (Symfony UX Live)

**Agents :** `architecte` (si besoin) → `dev-symfony` → `testeur`

- [x] `App\Service\CartService` (session, paires `[productSlug => quantity]`).
- [x] `AddToCartButtonComponent` et `CartLiveComponent` (`#[AsLiveComponent]`), **aucun `fetch()` manuel**.
- [x] Tests unitaires du `CartService`.

## Étape 9 — Commande et workflow `order_process`

**Agents :** `architecte` (Opus) → `dev-symfony` → `testeur`

- [x] `state_machine` `order_process` : `cart` → `pending_payment` → `paid` → `shipped` (+ `cancelled`, `refunded`).
- [x] Création de la commande depuis le panier, avec snapshot des `OrderItem`, dans une transaction.
- [x] Interdiction de `$order->setStatus(...)` direct : uniquement des transitions (test d'architecture `PasDeSetStatusTest`).
- [x] Vérifier avec `workflow:dump order_process`.
- [x] Carnet d'adresses, « Mes commandes », annulation par le client, RGPD (anonymisation, purge), commandes de démo, tests (plan `docs/architecture/plans/etape-09-commande.md`, ADR 0003).

## Étape 10 — Paiement factice

**Agents :** `architecte` → `dev-symfony` → `migrations` → `devops` → `testeur` → `auditeur-securite` → `verificateur` → `redacteur-docs` (plan `docs/architecture/plans/etape-10-paiement.md`, ADR 0004)

- [x] `PaymentGatewayInterface` + implémentation factice (`FakePaymentGateway`, refusée en `prod` sauf `APP_ALLOW_FAKE_PAYMENT=1`).
- [x] `FakePaymentController` avec 3 boutons : Succès (`pay`), Échec (flash + retour à la page de paiement), Abandon (`cancelled`).
- [x] `EventSubscriber` sur `workflow.order_process.completed.pay` : décrémentation du stock + email de confirmation (Messenger `async`, worker Docker, visible dans Mailpit). Rupture au paiement : commande annulée d'office.
- [x] Tests fonctionnels des 3 scénarios (et unitaires, intégration, concurrence ; 539 tests au total).
- [x] Audit de sécurité et correctifs retenus (garde-fou prod, montant / devise vérifiés, URL d'email depuis `DEFAULT_URI`, limiteurs de débit).

## Étape 11 — Back-office EasyAdmin

**Agents :** `dev-symfony`, `migrations`, `admin-crud`, `testeur`, `auditeur-securite`, `verificateur`, `redacteur-docs` — plan en 14 lots : `docs/architecture/plans/etape-11-back-office.md`, ADR 0005.

- [x] Dashboard + CRUD `InstrumentFamily` et `Instrument` (textes riches, image via Vich, `position`, publication) et `Menu` / `MenuItem` (entrées, cibles, ordre) : tout le contenu des pages et des menus doit être modifiable ici.
- [x] CRUD `Product` (upload d'image via Vich, instrument lié ; stock ajusté sous verrou ; suppression refusée si déjà commandé), `User` (lecture seule, rôle admin avec garde-fous, anonymisation RGPD), `Order` (lecture seule + transitions `ship` / `cancel`).
- [x] CRUD livraison : zones avec tarifs, pays livrés.
- [x] Expédition suivie : transporteur, numéro de suivi, `shipped_at` (migration), email au client sur `completed.ship`, suivi affiché dans « mes commandes ».
- [x] Accès réservé à `ROLE_ADMIN`.
- [x] Tests d'architecture, audit de sécurité et correctifs retenus (flashes échappés, canal de journal `admin`, limites d'image, URL de menu), vérification (836 tests) et documentation (`docs/admin/back-office.md`).

## Étape 12 — Design du site public

**Étape importante** : le front actuel est fonctionnel mais minimal (`assets/styles/app.css`, une soixantaine de lignes, police système). Il s'agit de lui donner une vraie identité visuelle, cohérente sur toutes les pages, sans toucher à la logique métier.

**Source du design : Google Stitch.** Les maquettes et la charte se dessinent sur https://stitch.withgoogle.com, dans le projet privé « instruments-de-musique.net » (id `17688454438812429589`), lisible par Claude Code via le serveur MCP `stitch` (`/mcp` pour vérifier la connexion). Il contient deux chartes (« Résonance — Design System » claire et sombre) et 28 écrans (relevé du 2026-12-13, inventaire dans `docs/design/stitch-resonance.md`) : accueil, atlas / encyclopédie, fiche instrument, catalogue, fiche produit, panier et tunnel d'achat, compte client, connexion / inscription, pages d'erreur, chacun en version bureau, mobile et bureau sombre. Stitch est une **référence visuelle, pas du code à copier** : son HTML repose sur Tailwind, Google Fonts et Material Symbols par CDN, et contient des textes d'exemple ; les gabarits Twig sont réécrits à partir des maquettes, avec les vraies données et le composant `Menu`.

**Agents :** `architecte` (charte et découpage en lots, avant tout code) → `dev-symfony` (Twig, CSS, composants) → `testeur` (non-régression des pages) → `auditeur-securite` (en-têtes, ressources externes) → `verificateur` → `redacteur-docs`

- [x] Copier la charte Stitch dans le dépôt (`docs/design/stitch-resonance.md`, relevé du 2026-12-13) comme référence versionnée ; la tenir à jour quand la charte change dans Stitch.
- [x] Direction artistique à valider avec l'humain à partir de la charte Stitch « Résonance » (sarcelle et corail terre cuite, Playfair Display / Raleway / Red Hat Mono, minimalisme de galerie) : palette, typographies, ton des images ; écrans dessinés dans Stitch le 2026-12-13 (catalogue, fiche produit, compte client, connexion, erreurs, versions sombres). Décision notée dans un ADR et dans `MEMORY.md` — validée le 2026-12-13 (ADR 0006, charte §9).
- [x] Trancher CSS simple ou Tailwind sans Node.js : **CSS simple** (variables CSS reprenant les jetons Stitch), décidé par l'humain le 2026-12-13 (ADR 0006) ; écarts Stitch tranchés le même jour (`docs/design/charte.md` §9).
- [x] Charte en variables CSS (couleurs, typographie, espacements, rayons, ombres) dans `assets/styles/`, servie par **AssetMapper** (zéro Node.js, pas de framework CSS imposé sans décision) ; polices auto-hébergées dans `assets/` (pas de CDN tiers, RGPD : ni Google Fonts ni Material Symbols chargés depuis Google, contrairement aux maquettes Stitch). Fait au lot 1 du plan `docs/architecture/plans/etape-12-design.md` (2026-12-13).
- [ ] **Deux thèmes : mode clair (white mode) et mode sombre (dark mode)**, à partir des deux palettes `light` / `dark` de la charte Stitch : variables CSS par thème ; thème initial selon `prefers-color-scheme` ; bouton de bascule accessible (libellé, `aria-pressed`, clavier) via un contrôleur Stimulus, choix mémorisé dans un **cookie** (décidé le 2026-12-12) : posé par le contrôleur Stimulus (sans `fetch()`), lu par Twig pour écrire le thème sur `<html>` dès le rendu serveur, donc sans flash de mauvais thème ; valeur validée par liste blanche (thème clair ou sombre, sinon ignorée) ; `Path=/`, `SameSite=Lax`, `Secure` en HTTPS, durée d'un an ; cookie de préférence d'interface choisi par l'utilisateur, sans donnée personnelle (exempté de consentement, à confirmer dans l'ADR) ; sans cookie, `prefers-color-scheme` s'applique ; contrastes WCAG AA vérifiés **dans les deux thèmes** ; images, logos et icônes lisibles sur les deux fonds ; écrans sombres à dessiner dans Stitch. Les emails restent en clair ; EasyAdmin garde son propre mode sombre. Mécanisme fait au lot 2 (2026-12-13) ; contrastes et contrôle visuel des deux thèmes restent à faire (lots 10 et suivants).
- [x] Layout `base.html.twig` : en-tête, menu principal (composant `Menu`, jamais codé en dur), pied de page, fil d'Ariane, messages flash. Fait au lot 3 (2026-12-13) ; le fil d'Ariane reste aux pages (lots 5 à 9).
- [ ] Mise en forme de toutes les pages publiques : accueil, familles, instruments, catalogue et fiche produit, panier (`CartLive`, `AddToCartButton`), commande, paiement factice, compte client (adresses, commandes), connexion / inscription, pages d'erreur (404, 403, 500).
- [ ] Responsive (mobile d'abord) et accessibilité (contrastes WCAG AA, focus visible, navigation au clavier, textes alternatifs des images, `prefers-reduced-motion`).
- [ ] Images : tailles de miniatures LiipImagine adaptées à la mise en page (`srcset` si utile), `loading="lazy"`.
- [ ] Emails (confirmation, expédition) harmonisés avec la charte ; back-office EasyAdmin aux couleurs du site (`assets/styles/admin.css`), sans le restyler entièrement.
- [ ] Contrôle visuel de chaque page dans les deux thèmes, sur bureau et mobile.
- [ ] Tests fonctionnels existants toujours verts (les sélecteurs CSS des tests peuvent devoir être adaptés) ; `lint:twig` OK.
- [ ] Guide de la charte : `docs/design/charte.md` (variables, composants, règles d'usage).

## Étape 13 — Qualité, sécurité et documentation

**Agents :** `testeur`, `auditeur-securite`, `redacteur-docs`

- [ ] Couverture de tests sur les parties critiques (pages et menus publics, panier, commande, paiement, stock).
- [ ] Audit de sécurité complet (uploads, CSRF, contrôle d'accès, secrets).
- [ ] Rédiger `docs/architecture/overview.md` ; revérifier `docs/devops/docker-setup.md` et les ADR de `docs/architecture/decisions/` après l'étape 12 (design).
- [ ] PHPStan et PHP-CS-Fixer (déjà en place dans la CI « Qualité ») : revérifier après l'étape 12, pour s'assurer que la mise en place du design n'a fait perdre ni qualité ni sécurité.

## Étape 14 — CI et préproduction

**Agents :** `auditeur-securite` → `devops` → `verificateur`

- [ ] GitHub Actions : installation, lints, migrations sur une base de test, PHPUnit à chaque push / pull request.
- [ ] Déploiement sur VPS de préproduction (`docs/devops/vps-preprod.md`).

## Plus tard

- [ ] Traduction (Symfony Translation) dans les langues choisies à l'étape 0.
- [ ] Passerelle Stripe en mode test (composant `Webhook`), derrière `PaymentGatewayInterface`.
- [ ] Remboursements (`refunded`) ; l'expédition (`ship`) est faite à l'étape 11.
- [ ] Production.

---

## Conseils d'utilisation de Claude Code

- **Une étape = une branche = une conversation.** `/clear` entre deux tâches pour économiser le contexte.
- **Planifier avant de coder** pour les étapes 4, 6, 8, 9, 10, 11 et 12 : mode plan ou agent `architecte`.
- **Toujours relire le `git diff`** avant de committer : Claude ne committe jamais.
- **Toutes les commandes passent par le conteneur** : `docker compose exec php ...`.
- **Ne pas inventer** ce qui n'est pas décidé : le noter dans `MEMORY.md` dès que c'est tranché.
- **`/code-review`** avant chaque pull request, **`/context`** si une session devient lente.
