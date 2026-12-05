# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

2026-12-05 09:29, branche `feature/09-commande-and-workflow` (tout est commité sauf `CLAUDE.md`, `.claude/MEMORY.md` et la fiche `documentation-dev/2026-12-05_09-29_*`). **Étape 9 en cours : lots 1 à 5 sur 8 faits** selon `docs/architecture/plans/etape-09-commande.md` (ADR 0003) :
- Lot 1 : workflow `order_process` (`config/packages/workflow.yaml`), `OrderWorkflow`, `OrderTransition`, gardes (`checkout` : commande prête ; `pay` : adresses non anonymisées), `OrderReferenceSubscriber`.
- Lot 2 : carnet d'adresses `/compte/adresses…`, `AddressBook` (10 adresses max), `AddressVoter`, `ShippingCostCalculator::isDeliverable()`.
- Lot 3 : checkout `/commande`, `/commande/recapitulatif`, `/commande/confirmer` (`OrderBuilder`, `CheckoutHandler`, exceptions métier dans `src/Order/Exception/`).
- Lot 4 : « Mes commandes » `/compte/commandes…`, `OrderVoter`, annulation client (`CustomerOrderCanceller`) ; correctif CSRF → `CsrfProtectedTrait` (vraie 403).
- Lot 5 : RGPD `src/Gdpr/` (`AccountAnonymizer`, `RetentionPolicy`, `OrderAddressPurger`), commande `app:rgpd:anonymiser-adresses-commandes`, page `/compte/supprimer`.
Chaque lot : PHPStan 0 erreur, 259 tests existants verts, parcours vérifié par un test temporaire supprimé. **Aucun test définitif écrit pour l'étape 9, `verificateur` pas encore passé sur l'ensemble.**

**Prochaine action : lot 6 (`dev-symfony`) — commandes de démo dans `DemoStory` (`pending_payment`, `cancelled`)**, puis lot 7 (`testeur`, liste détaillée dans le plan §7, y compris : CSRF invalide → 403, tiers → 404 même avec jeton valide, purge avec horloge simulée et commande payée antidatée), puis lot 8 (`verificateur`), puis fiche de fin d'étape et mise à jour de `PLAN.md` (cases de l'étape 9).


## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Étape 9 (plan `docs/architecture/plans/etape-09-commande.md`) : lots 1 à 5 faits ; reste lot 6 (démo), lot 7 (tests), lot 8 (vérification)
- [ ] Story de commandes de démo (= lot 6 de l'étape 9)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [x] CI GitHub Actions « Qualité » (PHPStan + php-cs-fixer) — non encore exécutée sur GitHub
- [ ] Compléter la CI : PHPUnit + MariaDB + migrations, puis préproduction

## Décisions

- 2026-12-03 : périmètre = **tous les instruments de musique**, classés par familles. Public cible : passionnés de musique et personnes cherchant des informations sur des instruments ; vente d'instruments rares. Langues futures : anglais, espagnol, portugais.
- 2026-12-03 : clés primaires = **slugs** (`VARCHAR`, uniques, non modifiables) pour `InstrumentFamily`, `Instrument`, `Menu`, `Product` ; **UUIDv7** pour `Order` et `User`. Panier en session : `[productSlug => quantity]`.
- 2026-12-03 : contenu éditorial = entités `InstrumentFamily` et `Instrument` (slug, texte, image, `position`, `isPublished`), une page par famille et par instrument ; tout modifiable dans EasyAdmin.
- 2026-12-03 : menus = entités à part `Menu` / `MenuItem` (cible famille, instrument ou URL libre), un menu principal et au moins un par famille.
- 2026-12-04 : Docker de dev — variables Compose préfixées `DEV_` et surchargées via `.env.docker` (non versionné, modèle `.env.docker.dist`), le `.env` racine restant à Symfony ; MariaDB publiée sur le port hôte 3307 (3306 réservé par Windows) ; conteneur php en utilisateur `app` UID/GID 1000.
- 2026-12-04 : modèle de données (ADR 0001, `docs/architecture/database-schema.md`) — slugs PK `VARCHAR(150)` sans `readonly`, setter à usage unique (`LogicException`) + `SlugField` EasyAdmin à la création seulement ; UUIDv7 générés au constructeur, type `uuid` → `BINARY(16)` sur MariaDB 11.4 (DBAL 4.6, pas de type natif) ; `MenuItem` / `OrderItem` en `INT AUTO_INCREMENT` ; table `orders`.
- 2026-12-04 : `MenuItem` = 3 cibles nullables (famille, instrument, URL) avec « exactement une » par `Assert\Callback` + `CHECK` SQL ajouté à la main dans la migration ; suppressions : RESTRICT sur familles / instruments référencés et `Order → User`, CASCADE `Menu → MenuItem` et `Order → OrderItem`, SET NULL `Product → Instrument` et `OrderItem → Product`.
- 2026-12-04 : montants / stocks / quantités en `INT UNSIGNED` (suffixe `InCents`) ; `OrderItem` en `readOnly` + propriétés `readonly`, fabrique `fromProduct()` ; mapping Vich `products` en `delete_on_update/remove: false` (images des snapshots conservées) ; `Order.status` en `enumType` `OrderStatus`, `setStatus()` `@internal` réservé au `MethodMarkingStore` du workflow.
- 2026-12-04 : squelette Symfony — `APP_SECRET` vide dans `.env` (versionné), valeur de dev dans `.env.dev` (versionné, dev seulement — corrigé le 2026-12-04 : un clone neuf sans `.env.local` plantait au rendu) ; fichiers compose des recettes Flex supprimés (seul notre `compose.yaml` fait foi) ; `declare(strict_types=1);` ajouté aux fichiers PHP générés, sauf ceux réécrits par Flex (`config/bundles.php`, `config/reference.php`, `importmap.php`).
- 2026-12-04 : bundles — Vich et Liip enregistrés à la main (recettes contrib ignorées par Flex) ; Liip en driver `gd` avec `thumb_small` / `thumb_medium` ; sanitizer `app.rich_text` pour les textes riches de l'admin ; workflow `order_process` différé jusqu'à l'entité `Order`.
- 2026-12-04 : ADR 0002 — carnet `Address` (UUIDv7, CASCADE depuis `User`) + snapshots immuables `AddressSnapshot` (embeddable `shipping_*` / `billing_*`) dans `Order`, reçus au constructeur ; pas de commande sans compte (`Order.user` non nul).
- 2026-12-04 : ADR 0002 — TVA : prix HT, taux par produit en points de base (`SMALLINT UNSIGNED`, 0/600/1200/2100), arrondi **par ligne** au demi supérieur (`App\Pricing\Vat`), totaux = sommes ; `OrderItem` fige HT unitaire, taux, HT/TVA/TTC ligne ; `Order` fige totaux HT/TVA/TTC ; colonnes renommées `*_excl_vat_*` / `total_incl_vat_in_cents` (RENAME manuel, nouvelle migration).
- 2026-12-04 : ADR 0002 — port : `ShippingZone` / `ShippingZoneCountry` (PK pays ISO `CHAR(2)`) / `ShippingRate` (seuil HT, prix HT) ; TVA du port au taux du panier, ventilée au prorata du HT par taux (plus grands restes, égalité → taux le plus élevé), stockée dans `OrderShippingVatShare`.
- 2026-12-04 : ADR 0002 — numéro `CMD-AAAA-NNNNNN` (`orders.reference` unique) à l'entrée dans `pending_payment`, compteur `order_sequence` lu en `SELECT … FOR UPDATE` dans la transaction de la transition (sans doublon ni trou) ; RGPD : compte anonymisé (jamais supprimé), commandes payées conservées, adresses des commandes anonymisées après `app.gdpr.order_retention_years` (défaut 10 ans, à faire valider).

- 2026-12-04 : données de démo — `doctrine:fixtures:load -n` → `AppFixtures` → `DemoStory::load()` ; images sources versionnées dans `fixtures/images/` (générées par `fixtures/generer-images.php`, GD) et copiées dans `public/uploads/` au chargement ; comptes de dev `admin@example.test` / `admin-demo-2026` et `client@example.test` / `client-demo-2026`.
- 2026-12-04 : front public — instrument publié dont la famille n'est pas publiée → 404 (et masqué des menus) ; produits filtrés sur `isPublished` seulement, stock affiché (« En stock » / « Épuisé ») sans masquer le produit ; montants affichés par le filtre Twig `money` (TTC via `Product::getPriceInclVatInCents()`).

- 2026-12-04 : authentification — `form_login` + `logout` avec CSRF, `login_throttling` 5 / 15 min, limiteur `inscription` 5 POST / heure / IP (1000 en test) ; locale par défaut `fr` ; `UserChecker` refuse les comptes anonymisés avec la clé `Invalid credentials.` (message identique à un mauvais mot de passe) ; inscription = `ROLE_USER` imposé, domaine `anonyme.invalid` interdit ; `User::__serialize()` remplace le hash par un `crc32c` en session.
- 2026-12-05 : ADR 0003 — workflow `order_process` (state_machine, `method` sur `status`, places = `OrderStatus`) : `checkout` cart→pending_payment (garde `isReadyForCheckout`), `pay`, `ship`, `cancel` depuis cart / pending_payment **seulement** (confirmé par l'humain), `refund` depuis paid / shipped ; noms dans `enum OrderTransition` ; toute transition via `App\Order\OrderWorkflow` **dans une transaction** avec le flush (`apply()` refuse hors transaction).
- 2026-12-05 : ADR 0003 — checkout : jamais de commande persistée en `cart` ; `OrderBuilder` construit l'`Order` en mémoire (aperçu = confirmation) ; contrôle du TTC affiché (`expectedTotalInclVatInCents`) ; stock contrôlé par `CartService::getLines()` avant la transaction, **sans réservation ni verrou** (garantie à l'étape 10 par `UPDATE … WHERE stock >= q` dans la transaction de `pay`) ; panier vidé après commit ; adresses du carnet résolues par requête restreinte au propriétaire ; refus d'accès commande / adresse en 404 ; aucune migration.
- 2026-12-05 : ADR 0003 — RGPD : `AccountAnonymizer` verrouille les commandes du client, annule les non payées via le workflow, anonymise leurs adresses ; page `/compte/supprimer` avec mot de passe, refusée aux admins ; purge `app:rgpd:anonymiser-adresses-commandes` par lots relus jusqu'à épuisement, date limite au 1er janvier Bruxelles. Plan : `docs/architecture/plans/etape-09-commande.md`.
- 2026-12-05 : réponses de l'humain (ADR 0003) — stock contrôlé **au paiement**, sans réservation au checkout (le second client sur le dernier exemplaire est refusé au paiement, étape 10) ; **annulation par le client** d'une commande `pending_payment` (POST + CSRF, `OrderVoter::CANCEL` propriétaire seulement, 404 sinon, `CustomerOrderCanceller` sous verrou, résultat en enum) ; **délai court** `app.gdpr.unpaid_order_retention_months` (défaut 12) pour les commandes jamais payées = statut `pending_payment` ou `cancelled` (sans migration, car `cancel` est impossible après `pay`), `pending_payment` annulées puis anonymisées, garde `pay` sur adresses anonymisées ; suppression de compte **refusée aux `ROLE_ADMIN`** (confirmé).
- 2026-12-04 : panier — utilisable sans compte (compte exigé au checkout) ; quantité bornée à `[1, stock]` ; à la lecture, lignes disparues / dépubliées / épuisées retirées et quantités ramenées au stock, avec message ; `CartLine` calcule HT / TVA / TTC comme `OrderItem` (base de l'étape 9) ; pas de frais de port dans le panier (pays inconnu).

- 2026-12-05 : qualité — PHPStan niveau 8 (`src` + `tests`, extensions Symfony et Doctrine via `extension-installer`, chargeurs dans `tools/phpstan/`), **sans baseline** ; seule exclusion : `doctrine.columnType` / `doctrine.associationType` dans `src/Entity/*` (entités nullables avant persistance, ADR 0001) ; php-cs-fixer règles `@Symfony` ; CI GitHub Actions « Qualité » (`.github/workflows/qualite.yml`, push `main` + PR) ; `composer.json` en `php >=8.5`. Alias bash du conteneur php dans `docker/php/bash_aliases`. Hook Claude Code `PostToolUse` (`.claude/settings.json` → `.claude/hooks/php-qualite.sh`) : php-cs-fixer (correction) puis PHPStan sur chaque fichier PHP écrit ; erreur PHPStan = code 2 renvoyé à Claude.
- 2026-12-05 : CSRF des actions POST protégées — `App\Controller\CsrfProtectedTrait::denyUnlessCsrfValid()` en première ligne du contrôleur (vraie 403) ; ne pas utiliser `#[IsCsrfTokenValid]` (Symfony 7.4 : exception d'authentification → redirection vers la connexion, et évalué avant `#[IsGranted]`, donc un tiers voyait une redirection au lieu de la 404 du voter).

## Points ouverts

- Authentification (audit étape 7) : vérification de l'email à l'inscription et parcours neutre (pas d'énumération par « email déjà utilisé ») ; égalisation du temps de réponse à la connexion (hash factice) ; `trusted_proxies` / `trusted_hosts` avant la préproduction ; « mot de passe oublié », changement de mot de passe, `remember_me` ; vrai test 403 sur `/admin` une fois le dashboard EasyAdmin créé ; pas de fixtures en préproduction.

- Panier : le compteur d'en-tête (`CartService::count()`) lit la session sans base, il peut compter un produit dépublié jusqu'au prochain affichage du panier ; les entrées de session invalides sont ignorées mais pas effacées tant qu'aucune écriture n'a lieu. Sans gravité.

- Images Docker `mailpit` en `latest` : à épingler sur une version précise avant la CI.
- MariaDB publiée sur toutes les interfaces de l'hôte (le préfixe `127.0.0.1:` posait problème sous Docker Desktop) : à resserrer si nécessaire.
- Dashboard EasyAdmin à créer (`make:admin:dashboard`) avec les premiers CRUD.
- Modèle — non tranchés : devise (EUR implicite), `paymentReference` (étape 10), slugs traduits, nettoyage des images produits orphelines.
- ADR 0002 — à trancher : TVA OSS (pays de destination) et autoliquidation B2B ; numérotation des factures ; port au poids / volume ; adresse par défaut.
- Délais de conservation RGPD des commandes (`app.gdpr.order_retention_years`, 10 ans par défaut ; `app.gdpr.unpaid_order_retention_months`, 12 mois par défaut pour les commandes jamais payées) : à faire valider par un comptable / juriste.
- Base de test `app_test` : construite par les migrations (Foundry `reset.mode: migrate`) ; droits via `docker/mariadb/initdb/01-grant-test.sh` sur volume neuf (script **sourcé** par l'entrypoint : jamais de `set -eu` dedans, il faisait planter l'init — corrigé le 2026-12-04), GRANT appliqué à la main sur les volumes créés avant ce correctif.
- Repositories du front : les collections (instruments d'une famille, entrées d'un menu) sont filtrées par fetch join + `WHERE` ; si l'entité est déjà dans l'identity map, Doctrine renvoie la collection complète (les tests font `EntityManager::clear()`). Sans effet en production (une requête HTTP = un EntityManager neuf), mais à revoir si ces méthodes sont réutilisées ailleurs (préférer des requêtes séparées ou un filtrage `Criteria`).
