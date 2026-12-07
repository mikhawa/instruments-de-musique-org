# Plan — Étape 11 : back-office EasyAdmin, livraison, expédition suivie

- **Décisions :** [ADR 0005](../decisions/0005-back-office-easyadmin.md), acceptée avec les réponses de l'humain du 2026-12-06 (et ADR 0001 à 0004).
- **Version :** `easycorp/easyadmin-bundle` **v5.10.4**. Seules les URL lisibles existent ; les routes sont déclarées par `#[AdminDashboard]` et `#[AdminRoute]`. `config/routes/easyadmin.yaml` existe déjà ; `src/Controller/Admin/` est absent.
- **Enchaînement :**

  | Lot | Agent | Objet |
  |---|---|---|
  | 1 | `dev-symfony` | Domaine de l'expédition (`Carrier`, `ShipmentDetails`, `Order::recordShipment()`, écouteur `transition.ship`, garde, RGPD) |
  | 2 | `migrations` | Migration : colonnes d'expédition et `CHECK` sur `orders` |
  | 3 | `dev-symfony` | Services de l'admin (transitions, stock, rôles, suppressions, `EuroCentsType`) et commande console |
  | 4 | `dev-symfony` | Email d'expédition, « Mes commandes », `DemoStory`, tests existants à corriger |
  | 5 | `admin-crud` | Tableau de bord et CRUD éditoriaux (familles, instruments, menus, entrées) |
  | 6 | `admin-crud` | CRUD produits |
  | 7 | `dev-symfony` | Ajustement du stock |
  | 8 | `dev-symfony` | Livraison : CRUD zones (tarifs en collection) et pays |
  | 9 | `dev-symfony` | Commandes : lecture seule, expédition (formulaire de suivi), annulation |
  | 10 | `dev-symfony` | Utilisateurs : rôles, anonymisation |
  | 11 | `testeur` | Tests complémentaires et d'architecture |
  | 12 | `auditeur-securite` | Audit |
  | 13 | `verificateur` | Vérification complète |
  | 14 | `redacteur-docs` | Documentation |

- **Hors périmètre :**
  - remboursement (décision de l'humain : avec Stripe) et restitution de stock ;
  - registre des mouvements de stock ;
  - plusieurs colis par commande ;
  - liens de suivi tant que les URL des transporteurs ne sont pas validées ;
  - journal d'audit en base ;
  - double authentification et filtrage IP de `/admin` ;
  - glisser-déposer pour l'ordre d'affichage.
- **Prérequis :** fusion de l'étape 10 (faite, `61cce8d`). Les questions sont tranchées, sauf une, non bloquante : la liste des transporteurs (ADR 0005, fin). Le plan applique la proposition.

## 0. Invariants et règles transverses

### 0.1 Invariants à préserver

- **Montants en centimes `int`, aucun `float`**, y compris dans les formulaires : `EuroCentsType`, jamais `MoneyField` ni `MoneyType`.
  - Affichage par le filtre `money`.
  - Aucun recalcul de TVA : le TTC d'un produit vient de `Product::getPriceInclVatInCents()`, les montants de commande d'`Order` et d'`OrderItem`.
- **Clés primaires naturelles** (slugs, code pays) : saisies à la création seulement, **absentes** de l'édition.
- **UUIDv7** (`Order`, `User`) : jamais saisis. `Requirement::UUID_V7` sur `entityId` dans les routes personnalisées.
- **`OrderItem` reste un snapshot** : l'admin et les emails lisent `productName`, la quantité et les montants figés, jamais `item.product.*`. Un lien vers le produit est permis s'il existe encore.
- **Jamais `setStatus()`, ni `WorkflowInterface::apply()` direct.** Les transitions passent par `OrderWorkflow::apply()`, dans la transaction de `AdminOrderTransitioner`.
  - `pay` reste réservée à `PaymentResultHandler`.
  - `ship` n'est appliquée que par `AdminOrderTransitioner::ship()`, avec un `ShipmentDetails`.
  - `refund` et `checkout` ne sont jamais proposées dans l'admin.
  - `PaymentGatewayInterface` n'est pas modifiée.
- **Stock** : écrit seulement par `StockKeeper` (paiement), par `StockAdjuster` (admin) et par le formulaire de **création** d'un produit.
- **Aucune exception pour un cas métier attendu dans `wrapInTransaction()`** : les services renvoient une `enum` de résultat.
- **CSRF.**
  - Bouton POST simple : `CsrfProtectedTrait::denyUnlessCsrfValid()` en première ligne (vraie 403).
  - Formulaires (stock, expédition) : jeton du composant Form, avec un `csrf_token_id` **à jeton de session**, absent de `stateless_token_ids`.
  - Jamais `#[IsCsrfTokenValid]`.
- **Emails** : transport `async`, insérés dans la transaction de la transition, contexte **scalaire seulement**.
- **Contrôleurs maigres** : configuration des champs et traduction « résultat → message flash » seulement.
- **Qualité** : PHPStan niveau 8 sans baseline ; `@extends AbstractCrudController<Entité>` ; php-cs-fixer ; `declare(strict_types=1);` ; textes en français.

### 0.2 Carte des routes (préfixe `/admin`, noms préfixés `admin_`)

Un `#[AdminRoute(path: '…', name: '…')]` **de classe** sur chaque contrôleur CRUD :

| Contrôleur | Chemin | Préfixe de nom |
|---|---|---|
| `InstrumentFamilyCrudController` | `/admin/familles` | `admin_famille_` |
| `InstrumentCrudController` | `/admin/instruments` | `admin_instrument_` |
| `MenuCrudController` | `/admin/menus` | `admin_menu_` |
| `MenuItemCrudController` | `/admin/entrees-de-menu` | `admin_entree_menu_` |
| `ProductCrudController` | `/admin/produits` | `admin_produit_` |
| `ShippingZoneCrudController` | `/admin/zones-de-livraison` | `admin_zone_` |
| `ShippingZoneCountryCrudController` | `/admin/pays-livres` | `admin_pays_` |
| `OrderCrudController` | `/admin/commandes` | `admin_commande_` |
| `UserCrudController` | `/admin/utilisateurs` | `admin_utilisateur_` |

Actions personnalisées :

| Action | Méthode | Chemin | Lot |
|---|---|---|---|
| Ajuster le stock | GET + POST (formulaire) | `/admin/produits/{entityId}/stock` | 7 |
| Expédier | GET + POST (formulaire) | `/admin/commandes/{entityId}/expedier` | 9 |
| Annuler | POST (bouton + CSRF) | `/admin/commandes/{entityId}/annuler` | 9 |
| Promouvoir / retirer administrateur | POST | `/admin/utilisateurs/{entityId}/promouvoir`, `…/retrograder` | 10 |
| Anonymiser | POST | `/admin/utilisateurs/{entityId}/anonymiser` | 10 |

Contrôle : `docker compose exec php php bin/console debug:router | grep admin_`. Dans les tests, les URL viennent du routeur, jamais d'un chemin écrit en dur.

### 0.3 Tests : exécutions ciblées

La suite complète dure environ 9 minutes : **une seule exécution complète**, au lot 13. Chaque lot ne lance que ses propres tests :

```
docker compose exec php php bin/phpunit tests/Unit
docker compose exec php php bin/phpunit tests/Integration/Admin
docker compose exec php php bin/phpunit tests/Functional/Admin
docker compose exec php php bin/phpunit --filter <NomDuTest>
```

**Jamais deux `bin/phpunit` en même temps** : Foundry recrée `app_test`.

### 0.4 Tests existants cassés par le lot 1 (attendu)

`ship` exige désormais `context['shipment']`. Corrections au lot 4, sauf `CreeDesCommandes`, corrigé dès le lot 1 :

- `tests/Support/CreeDesCommandes.php` (ligne ~76, chemin `Shipped`) : fournir `[ShipmentDetails::CONTEXT_KEY => new ShipmentDetails(Carrier::Colissimo, 'TEST'.<suffixe>)]` ;
- `tests/Integration/OrderWorkflowTest.php` (~119 et ~134) et `tests/Integration/PaiementWorkflowTest.php` (~154) : fournir le contexte. Le cas « expédier depuis `pending_payment` » (~130) reste refusé par le workflow ;
- `src/Story/DemoStory.php` (~240) : passe par `AdminOrderTransitioner::ship()` (lot 4) ;
- `tests/Functional/AuthentificationTest.php` (~151) suppose qu'aucune route `/admin` n'existe : remplacé au lot 5 (anonyme → `/connexion`, `ROLE_USER` → 403, admin → 200). Cela solde le point ouvert « vrai test 403 sur `/admin` » ;
- `tests/Unit/Architecture/PaiementUniquePointDEntreeTest.php` (~48, « seul `OrderConfirmationMailer` envoie un email ») : élargi à `OrderShippedMailer` au lot 4.

Pour retrouver les autres appels : `grep -rn "OrderTransition::Ship" tests/ src/`.

---

## Lot 1 — Domaine de l'expédition (`dev-symfony`)

### 1.1 Fichiers

| Fichier | Statut | Rôle |
|---|---|---|
| `src/Shipping/Carrier.php` | créé | `enum Carrier: string` : `Bpost = 'bpost'`, `PostNL = 'postnl'`, `Dhl = 'dhl'`, `Ups = 'ups'`, `Colissimo = 'colissimo'`, `MondialRelay = 'mondial_relay'`, `Other = 'other'`. `label()` en français ; `trackingUrl(string $number): ?string` renvoie `null` pour tous les cas à l'étape 11 (question ouverte), avec un docblock qui précise qu'il faut faire `rawurlencode()` du numéro quand une URL sera ajoutée |
| `src/Shipping/ShipmentDetails.php` | créé | `final readonly class` : `Carrier $carrier`, `string $trackingNumber` ; `const CONTEXT_KEY = 'shipment'`. Le constructeur normalise le numéro (`strtoupper`, espaces retirés) et lève `\InvalidArgumentException` s'il ne correspond pas à `^[A-Z0-9][A-Z0-9-]{3,39}$`. Fabrique `fromInput(Carrier, string)` |
| `src/Entity/Order.php` | modifié | 1.2 |
| `src/EventSubscriber/OrderShipmentRecorder.php` | créé | écoute `workflow.order_process.transition.ship`. Exige `context[ShipmentDetails::CONTEXT_KEY]` de type `ShipmentDetails`, sinon `\LogicException('La transition « ship » exige les informations d'expédition.')`. Appelle `$order->recordShipment($d->carrier, $d->trackingNumber, $this->clock->now())` |
| `src/EventSubscriber/OrderWorkflowGuardSubscriber.php` | modifié | garde `guard.ship` : bloquée si `getAddressesAnonymizedAt() !== null` |
| `tests/Support/CreeDesCommandes.php` | modifié | §0.4 |

### 1.2 `Order` (modifié)

- Propriétés :
  - `?Carrier $carrier = null` : `#[ORM\Column(length: 20, nullable: true, enumType: Carrier::class)]` ;
  - `?string $trackingNumber = null` : `#[ORM\Column(length: 64, nullable: true)]` ;
  - `?\DateTimeImmutable $shippedAt = null` : `#[ORM\Column(nullable: true)]`.
- `recordShipment(Carrier $carrier, string $trackingNumber, \DateTimeImmutable $shippedAt): void`. Docblock : « réservée à `OrderShipmentRecorder` (`transition.ship`) ».
  - `\LogicException` si le statut n'est pas `Paid` ou si `shippedAt` est déjà renseigné ;
  - `\InvalidArgumentException` si le numéro est vide ou dépasse 64 caractères.
- Getters `getCarrier()`, `getTrackingNumber()` et `getShippedAt()`. Aucun setter.
- `anonymizeAddresses()` met aussi `trackingNumber` à `null` (ADR 0005 §14, RGPD). `carrier` et `shippedAt` sont conservés.

### 1.3 Tests livrés avec le lot

- `tests/Unit/Shipping/ShipmentDetailsTest.php` :
  - normalisation : `" 6a 123-456 "` → `6A123-456` ;
  - refus : vide, 3 caractères, 41 caractères, caractères interdits ;
  - libellés de `Carrier`.
- `tests/Unit/OrderTest.php` (complément) :
  - `recordShipment()` refusée hors `paid`, et refusée deux fois ;
  - `anonymizeAddresses()` efface le numéro de suivi et garde `carrier` et `shippedAt`.

Exécution : `bin/phpunit tests/Unit`. Les tests d'intégration attendent la migration du lot 2.

---

## Lot 2 — Migration (`migrations`)

`docker compose exec php php bin/console make:migration`, puis compléter à la main :

```sql
-- up()
ALTER TABLE orders ADD carrier VARCHAR(20) DEFAULT NULL, ADD tracking_number VARCHAR(64) DEFAULT NULL,
    ADD shipped_at DATETIME DEFAULT NULL;                                   -- (immutable)
-- Reprise des commandes déjà expédiées (bases de dev) avant les CHECK :
UPDATE orders SET shipped_at = updated_at, carrier = 'other', tracking_number = 'NON-RENSEIGNE'
    WHERE status = 'shipped';
ALTER TABLE orders ADD CONSTRAINT chk_orders_shipped_status CHECK (
    (status <> 'shipped' OR shipped_at IS NOT NULL)
    AND (shipped_at IS NULL OR status IN ('shipped', 'refunded')));
ALTER TABLE orders ADD CONSTRAINT chk_orders_carrier_shipped CHECK ((carrier IS NULL) = (shipped_at IS NULL));
ALTER TABLE orders ADD CONSTRAINT chk_orders_tracking CHECK (
    (tracking_number IS NULL OR carrier IS NOT NULL)
    AND (shipped_at IS NULL OR tracking_number IS NOT NULL OR addresses_anonymized_at IS NOT NULL));
-- down() : DROP CONSTRAINT x3, DROP COLUMN x3 (ordre inverse)
```

- Vérifier les chaînes exactes de `OrderStatus` et le nom réel des colonnes `updated_at` et `addresses_anonymized_at` dans les migrations existantes.
- Un index n'est pas nécessaire : aucune recherche par numéro de suivi n'est prévue.
- Contrôles :
  - `doctrine:migrations:migrate -n` ;
  - `doctrine:schema:validate` (« in sync ») ;
  - `down` puis `up` sur la base de dev ;
  - `doctrine:fixtures:load -n` **après** le lot 4.
- Tests (intégration, livrés avec le lot) : `tests/Integration/ExpeditionContraintesSqlTest.php`, en SQL direct :
  - `shipped` sans `shipped_at` → violation ;
  - `shipped_at` sur une commande `paid` → violation ;
  - `carrier` sans `shipped_at` → violation ;
  - `shipped_at` sans numéro ni anonymisation → violation ;
  - les mêmes colonnes avec `addresses_anonymized_at` et sans numéro → acceptées ;
  - `refunded` sans `shipped_at` → acceptée.

---

## Lot 3 — Services de l'admin (`dev-symfony`)

Aucun contrôleur. Tout est testable sans EasyAdmin.

### 3.1 Fichiers

| Fichier | Statut | Rôle |
|---|---|---|
| `src/Admin/AdminOrderTransitioner.php` | créé | 3.2 |
| `src/Admin/AdminTransitionResult.php` | créé | `enum` : `Applied`, `NotAllowed` |
| `src/Inventory/StockAdjuster.php` | créé | 3.3 |
| `src/Inventory/StockAdjustmentResult.php` | créé | `enum` : `Adjusted`, `Unchanged`, `StockChanged`, `ProductGone` |
| `src/Inventory/StockAdjustment.php` | créé | `final readonly class` : `StockAdjustmentResult $result`, `?int $currentStock` |
| `src/Repository/ProductRepository.php` | modifié | `setStockLevel(string $slug, int $stock): void` (DBAL `UPDATE product SET stock = :stock WHERE slug = :s`, ne touche pas `updated_at` ; `\LogicException` hors transaction ; `\InvalidArgumentException` hors de `[0, 4294967295]`) ; `countPublishedOutOfStock(): int` |
| `src/Repository/OrderRepository.php` | modifié | `countByStatus(OrderStatus): int` |
| `src/Repository/OrderItemRepository.php` | modifié (ou créé s'il n'existe pas) | `countByProduct(Product): int` |
| `src/Repository/InstrumentRepository.php`, `MenuRepository.php`, `MenuItemRepository.php` | modifiés | `countByFamily`, `countByTargetFamily`, `countByTargetInstrument` |
| `src/Security/AdminRoleManager.php` | créé | 3.4 |
| `src/Security/AdminRoleChangeResult.php` | créé | `enum` : `Granted`, `Revoked`, `AlreadyAdmin`, `NotAdmin`, `SelfRevocation`, `LastAdmin`, `Anonymized` |
| `src/Repository/UserRepository.php` | modifié | `lockActiveAdmins(): list<User>` : comptes non anonymisés dont `roles` contient `"ROLE_ADMIN"`. Requête native `roles LIKE '%"ROLE_ADMIN"%' … ORDER BY id FOR UPDATE`, hydratée par `ResultSetMappingBuilder`. `\LogicException` hors transaction |
| `src/Command/AdminRoleCommand.php` | créé | `app:utilisateur:role-admin <email> [--retirer]` (3.5) |
| `src/Admin/DeletionGuard.php` | créé | 3.6 |
| `src/EventSubscriber/Admin/DeletionGuardSubscriber.php` | créé | 3.6 |
| `src/Form/Type/EuroCentsType.php` | créé | 3.7 |
| `src/Form/DataTransformer/EuroCentsTransformer.php` | créé | 3.7 |

### 3.2 `App\Admin\AdminOrderTransitioner`

```php
final class AdminOrderTransitioner
{
    public function __construct(
        private readonly OrderWorkflow $workflow,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {}

    public function canShip(Order $order): bool;   // sans verrou : affichage
    public function canCancel(Order $order): bool; // sans verrou : affichage
    public function ship(Order $order, ShipmentDetails $shipment, ?User $admin): AdminTransitionResult;
    public function cancel(Order $order, User $admin): AdminTransitionResult;
}
```

- `ship()` et `cancel()` suivent le même schéma, dans `wrapInTransaction()` :
  1. `refresh($order, LockMode::PESSIMISTIC_WRITE)` ;
  2. `!can()` → `NotAllowed` ;
  3. `apply()` :
     - `ship` avec `[ShipmentDetails::CONTEXT_KEY => $shipment, 'actor' => 'admin']` ;
     - `cancel` avec `['cancel_reason' => 'admin', 'actor' => 'admin']` ;
  4. résultat `Applied`.
- Journal `info` : UUID de la commande, référence, transition, UUID de l'administrateur (`demo` si `$admin` est null, cas de `DemoStory`).
- `OrderTransition::Pay`, `Checkout` et `Refund` n'apparaissent pas dans ce service.
- Concurrence avec `PaymentResultHandler` : verrou sur la même ligne, donc traitements sérialisés. Une annulation par l'admin suivie d'un paiement donne `NotPayable`.

### 3.3 `App\Inventory\StockAdjuster`

`adjust(string $slug, int $expectedStock, int $newStock, User $admin): StockAdjustment`

- `$newStock < 0` → `\InvalidArgumentException`.
- Dans `wrapInTransaction()` :
  1. `lockStockLevels([$slug])` ;
  2. slug absent → `ProductGone` ;
  3. stock courant ≠ `$expectedStock` → `StockChanged` avec la valeur courante, sans écriture ;
  4. `$newStock === $expectedStock` → `Unchanged` ;
  5. `setStockLevel()` → `Adjusted`.
- Journal `info` : slug, ancien et nouveau stock, UUID de l'administrateur.

### 3.4 `App\Security\AdminRoleManager`

- `grant(User $target)` : compte anonymisé → `Anonymized` ; déjà admin → `AlreadyAdmin` ; sinon ajout de `ROLE_ADMIN` aux rôles stockés, dans une transaction → `Granted`.
- `revoke(User $target, ?User $actor)`, dans une transaction (`$actor` null = console) :
  1. soi-même → `SelfRevocation` ;
  2. `lockActiveAdmins()` ;
  3. cible absente de la liste → `NotAdmin` ;
  4. un seul administrateur → `LastAdmin` ;
  5. sinon, retrait du rôle → `Revoked`.
- Journal `info` (UUID, jamais l'email).

### 3.5 Commande `app:utilisateur:role-admin`

- Argument `email`, option `--retirer`.
- Email inconnu : code 1.
- Code 0 pour `Granted`, `Revoked`, `AlreadyAdmin` et `NotAdmin` ; code 1 sinon. Messages `SymfonyStyle`.

### 3.6 `DeletionGuard` et son écouteur

`blockersFor(object $entity): list<string>` renvoie des messages lisibles :

- `InstrumentFamily` : instruments, menus, entrées de menu ;
- `Instrument` : entrées de menu ;
- `Product` : lignes de commande. Une seule suffit à bloquer (décision de l'humain : on le dépublie) ;
- `ShippingZone` : pays rattachés (« déplacez ou retirez d'abord ses N pays ») ;
- autres entités : `[]`.

`DeletionGuardSubscriber` écoute `BeforeEntityDeletedEvent`. S'il y a des blocages :

- un message flash `danger` par blocage ;
- `setResponse(new RedirectResponse(<détail>, 303))` via `AdminUrlGeneratorInterface` ;
- aucune écriture.

### 3.7 `EuroCentsType`

- Parent `TextType`, `invalid_message` « Montant invalide : utilisez par exemple 19,99. », `inputmode=decimal`.
- `transform(?int)` : `null` → `''` ; `1999` → `'19,99'` (division entière et modulo).
- `reverseTransform(?string)` :
  - on retire les espaces ;
  - `''` → `null` ;
  - l'expression `^(\d{1,7})(?:[.,](\d{1,2}))?$` doit correspondre, sinon `TransformationFailedException` ;
  - les décimales sont complétées à droite par des `0` ;
  - résultat : `(int) $entier * 100 + (int) $décimales`. **Aucune opération flottante.**

### 3.8 Tests livrés avec le lot

- `tests/Unit/Form/EuroCentsTransformerTest.php` :
  - `19,99` et `19.99` → 1999 ; `0,5` → 50 ; `0` → 0 ; `1 234,56` → 123456 ;
  - `19,999`, `-1`, `1e3`, `abc` et `19,` refusés ;
  - transformation inverse.
- `tests/Integration/Admin/AdminOrderTransitionerTest.php` :
  - `ship` depuis `paid` → `shipped`, `carrier`, `tracking_number` et `shipped_at` relus en base, 1 email en file (le comptage dépend du lot 4 : l'asserter à partir du lot 4) ;
  - `ship` depuis `pending_payment` → `NotAllowed` ;
  - `ship` sur des adresses anonymisées → `NotAllowed` ;
  - `cancel` depuis `pending_payment` → `cancelled` ; depuis `paid` → `NotAllowed`, rien n'est écrit ;
  - l'EntityManager reste ouvert ;
  - `OrderWorkflow::transition($order, Ship)` sans contexte → `\LogicException`, statut inchangé.
- `tests/Integration/Admin/StockAdjusterTest.php` : `Adjusted`, `StockChanged` (`UPDATE` SQL intercalé), `Unchanged`, `ProductGone`, stock négatif refusé, `updated_at` inchangé.
- `tests/Integration/Admin/AdminRoleManagerTest.php` : tous les cas de l'enum, y compris la console (`actor` null).
- `tests/Integration/Admin/DeletionGuardTest.php` : chaque cas, et `[]` sans lien.
- `tests/Integration/Admin/AdminRoleCommandTest.php` (`CommandTester`).

Exécution : `tests/Unit`, puis `tests/Integration/Admin`.

---

## Lot 4 — Email d'expédition, « Mes commandes », démo (`dev-symfony`)

### 4.1 Fichiers

| Fichier | Statut | Rôle |
|---|---|---|
| `src/Mailer/OrderShippedMailer.php` | créé | sur le modèle d'`OrderConfirmationMailer` : `send(Order)` et `context(Order): array` (public, testé) |
| `src/EventSubscriber/OrderShippedSubscriber.php` | créé | `workflow.order_process.completed.ship` → `sendShippingNotice()` ; vérifie `instanceof Order` ; ne rattrape aucune exception |
| `templates/emails/order_shipped.html.twig` | créé | HTML |
| `templates/emails/order_shipped.txt.twig` | créé | texte |
| `templates/account/orders/show.html.twig` | modifié | si `order.shippedAt` : « Expédiée le … par {{ order.carrier.label }} » et « N° de suivi : … », avec un lien `target="_blank" rel="noopener noreferrer"` si `order.carrier.trackingUrl(order.trackingNumber)` existe ; numéro absent (purge RGPD) → la ligne de suivi est omise |
| `templates/account/orders/index.html.twig` | modifié (facultatif) | date d'expédition dans la colonne statut |
| `src/Story/DemoStory.php` | modifié | la commande expédiée passe par `AdminOrderTransitioner::ship($expediee, new ShipmentDetails(Carrier::Colissimo, 'DEMO0000000001FR'), null)` avec une assertion `Applied`. Mettre à jour le docblock : 3 emails en file au chargement |
| tests listés en §0.4 | modifiés | contexte `shipment` ; architecture : expéditeurs d'email = `OrderConfirmationMailer` et `OrderShippedMailer` |

### 4.2 `OrderShippedMailer`

- `context()` ne contient **que des scalaires et des tableaux** :
  - `reference`, `firstName` (snapshot de facturation) ;
  - `shippedAt` (ISO 8601), `carrierLabel`, `trackingNumber`, `trackingUrl` (`?string`) ;
  - `items` : liste de `{name, quantity}` ;
  - `shippingAddress` : lignes formatées, pays par `Countries::getName($code, 'fr')` ;
  - `orderUrl` (`app_account_order_show`, absolue).
- `send()` :
  - si `$order->getUser()?->isAnonymized()` → aucun email, journal `info` (UUID et référence), retour ;
  - sinon : `from(app.mailer.sender)`, `to` client, `subject('Votre commande %s a été expédiée')`, `locale('fr')`.
- Gabarits : aucun `|raw` ; pas de mention de montant (inutile ici).

### 4.3 Tests livrés avec le lot

- `tests/Integration/OrderShippedMailerTest.php` :
  - contexte scalaire (`array_walk_recursive`) ;
  - URL absolue ;
  - après `ship`, l'enveloppe `async` contient un `SendEmailMessage` adressé au client, avec le bon objet ;
  - rendu (`twig.mime_body_renderer`) : la référence, le numéro et le transporteur figurent dans le HTML et le texte ;
  - compte anonymisé → 0 email ;
  - `ship` annulé par une exception (écouteur de test qui lève) → 0 email (rollback).
- `tests/Functional/CommandesClientFonctionnelTest.php` (complément) : une commande expédiée affiche la date, le transporteur et le numéro ; après purge RGPD, le numéro n'apparaît plus.
- `tests/Integration/DemoStory*Test.php` (complément) : la commande expédiée porte `carrier = colissimo` et un numéro ; 3 lignes dans `messenger_messages`.
- `tests/Integration/AnonymizeOrderAddressesCommandTest.php` (complément) : la purge d'une commande expédiée efface `tracking_number`.
- Après le lot : `doctrine:fixtures:load -n`, puis vérification dans Mailpit (`docker compose restart worker`).

---

## Lot 5 — Tableau de bord et CRUD éditoriaux (`admin-crud`)

### 5.1 Fichiers

| Fichier | Statut | Contenu |
|---|---|---|
| `src/Controller/Admin/DashboardController.php` | créé | 5.2 |
| `templates/admin/dashboard.html.twig` | créé | étend `@EasyAdmin/page/content.html.twig` ; compteurs avec liens vers les index filtrés |
| `src/Controller/Admin/InstrumentFamilyCrudController.php` | créé | 5.3 |
| `src/Controller/Admin/InstrumentCrudController.php` | créé | 5.3 |
| `src/Controller/Admin/MenuCrudController.php` | créé | 5.4 |
| `src/Controller/Admin/MenuItemCrudController.php` | créé | 5.4 |
| `templates/admin/field/texte_riche.html.twig` | créé | `{{ field.value\|sanitize_html('app.rich_text') }}` |
| `assets/admin.js` | créé | `trix-file-accept` → `preventDefault()` ; import de `assets/styles/admin.css` |
| `assets/styles/admin.css` | créé | masque `.trix-button-group--file-tools` |
| `importmap.php` | modifié | entrée `admin` (`entrypoint: true`) |
| `templates/base.html.twig` | modifié | lien « Administration » si `is_granted('ROLE_ADMIN')` |
| `tests/Functional/AuthentificationTest.php` | modifié | §0.4 |

### 5.2 Tableau de bord

- `#[AdminDashboard(routePath: '/admin', routeName: 'admin')]`, `#[IsGranted('ROLE_ADMIN')]`.
- `configureDashboard()` : titre « Instruments de musique — administration », `setLocales(['fr'])`.
- `configureAssets()` : `addAssetMapperEntry('admin')`.
- Menu :
  - « Contenu » : Familles, Instruments, Menus, Entrées de menu ;
  - « Boutique » : Produits, Commandes ;
  - « Livraison » : Zones et tarifs, Pays livrés ;
  - « Clients » : Utilisateurs ;
  - « Retour au site ».
- `index()` affiche trois compteurs : commandes `pending_payment`, commandes `paid` (« à expédier »), produits publiés épuisés.

### 5.3 Familles et instruments

Règles communes :

- `#[IsGranted('ROLE_ADMIN')]` et `#[AdminRoute]` de classe ;
- libellés français, tri `position ASC, name ASC` ;
- `addFormTheme('@VichUploader/Form/fields.html.twig')` ;
- `setSearchFields(['name', 'slug'])` ;
- `disable(Action::BATCH_DELETE)` ;
- action `DETAIL` sur l'index ;
- filtres `isPublished` (et `family` pour les instruments).

| Champ | Index | Détail | Création | Édition |
|---|---|---|---|---|
| `slug` | oui | oui | `SlugField::new('slug')->setTargetFieldName('name')->onlyWhenCreating()`, aide « Identifiant d'URL définitif » | **absent** |
| `name` | oui | oui | oui | oui |
| `family` (instrument) | oui | oui | `AssociationField` (autocomplétion) | oui |
| `presentation`, `history` | non | `TextEditorField` + gabarit `texte_riche` | `TextEditorField` | idem |
| image | `ImageField` (`/uploads/families` ou `/uploads/instruments`) | oui | `TextField::new('imageFile')->setFormType(VichImageType::class)` (`allow_delete: true`, `download_uri: false`) | idem |
| `position` | oui | oui | oui | oui |
| `isPublished` | bascule | oui | oui | oui |
| `createdAt`, `updatedAt` | non | oui | non | non |

### 5.4 Menus et entrées

- **`Menu`** :
  - champs : `slug` (même règle que ci-dessus), `name`, `family` (facultatif), `position`, `isPublished` ;
  - en détail : nombre d'entrées et lien vers l'index des entrées filtré sur ce menu ;
  - confirmation de suppression : « Les entrées de ce menu seront supprimées. »
- **`MenuItem`** (CRUD séparé) :
  - champs : `menu` (obligatoire), `label`, `targetFamily`, `targetInstrument` (autocomplétion), `url` (**`TextField`**, pas `UrlField`), `position`, `isPublished` ;
  - en index : colonne « Cible » ;
  - aide : « Renseignez exactement une cible : une famille, un instrument ou une URL (chemin interne « /… » ou adresse http(s)). » ;
  - la contrainte `Assert\Callback` existante s'affiche ; le `CHECK` SQL reste le filet ;
  - filtres `menu`, `isPublished` ; tri `menu, position`.

### 5.5 Vérification et tests du lot

```
docker compose exec php php bin/console debug:router | grep admin_
docker compose exec php php bin/console lint:container && docker compose exec php php bin/console lint:twig templates/
docker compose exec php vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec php php bin/phpunit tests/Functional/Admin tests/Functional/AuthentificationTest.php
```

Contrôle manuel : `http://localhost:8000/admin` avec `admin@example.test`, et ressources d'EasyAdmin servies (`assets:install`).

Tests (`tests/Functional/Admin/`, base `AdminWebTestCase` qui étend `CommandeWebTestCase`, avec `connecterAdmin()` et `urlAdmin(route, params)`) :

- `AccesAdminTest` : `/admin`, un index, et (aux lots 7 et 9) une action personnalisée. Anonyme → `/connexion` ; `ROLE_USER` → 403 ; admin → 200.
- `FamilleAdminTest`, `InstrumentAdminTest` :
  - création ;
  - formulaire d'édition sans `slug` ; `slug` forgé → ignoré (`allow_extra_fields` d'EasyAdmin), enregistrement réussi, slug inchangé ;
  - slug en double ou mal formé → erreur ;
  - `<script>` dans un texte riche → absent de la page publique et du détail de l'admin.
- `MenuAdminTest` : 0 ou 2 cibles → erreur, aucune ligne ; `javascript:` refusé ; `/familles/cordes` accepté.
- `SuppressionAdminTest` :
  - famille avec instruments → 303, message flash, toujours en base, pas de 409 ;
  - famille sans lien → supprimée ;
  - instrument visé par une entrée → bloqué ;
  - `batchDelete` absent.

---

## Lot 6 — CRUD produits (`admin-crud`)

`src/Controller/Admin/ProductCrudController.php` (créé) :

| Champ | Index | Détail | Création | Édition |
|---|---|---|---|---|
| `slug` | oui | oui | `SlugField` (`onlyWhenCreating`) | **absent** |
| `name` | oui | oui | oui | oui |
| `instrument` | oui | oui | autocomplétion, facultatif | idem |
| `description` | non | `TextEditorField` + `texte_riche` | `TextEditorField` | idem |
| `priceExclVatInCents` | `formatValue` → `money` | oui | `Field::new('priceExclVatInCents', 'Prix HT (€)')->setFormType(EuroCentsType::class)` | idem |
| prix TTC (`priceInclVatInCents`) | lecture, `money` | oui | non | non |
| `vatRateBasisPoints` | `ChoiceField` (`0 %`, `6 %`, `12 %`, `21 %` → 0 / 600 / 1200 / 2100) | oui | oui | oui |
| `stock` | oui | oui | `IntegerField` (stock initial, ≥ 0) | **absent** |
| image | `ImageField` `/uploads/products` | oui | `VichImageType` | idem |
| `isPublished` | bascule | oui | oui | oui |

- Filtres : `isPublished`, `instrument`, `stock` (`NumericFilter`).
- `disable(BATCH_DELETE)`. La suppression est contrôlée par `DeletionGuard` : un produit déjà commandé est refusé, avec le message « dépubliez-le ».
- Aide : « Modifier un prix ne change pas les commandes existantes. »

Tests (`tests/Functional/Admin/ProduitAdminTest.php`) :

- « 19,99 » → 1999 ; « 19,999 » et « abc » → erreur ;
- édition sans champ `stock` ; `stock` forgé → ignoré, stock inchangé ;
- édition du nom après une décrémentation SQL → stock non réécrit ;
- envoi d'une image depuis `fixtures/images/`, puis nettoyage du fichier créé ;
- suppression d'un produit commandé → bloquée ; d'un produit jamais commandé → supprimé.

---

## Lot 7 — Ajustement du stock (`dev-symfony`)

| Fichier | Statut | Contenu |
|---|---|---|
| `src/Controller/Admin/ProductCrudController.php` | modifié | action `adjustStock` |
| `src/Form/Admin/StockAdjustmentFormType.php` | créé | `expectedStock` (`HiddenType`), `newStock` (`IntegerType`) ; `csrf_token_id` = `'admin-stock-'.$slug` |
| `src/Form/Admin/StockAdjustmentData.php` | créé | DTO mutable : `?int $expectedStock` (`NotNull`, `PositiveOrZero`) ; `?int $newStock` (`NotNull`, `Range(0, 1000000)`) |
| `templates/admin/product/stock.html.twig` | créé | stock actuel, formulaire, rappel « si une vente a lieu entre-temps, l'ajustement sera refusé » |

```php
#[AdminRoute(path: '/{entityId}/stock', name: 'stock', options: ['methods' => ['GET', 'POST']])]
public function adjustStock(AdminContext $context, Request $request, StockAdjuster $adjuster): Response
```

Le GET pré-remplit `expectedStock = newStock = stock` affiché. Messages selon le résultat :

| Résultat | Message flash | Suite |
|---|---|---|
| `Adjusted` | `success` « Stock de « %s » : %d → %d. » | 303 vers le détail |
| `Unchanged` | `info` | 303 vers le détail |
| `StockChanged` | `warning` « Le stock a changé entre-temps (%d actuellement). Vérifiez et recommencez. » | nouveau rendu, avec `expectedStock` = valeur courante |
| `ProductGone` | `danger` | redirection vers l'index |

Tests (`StockAdminTest`) :

- passage de 5 à 8 → 8 en base ;
- `expectedStock` périmé → refus, pas d'écrasement ;
- valeur négative → erreur ;
- jeton invalide → aucune écriture ;
- `ROLE_USER` → 403 ; anonyme → `/connexion`.

---

## Lot 8 — Livraison : zones, tarifs, pays (`dev-symfony`)

### 8.1 Fichiers

| Fichier | Statut | Contenu |
|---|---|---|
| `src/Controller/Admin/ShippingZoneCrudController.php` | créé | 8.2 |
| `src/Form/Admin/ShippingRateFormType.php` | créé | `data_class: ShippingRate` ; `minItemsTotalExclVatInCents` (« À partir de (HT, €) », `EuroCentsType`) ; `priceExclVatInCents` (« Port HT (€), 0 = offert », `EuroCentsType`) |
| `src/Controller/Admin/ShippingZoneCountryCrudController.php` | créé | 8.3 |

### 8.2 Zones et tarifs

- Champs : `name`, `position`, nombre de pays (index ; lien vers les pays filtrés sur la zone), tarifs.
- Tarifs :
  - en index et en détail : liste triée « dès X € HT : Y € HT », montants par `money` ;
  - en formulaire : `CollectionField::new('rates')->setEntryType(ShippingRateFormType::class)->allowAdd()->allowDelete()->setEntryIsComplex()`, avec `by_reference: false` pour que `addRate()` et `removeRate()` soient appelés.
- Validation au niveau de la zone (existante) : `Assert\Valid`, `Count(min: 1)`, `validateRates()` (seuil 0 obligatoire, seuils uniques). Vérifier que les messages s'affichent sur la collection (`atPath('rates')`).
- Aide :
  - « Les commandes existantes ne changent pas. Un client en cours de commande verra le nouveau port et devra confirmer à nouveau. » ;
  - « Pour échanger deux seuils, faites-le en deux enregistrements. »
- `disable(BATCH_DELETE)`. La suppression d'une zone qui a des pays est bloquée par `DeletionGuard` ; ses tarifs partent en CASCADE.

### 8.3 Pays livrés

- Champs :
  - `countryCode` : `CountryField` (nom en français), **création seulement**. En index et en détail : code et nom ;
  - `zone` : `AssociationField`, obligatoire, **modifiable**. C'est ainsi qu'on déplace un pays d'une zone à l'autre.
- `UniqueEntity` (existant) : « Ce pays appartient déjà à une zone. »
- Suppression : libre, avec la confirmation « Ce pays ne sera plus livrable : les clients qui y résident ne pourront plus commander. »
- Filtre `zone` ; tri `zone, countryCode`.
- `disable(BATCH_DELETE)`.

### 8.4 Tests (`tests/Functional/Admin/LivraisonAdminTest.php`)

- Création d'une zone avec deux tarifs (« 0 » → 690 ; « 100 » → 0) → montants en centimes en base.
- Zone sans tarif au seuil 0, ou deux tarifs au même seuil → erreur, aucune écriture.
- Suppression d'un tarif par la collection → ligne supprimée (`orphanRemoval`) ; retrait du dernier tarif → erreur `Count(min: 1)`.
- Pays :
  - création `FR` sur une zone, puis création d'un second `FR` → erreur d'unicité ;
  - déplacement de `FR` vers une autre zone → `zone_id` modifié, `ShippingCostCalculator` renvoie le nouveau tarif ;
  - `countryCode` forgé à l'édition → ignoré, code inchangé.
- Suppression d'une zone avec des pays → bloquée ; sans pays → supprimée avec ses tarifs.
- Effet sur le checkout (sur le modèle de `CheckoutFonctionnelTest`) : récapitulatif affiché, puis tarif modifié par l'admin, puis confirmation → retour au récapitulatif, sans commande créée.

---

## Lot 9 — Commandes : lecture seule, expédition, annulation (`dev-symfony`)

### 9.1 Fichiers

| Fichier | Statut | Contenu |
|---|---|---|
| `src/Controller/Admin/OrderCrudController.php` | créé | 9.2 à 9.4 ; `use CsrfProtectedTrait` |
| `src/Form/Admin/ShipmentFormType.php` | créé | `carrier` (`EnumType` `Carrier`, libellés `label()`), `trackingNumber` (`TextType`) ; `csrf_token_id` = `'admin-expedition-'.$uuid` |
| `src/Form/Admin/ShipmentData.php` | créé | DTO mutable : `?Carrier $carrier` (`NotNull`) ; `?string $trackingNumber` (`NotBlank`, `Length(max: 64)`, `Regex` identique à `ShipmentDetails` après normalisation : normaliser dans le setter ou valider par `Callback` en construisant `ShipmentDetails`) |
| `templates/admin/order/detail.html.twig` | créé | étend `@EasyAdmin/crud/detail.html.twig` (9.5) |
| `templates/admin/order/ship.html.twig` | créé | récapitulatif (référence, adresse de livraison, lignes) et formulaire d'expédition |
| `templates/admin/action/post_csrf.html.twig` | créé | gabarit d'action POST avec jeton caché `_token` (`csrf_token(<préfixe> ~ action.name ~ '-' ~ entity.primaryKeyValue)`), `data-turbo="false"`, classes du bouton EasyAdmin. Réutilisé au lot 10 |

### 9.2 Configuration

- `disable(NEW, EDIT, DELETE, BATCH_DELETE)` ; `DETAIL` sur l'index.
- Actions en détail seulement :
  - « Expédier » : lien GET vers `ship`, `displayIf(canShip)` ;
  - « Annuler » : gabarit `post_csrf`, `displayIf(canCancel)`, `askConfirmation`.
- Tri `createdAt DESC`. Recherche sur `reference`, `user.email` et `user.lastName`. `createIndexQueryBuilder()` exclut `cart` et joint `user`.
- Filtres : `status` (`ChoiceFilter`, libellés), `createdAt`, `paidAt`, `shippedAt`, `user`.
- Champs (aucun en formulaire) :
  - `reference`, `user`, `status` (`label()`), `totalInclVatInCents` (`money`), `createdAt`, `paidAt`, `shippedAt` ;
  - en détail : paiement, expédition (`carrier.label`, `trackingNumber`), `addressesAnonymizedAt`.

### 9.3 Expédier (GET + POST)

```php
#[AdminRoute(path: '/{entityId}/expedier', name: 'expedier', options: ['methods' => ['GET', 'POST'], 'requirements' => ['entityId' => Requirement::UUID_V7]])]
```

- GET : si `!canShip()`, message `warning` et redirection vers le détail ; sinon, affichage du formulaire. Le GET n'écrit rien.
- POST valide :
  1. `ShipmentDetails::fromInput(...)` ;
  2. `AdminOrderTransitioner::ship()` ;
  3. `Applied` → `success` « Commande %s expédiée ; le client a été prévenu par email. » (ou « …; aucun email, compte anonymisé ») ;
  4. `NotAllowed` → `warning` avec le statut relu ;
  5. 303 vers le détail.
- Jeton invalide → formulaire invalide, aucune écriture.

### 9.4 Annuler (POST)

```php
#[AdminRoute(path: '/{entityId}/annuler', name: 'annuler', options: ['methods' => ['POST'], 'requirements' => ['entityId' => Requirement::UUID_V7]])]
```

- `denyUnlessCsrfValid($request, 'admin-commande-annuler-'.$id)` → 403 ;
- `cancel()` ;
- message flash (`Applied` ou `NotAllowed`) ;
- 303 vers le détail.

Un GET renvoie une 405.

### 9.5 Gabarit de détail

- Lignes snapshot : nom, quantité, PU HT, taux, HT / TVA / TTC. Lien vers le produit s'il existe, sinon « produit supprimé ».
- Totaux et `vatSummary()`.
- Adresses figées, ou « anonymisées le … ».
- Paiement : bandeau « simulé » si la passerelle vaut `fake`.
- Expédition : date, transporteur, numéro (ou « effacé (RGPD) »).

### 9.6 Tests (`CommandeAdminTest`)

- Index, filtre par statut, recherche par référence.
- Détail snapshot : l'ancien nom reste affiché après un renommage SQL du produit.
- Boutons : « Expédier » seulement sur `paid`, « Annuler » seulement sur `pending_payment`, jamais « Payer » ni « Rembourser ».
- Expédition :
  - GET du formulaire → 200 ;
  - POST avec `colissimo` et `" 6a 123 "` → `shipped`, numéro `6A123`, `shipped_at` renseigné, `assertQueuedEmailCount(1)`, objet de l'email avec la référence ;
  - numéro invalide ou vide → erreur, statut `paid` ;
  - GET sur une commande `pending_payment` → redirection et message ;
  - jeton invalide → aucune écriture.
- Annulation :
  - `pending_payment` → `cancelled` ;
  - `paid` avec un jeton valide → « impossible », statut inchangé ;
  - jeton absent, d'une autre commande ou d'une autre action → 403 ;
  - GET → 405.
- `ROLE_USER` → 403 sur toutes les routes ; anonyme → `/connexion`.
- `edit`, `new` et `delete` → refus (constater le code réel, 403 `ForbiddenActionException`), base inchangée.

---

## Lot 10 — Utilisateurs (`dev-symfony`)

- `src/Controller/Admin/UserCrudController.php` (créé) :
  - `disable(NEW, EDIT, DELETE, BATCH_DELETE)` ; `DETAIL` sur l'index ;
  - champs : `email`, `firstName`, `lastName`, profil (« Administrateur » ou « Client »), `createdAt`, `anonymizedAt`, nombre de commandes avec un lien vers les commandes filtrées. **Jamais `password`** ;
  - recherche sur l'email, le prénom et le nom ; filtres « administrateurs » et « anonymisés » ;
  - actions POST + CSRF (`post_csrf`, jetons `admin-utilisateur-<action>-<uuid>`), qui revérifient les conditions côté serveur :

    | Action | Affichée si | Traitement |
    |---|---|---|
    | « Promouvoir administrateur » | non admin, non anonymisé | `AdminRoleManager::grant()` |
    | « Retirer le rôle administrateur » | admin, et pas l'utilisateur connecté | `AdminRoleManager::revoke($cible, $admin)` |
    | « Anonymiser le compte » | ni anonymisé, ni admin, ni soi-même ; `askConfirmation` « irréversible ; les commandes non payées seront annulées » | `AccountAnonymizer::anonymize()` |

  - message flash par résultat, puis 303 vers le détail.
- Tests (`UtilisateurAdminTest`) :
  - le hachage du mot de passe (`$2y$` ou `$argon`) n'apparaît dans aucune réponse ;
  - `edit`, `new` et `delete` refusés ;
  - promotion → le compte accède à `/admin` ;
  - retrait sur soi-même → refusé ;
  - retrait d'un autre administrateur → effectué ; à sa requête suivante, il n'accède plus à `/admin` (constater : redirection ou 403) ;
  - `LastAdmin` (par le service) ;
  - anonymisation d'un client avec une commande `pending_payment` → compte anonymisé, commande `cancelled`, adresses anonymisées ;
  - anonymisation d'un admin, ou de soi-même par un POST forgé → refusée ;
  - CSRF absent → 403.

---

## Lot 11 — Tests complémentaires et architecture (`testeur`)

- Relecture des tests livrés aux lots 1 à 10.
- `tests/Unit/Architecture/` :
  - `OrderTransition::Ship` n'apparaît dans `src/` que dans `Admin/AdminOrderTransitioner.php` ;
  - `OrderTransition::Pay` n'apparaît toujours que dans `Payment/PaymentResultHandler.php` ;
  - `OrderTransition::Refund` n'apparaît pas dans `src/Controller/Admin` ni dans `src/Admin` ;
  - `->recordShipment(` n'apparaît que dans `EventSubscriber/OrderShipmentRecorder.php` ;
  - `->setStockLevel(` n'apparaît que dans `Inventory/StockAdjuster.php` ;
  - `->setStock(` et `->setStatus(` sont absents de `src/Controller/Admin` ;
  - aucun `MoneyField` ni `MoneyType` dans `src/` ; aucun `#[IsCsrfTokenValid]` ;
  - chaque classe de `src/Controller/Admin` porte `#[IsGranted('ROLE_ADMIN')]` (par réflexion) ;
  - `->setRoles(` n'apparaît que dans `Security/AdminRoleManager.php`, `Service/UserRegistrar.php` et `Entity/User.php` ;
  - les expéditeurs d'email sont `OrderConfirmationMailer` et `OrderShippedMailer` seulement.
- Optionnel (groupe `concurrence`) : ajustement de stock pendant qu'un paiement tient le `FOR UPDATE` → `StockChanged`.
- Exécutions ciblées, une à la fois : `tests/Unit`, `tests/Integration/Admin`, `tests/Functional/Admin`.

## Lot 12 — Audit de sécurité (`auditeur-securite`)

- Aucune route `/admin/*` accessible sans `ROLE_ADMIN`, y compris les actions personnalisées et l'autocomplétion des `AssociationField`.
- CSRF sur toutes les écritures ; aucune écriture en GET.
- Champs forgés sans effet : statut, paiement, expédition, stock, slugs, code pays, mot de passe, rôles.
- XSS :
  - textes riches ;
  - libellés et URL de menu ;
  - numéro de suivi (validé par une expression régulière, échappé dans les emails et les pages) ;
  - futur lien de suivi : jamais d'URL saisie, toujours construite par l'enum.
- Images : types MIME, pas de SVG, taille maximale.
- Données personnelles :
  - hachage du mot de passe absent ;
  - journaux sans email ;
  - contexte de l'email d'expédition minimal ;
  - numéro de suivi effacé par la purge ;
  - aggravation du point B3 (emails sérialisés).
- Points ouverts à rappeler : `trusted_hosts` / `trusted_proxies` ; recommandation 2FA et filtrage IP de `/admin`.

## Lot 13 — Vérification (`verificateur`)

```
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/
docker compose exec php php bin/console debug:router | grep admin_
docker compose exec php php bin/console workflow:dump order_process
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console doctrine:schema:validate
docker compose exec php php bin/console doctrine:fixtures:load -n
docker compose exec php vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec php vendor/bin/php-cs-fixer fix --dry-run --diff
docker compose exec php php bin/phpunit
```

Contrôles de revue :

- aucun `->setStatus(` hors déclaration ;
- aucun `float`, `MoneyField` ni `|raw` ;
- aucun `#[IsCsrfTokenValid]` ;
- aucun `WorkflowInterface::apply()` hors `OrderWorkflow` ;
- aucune entité dans un contexte de `TemplatedEmail` ;
- une seule migration ajoutée (lot 2).

## Lot 14 — Documentation (`redacteur-docs`)

- `docs/admin/back-office.md` (créé) :
  - accès, et premier administrateur par `app:utilisateur:role-admin` ;
  - slug et code pays définitifs ;
  - stock par ajustement ;
  - dépublier plutôt que supprimer ;
  - zones et tarifs : effets, échange de seuils en deux fois ;
  - expédition : transporteur, numéro, email ;
  - transitions possibles.
- `docs/architecture/database-schema.md` :
  - §3.7 `orders` : `carrier`, `tracking_number`, `shipped_at` ;
  - §4 : trois `CHECK`.
- La session principale met à jour CLAUDE.md §1 et §4.2 bis (dashboard créé ; `AdminOrderTransitioner`, `StockAdjuster`, `AdminRoleManager`, `DeletionGuard`, `EuroCentsType`, `OrderShipmentRecorder`, `OrderShippedMailer`) et PLAN.md. Ce n'est pas le rôle d'un sous-agent.

---

## Alternatives écartées (résumé ; détail dans l'ADR 0005)

- **`status` modifiable, ou transitions en GET, ou `renderAsForm()` sans jeton** : contournement du workflow, ou absence de CSRF.
- **Champ `stock` modifiable** : mise à jour perdue (I6).
- **Ajustement par différence** : ne couvre pas l'inventaire physique.
- **`#[ORM\Version]`** : migration, et les `UPDATE` DBAL du paiement ne l'incrémentent pas.
- **`MoneyField` / `MoneyType`** : passage par un `float`.
- **Page 409 d'EasyAdmin sur une suppression RESTRICT** : page d'erreur brute, et EntityManager fermé.
- **Entrées de menu en `CollectionField`** : validation `Callback` mal rattachée.
- **Pays en `CollectionField` dans la zone** : clé primaire ISO non modifiable, et insertion exécutée avant la suppression.
- **Tarifs en CRUD séparé** : `validateRates()` (seuil 0, unicité) ne s'appliquerait pas à la modification d'un tarif isolé.
- **Entité `Shipment`, transporteur en texte libre, email envoyé par le contrôleur** : voir l'ADR 0005, point 14.
- **CRUD `Address`** : minimisation des données.
- **Édition libre des rôles** : chaînes arbitraires, et retrait de son propre accès.

## Réponses de l'humain (2026-12-06)

1. `refund` : **non** (avec Stripe). L'admin propose `ship` et `cancel`.
2. Promouvoir et rétrograder `ROLE_ADMIN` dans l'admin : **oui**, avec garde-fous ; la commande console est maintenue.
3. Produit déjà commandé : suppression **refusée** (dépublier) ; possible s'il n'a jamais été commandé.
4. Anonymisation d'un client par l'admin : **oui**, refusée pour un administrateur et pour soi-même.
5. CRUD zones, pays et tarifs : **oui, à l'étape 11** (lot 8).
6. Expédition : **numéro de suivi et email au client** (lots 1, 2, 4 et 9).
7. Nom et email d'un client : **lecture seule**.

Question ouverte, non bloquante : liste des transporteurs et URL de suivi (ADR 0005). Le plan applique la proposition : 7 transporteurs, sans lien de suivi.
