# Plan — Étape 9 : commande et workflow `order_process`

- **Décisions :** [ADR 0003](../decisions/0003-commande-workflow-checkout-rgpd.md) (et ADR 0001, 0002)
- **Enchaînement :** `dev-symfony` (lots 1 à 6) → `testeur` (lot 7) → `verificateur`. **Pas de lot `migrations`** : aucun changement de schéma (voir §0.3).
- **Hors périmètre :** décrémentation du stock, email de confirmation, `PaymentGatewayInterface`, `FakePaymentController`, `paymentReference` (étape 10) ; CRUD EasyAdmin des commandes (étape 11) ; planification cron / Scheduler de la purge RGPD.

## 0. Invariants et règles transverses

### 0.1 Invariants à préserver

- Montants en centimes `int`. TVA uniquement via `App\Pricing\Vat`, déjà appelée par `OrderItem` et `Order::applyShipping()` : **aucun nouveau calcul de TVA**.
- `Order` et `User` en UUIDv7 ; `Address` en UUIDv7. Routes en `requirements: ['id' => Requirement::UUID_V7]`.
- `OrderItem` reste un snapshot. Les vues de commande lisent `productName`, `productImage` et les montants figés, **jamais** `item.product`.
- **Jamais `setStatus()`.** Les états changent uniquement par `App\Order\OrderWorkflow`, qui exige une transaction.
- Ordre de construction imposé par `Order` : lignes, puis port, puis `checkout`.
- Contrôleurs maigres : aucune requête Doctrine ni logique métier dans les contrôleurs.
- PHPStan niveau 8 sans baseline et php-cs-fixer (hook) :
  - `declare(strict_types=1);` partout ;
  - collections et tableaux typés en PHPDoc (`list<CartLine>`, `Collection<int, Order>`) ;
  - `$event->getSubject()` vérifié par `instanceof Order` avant usage ;
  - `getUser()` des contrôleurs remplacé par `#[CurrentUser] User $user`.

### 0.2 Événements du workflow (référence)

| Événement | Écouteur | Étape |
|---|---|---|
| `workflow.order_process.guard.checkout` | `OrderWorkflowGuardSubscriber` (bloque si `!isReadyForCheckout()`) | 9 |
| `workflow.order_process.guard.pay` | `OrderWorkflowGuardSubscriber` (bloque si `getAddressesAnonymizedAt() !== null` : commande purgée, voir lot 5) | 9 |
| `workflow.order_process.enter.pending_payment` | `OrderReferenceSubscriber` (numéro `CMD-AAAA-NNNNNN`) | 9 |
| `workflow.order_process.completed.pay` | stock (UPDATE conditionnel) + email (via Messenger `async` doctrine, donc transactionnel) | **10** |
| `workflow.order_process.completed.cancel` / `.refund` | rien à l'étape 9 (restitution de stock éventuelle : étape 10+, seulement pour `refund` après `pay`) | — |

### 0.3 Schéma

Aucune migration. Vérification de non-dérive après le lot 6 : `docker compose exec php php bin/console doctrine:schema:validate`, qui doit rester « in sync », les `CHECK` écrits à la main n'étant pas introspectés.

---

## Lot 1 — Workflow et service de transition (`dev-symfony`)

### 1.1 `config/packages/workflow.yaml` (remplace `workflows: null`)

```yaml
framework:
    workflows:
        order_process:
            type: state_machine
            audit_trail:
                enabled: true
            marking_store:
                type: method
                property: status
            supports:
                - App\Entity\Order
            initial_marking: !php/enum App\Enum\OrderStatus::Cart
            places: 'App\Enum\OrderStatus::*'
            transitions:
                checkout:
                    from: !php/enum App\Enum\OrderStatus::Cart
                    to: !php/enum App\Enum\OrderStatus::PendingPayment
                pay:
                    from: !php/enum App\Enum\OrderStatus::PendingPayment
                    to: !php/enum App\Enum\OrderStatus::Paid
                ship:
                    from: !php/enum App\Enum\OrderStatus::Paid
                    to: !php/enum App\Enum\OrderStatus::Shipped
                cancel:
                    from:
                        - !php/enum App\Enum\OrderStatus::Cart
                        - !php/enum App\Enum\OrderStatus::PendingPayment
                    to: !php/enum App\Enum\OrderStatus::Cancelled
                refund:
                    from:
                        - !php/enum App\Enum\OrderStatus::Paid
                        - !php/enum App\Enum\OrderStatus::Shipped
                    to: !php/enum App\Enum\OrderStatus::Refunded
```

- Repli si `places: 'FQCN::*'` ou `!php/enum` posent problème : écrire les valeurs en chaînes (`cart`, `pending_payment`…). Le test 7.2 garantit alors la concordance avec `OrderStatus`.
- Vérifications :
  - `bin/console lint:yaml config/` ;
  - `lint:container` ;
  - `workflow:dump order_process` (graphe attendu : 6 places, 5 transitions, 7 arcs) ;
  - `debug:autowiring Workflow`, pour confirmer le nom d'injection.

### 1.2 `src/Order/OrderTransition.php` (créé)

`enum OrderTransition: string` avec `Checkout = 'checkout'`, `Pay = 'pay'`, `Ship = 'ship'`, `Cancel = 'cancel'` et `Refund = 'refund'`. Méthode `label(): string` en français (« Valider la commande », « Payer », « Expédier », « Annuler », « Rembourser »), qui servira à l'étape 11.

### 1.3 `src/Order/OrderWorkflow.php` (créé)

```php
final class OrderWorkflow
{
    public function __construct(
        #[Target('order_process')] private readonly WorkflowInterface $orderProcess,
        private readonly EntityManagerInterface $entityManager,
    ) {}

    public function can(Order $order, OrderTransition $transition): bool;

    /**
     * Applique la transition dans la transaction EN COURS (aucun flush) : les écouteurs écrivent dans la même transaction.
     * @param array<string, mixed> $context
     * @throws \LogicException hors transaction
     * @throws NotEnabledTransitionException transition interdite depuis l'état courant ou garde bloquante
     */
    public function apply(Order $order, OrderTransition $transition, array $context = []): void;

    /**
     * Ouvre une transaction, applique la transition, flush et commit (wrapInTransaction).
     * @param array<string, mixed> $context
     */
    public function transition(Order $order, OrderTransition $transition, array $context = []): void;

    /** @return list<OrderTransition> transitions possibles depuis l'état courant (pour l'admin, étape 11) */
    public function enabledTransitions(Order $order): array;
}
```

Si `#[Target('order_process')]` n'est pas résolu, utiliser l'argument nommé `WorkflowInterface $orderProcessStateMachine`.

### 1.4 `src/EventSubscriber/OrderWorkflowGuardSubscriber.php` (créé)

- `EventSubscriberInterface` sur `workflow.order_process.guard.checkout` et `workflow.order_process.guard.pay`.
- `checkout` : si le sujet est une `Order` et que `!isReadyForCheckout()` : `$event->setBlocked(true, 'La commande doit contenir au moins une ligne et des frais de port.')`.
- `pay` : si `null !== $order->getAddressesAnonymizedAt()` : `$event->setBlocked(true, 'Les adresses de cette commande ont été anonymisées : elle ne peut plus être payée.')`. C'est un filet de sécurité : la purge des commandes impayées les annule d'abord (lot 5).

### 1.5 `src/EventSubscriber/OrderReferenceSubscriber.php` (créé)

- `EventSubscriberInterface` sur `workflow.order_process.enter.pending_payment`.
- `$order->assignReference($this->generator->next($this->clock->now()))`. Le générateur lève une exception hors transaction, ce qui sert de double contrôle avec `OrderWorkflow::apply()`.
- Injection : `OrderReferenceGenerator`, `Psr\Clock\ClockInterface`.

### 1.6 `src/Entity/Order.php` (modifié, minime)

Aucun changement de mapping. Mettre à jour le commentaire de `setStatus()` : « … passent par `App\Order\OrderWorkflow` ». Rien d'autre.

---

## Lot 2 — Carnet d'adresses et `AddressVoter` (`dev-symfony`)

### 2.1 Fichiers

| Fichier | Statut | Contenu |
|---|---|---|
| `src/Dto/AddressData.php` | créé | DTO **mutable** (composant Form, comme `RegistrationData`) : `label`, `firstName`, `lastName`, `company`, `line1`, `line2`, `postalCode`, `city`, `countryCode`, `phone`, mêmes contraintes que `Address` ; `static fromAddress(Address): self` |
| `src/Form/AddressFormType.php` | créé | `CountryType` pour `countryCode` (`preferred_choices: ['BE', 'FR', 'LU', 'NL', 'DE']`), libellés en français, `data_class: AddressData` |
| `src/Address/AddressBook.php` | créé | `create(User, AddressData): Address` (lève `AddressBookFullException` au-delà de 10) ; `update(Address, AddressData): void` ; `delete(Address): void` ; chacune `flush()` |
| `src/Address/AddressBookFullException.php` | créé | message « Vous ne pouvez pas enregistrer plus de 10 adresses. » |
| `src/Repository/AddressRepository.php` | modifié | `findOneOwnedBy(Uuid\|string $id, User $user): ?Address` ; `findByUser(User): list<Address>` (tri `createdAt` ASC) ; `countByUser(User): int` |
| `src/Security/Voter/AddressVoter.php` | créé | constante `MANAGE = 'ADDRESS_MANAGE'`, sujet `Address`, accordé si `$address->getUser() === $token->getUser()` (comparer les UUID par `equals()`) |
| `src/Shipping/ShippingCostCalculator.php` | modifié | ajout `isDeliverable(string $countryCode): bool` (zone et tarif au seuil 0 présents) |
| `src/Controller/AccountAddressController.php` | créé | voir 2.2 |
| `templates/account/addresses/index.html.twig`, `form.html.twig` | créés | liste (libellé, adresse, mention « hors zone de livraison » via `isDeliverable`) ; formulaire commun création / modification |
| `templates/account/index.html.twig` | modifié | liens « Mes adresses », « Mes commandes », « Supprimer mon compte » |

### 2.2 Routes (`#[IsGranted('ROLE_USER')]` sur la classe ; `^/compte` déjà en `access_control`)

| Méthode | Chemin | Nom | Détail |
|---|---|---|---|
| GET | `/compte/adresses` | `app_account_addresses` | liste |
| GET, POST | `/compte/adresses/nouvelle` | `app_account_address_new` | `?retour=commande` accepté (liste fermée : seule la valeur `commande` redirige vers `app_checkout`, toute autre est ignorée) ; carnet plein → flash d'erreur, redirection liste |
| GET, POST | `/compte/adresses/{id}/modifier` | `app_account_address_edit` | `#[MapEntity] Address $address` + `#[IsGranted(AddressVoter::MANAGE, 'address', statusCode: 404)]` |
| POST | `/compte/adresses/{id}/supprimer` | `app_account_address_delete` | idem + `#[IsCsrfTokenValid(new Expression('"adresse-supprimer-" ~ args["address"].getId()'), tokenKey: '_token')]` ; la suppression n'affecte aucune commande (snapshots) |

---

## Lot 3 — Passage de commande (`dev-symfony`)

### 3.1 Fichiers

| Fichier | Statut | Rôle |
|---|---|---|
| `src/Dto/CheckoutAddressesQuery.php` | créé | `final readonly class` : `string $shipping` (`NotBlank`, `Uuid(versions: [Uuid::V7_MONOTONIC])`), `?string $billing = null` (même `Uuid`) |
| `src/Dto/PlaceOrderPayload.php` | créé | `final readonly class` : `string $shipping`, `?string $billing`, `int $expectedTotalInclVatInCents` (`Positive`) |
| `src/Order/OrderBuilder.php` | créé | construction en mémoire (3.2) |
| `src/Order/CheckoutHandler.php` | créé | aperçu et confirmation (3.3) |
| `src/Order/CheckoutPreview.php` | créé | `final readonly class` : `Order $order` (non persistée), `Address $shipping`, `Address $billing` |
| `src/Order/Exception/CheckoutException.php` | créé | `abstract class … extends \RuntimeException` ; `getUserMessages(): list<string>` |
| `src/Order/Exception/EmptyCartException.php` | créé | « Votre panier est vide. » |
| `src/Order/Exception/CartChangedException.php` | créé | porte les messages `CartService::getAdjustments()` |
| `src/Order/Exception/PriceChangedException.php` | créé | « Le montant de votre commande a changé : vérifiez le récapitulatif. » |
| `src/Order/Exception/AddressNotFoundException.php` | créé | adresse absente ou d'un autre client, convertie en 404 par le contrôleur |
| `src/Controller/CheckoutController.php` | créé | 3.4 |
| `templates/checkout/addresses.html.twig` | créé | formulaire **GET** vers `app_checkout_review` : radios livraison (adresses hors zone désactivées, avec mention), radios facturation (option « identique à la livraison », cochée par défaut, envoie `billing` vide) ; lien « Ajouter une adresse » (`?retour=commande`) |
| `templates/checkout/review.html.twig` | créé | lignes (snapshot), adresses, sous-totaux, port HT / TVA, totaux HT / TVA / TTC (filtre `money`), formulaire **POST** caché (`shipping`, `billing`, `expectedTotalInclVatInCents`, `_token` = `csrf_token('commande-confirmer')`), bouton « Confirmer la commande » |
| `templates/components/CartLive.html.twig` | modifié | lien « Passer commande » vers `app_checkout` si le panier n'est pas vide |
| `config/packages/security.yaml` | modifié | `access_control` : ajouter `- { path: ^/commande, roles: ROLE_USER }` |

### 3.2 `App\Order\OrderBuilder`

```php
final class OrderBuilder
{
    public function __construct(private readonly ShippingCostCalculator $shipping) {}

    /**
     * Commande NON persistée au statut « cart » : lignes copiées depuis le panier, puis port appliqué.
     * @param list<CartLine> $lines
     * @throws EmptyCartException
     * @throws UndeliverableCountryException
     */
    public function build(User $user, Address $shipping, Address $billing, array $lines): Order;
}
```

1. `new Order($user, AddressSnapshot::fromAddress($shipping), AddressSnapshot::fromAddress($billing))`.
2. Pour chaque ligne : `OrderItem::fromProduct($order, $line->product, $line->quantity)`.
3. `$order->applyShipping($this->shipping->priceExclVatFor($shipping->getCountryCode(), $itemsTotalExclVat))`, avec `$itemsTotalExclVat` = somme des `lineTotalExclVatInCents`.

Rappel : le TTC des lignes est identique à celui du panier, car `CartLine` et `OrderItem` font le même calcul.

### 3.3 `App\Order\CheckoutHandler`

```php
final class CheckoutHandler
{
    public function __construct(
        private readonly CartService $cart,
        private readonly AddressRepository $addresses,
        private readonly OrderBuilder $builder,
        private readonly OrderWorkflow $workflow,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
    ) {}

    /** @return list<Address> adresses du client (pour la page de choix) */
    public function addressesFor(User $user): array;

    /** @throws CheckoutException|AddressNotFoundException|UndeliverableCountryException */
    public function preview(User $user, string $shippingId, ?string $billingId): CheckoutPreview;

    /** @throws CheckoutException|AddressNotFoundException|UndeliverableCountryException */
    public function placeOrder(User $user, PlaceOrderPayload $payload): Order;
}
```

`placeOrder()` : **toutes les erreurs métier sont levées avant d'ouvrir la transaction**. Doctrine ORM 3 ferme l'`EntityManager` sur toute exception levée dans `wrapInTransaction()`.

1. `$lines = $cart->getLines()`. Si `getAdjustments()` n'est pas vide : `CartChangedException` (le panier vient d'être corrigé en session). Si `$lines === []` : `EmptyCartException`. C'est **le contrôle de stock** (ADR 0003 §6).
2. Résolution des adresses par `findOneOwnedBy($id, $user)` (facturation = livraison si `billing` est vide). Absente : `AddressNotFoundException`.
3. `$order = $builder->build(...)` ; si `getTotalInclVatInCents() !== $payload->expectedTotalInclVatInCents` : `PriceChangedException`.
4. `$validator->validate($order)` ; si une violation : `\LogicException` (filet de sécurité, ne doit jamais arriver).
5. `$entityManager->wrapInTransaction(function () use ($order): void { $this->entityManager->persist($order); $this->workflow->apply($order, OrderTransition::Checkout); })`. `wrapInTransaction` flush puis commit ; le numéro est attribué dans la transaction.
6. Après le commit seulement : `$cart->clear()`.
7. Retourne `$order`.

`preview()` reprend les étapes 1 à 3, sans contrôle du total ni persistance. Les ajustements du panier lèvent aussi `CartChangedException`.

### 3.4 `App\Controller\CheckoutController` (`#[IsGranted('ROLE_USER')]`)

| Méthode | Chemin | Nom | Comportement |
|---|---|---|---|
| GET | `/commande` | `app_checkout` | panier vide → redirection `app_cart` (flash) ; carnet vide → redirection `app_account_address_new?retour=commande` (flash « Ajoutez une adresse de livraison ») ; sinon page de choix |
| GET | `/commande/recapitulatif` | `app_checkout_review` | `#[MapQueryString] CheckoutAddressesQuery $query` → `preview()` ; `CheckoutException` → flash(s) + redirection `app_cart` ; `UndeliverableCountryException` → flash + redirection `app_checkout` ; `AddressNotFoundException` → `createNotFoundException()` |
| POST | `/commande/confirmer` | `app_checkout_place` | `#[IsCsrfTokenValid('commande-confirmer', tokenKey: '_token')]`, `#[MapRequestPayload] PlaceOrderPayload $payload` → `placeOrder()` ; succès → flash « Commande CMD-… enregistrée, en attente de paiement. » + redirection `app_account_order_show` (**étape 10 : redirection vers la page de paiement**) ; `PriceChangedException` → flash + redirection `app_checkout_review` avec les mêmes adresses ; autres `CheckoutException` → `app_cart` ; `UndeliverableCountryException` → `app_checkout` ; `AddressNotFoundException` → 404 |

`#[MapRequestPayload]` sur un formulaire `application/x-www-form-urlencoded` : la conversion de la chaîne en `int` est assurée par le format `csv` interne. `_token` est ignoré par le dénormaliseur.

---

## Lot 4 — Mes commandes, annulation par le client et `OrderVoter` (`dev-symfony`)

Décision de l'humain (2026-12-05) : le client peut annuler lui-même une commande `pending_payment`.

| Fichier | Statut | Contenu |
|---|---|---|
| `src/Security/Voter/OrderVoter.php` | créé | `VIEW = 'ORDER_VIEW'` : propriétaire (UUID `equals`) ou `ROLE_ADMIN` (via `AccessDecisionManagerInterface`) ; `CANCEL = 'ORDER_CANCEL'` : **propriétaire seulement** (l'annulation par un admin passera par EasyAdmin, étape 11). Le voter ne regarde **pas** le statut : la possibilité de la transition est vérifiée sous verrou par le service, pour un message propre plutôt qu'une 404 |
| `src/Order/CustomerOrderCanceller.php` | créé | `cancel(Order $order): CancellationResult`, dans `wrapInTransaction` : `$em->refresh($order, LockMode::PESSIMISTIC_WRITE)` (verrou de ligne contre un `pay` concurrent, étape 10), puis : statut `Cancelled` → `AlreadyCancelled` ; `!$workflow->can($order, Cancel)` → `NotCancellable` ; sinon `$workflow->apply($order, Cancel)` → `Cancelled`. **Aucune exception levée dans la transaction** pour les cas attendus (sinon Doctrine fermerait l'EntityManager) : la closure renvoie le résultat |
| `src/Order/CancellationResult.php` | créé | `enum CancellationResult` : `Cancelled`, `AlreadyCancelled`, `NotCancellable` |
| `src/Repository/OrderRepository.php` | modifié | `findPlacedByUser(User): list<Order>` (`status <> cart`, tri `createdAt DESC`) ; `findOneWithDetails(Uuid\|string $id): ?Order` (fetch join `items`, `shippingVatShares`) ; `findByUserForUpdate(User): list<Order>` (`LockMode::PESSIMISTIC_WRITE`, pour le lot 5) |
| `src/Controller/AccountOrderController.php` | créé | GET `/compte/commandes` (`app_account_orders`) ; GET `/compte/commandes/{id}` (`app_account_order_show`, `Requirement::UUID_V7`, `#[MapEntity(expr: 'repository.findOneWithDetails(id)')]`, `#[IsGranted(OrderVoter::VIEW, 'order', statusCode: 404)]`) ; **POST** `/compte/commandes/{id}/annuler` (`app_account_order_cancel`, `Requirement::UUID_V7`, `#[MapEntity]`, `#[IsGranted(OrderVoter::CANCEL, 'order', statusCode: 404)]`, `#[IsCsrfTokenValid(new Expression('"commande-annuler-" ~ args["order"].getId()'), tokenKey: '_token')]`) → `CustomerOrderCanceller::cancel()` → flash selon le résultat (`Cancelled` : succès « Commande CMD-… annulée. » ; `AlreadyCancelled` : info « Cette commande est déjà annulée. » ; `NotCancellable` : erreur « Cette commande ne peut plus être annulée. ») → redirection `app_account_order_show` dans tous les cas |
| `templates/account/orders/_cancel_form.html.twig` | créé | formulaire POST (bouton « Annuler la commande », jeton `csrf_token('commande-annuler-' ~ order.id)`, confirmation par l'attribut `data-turbo-confirm`, sans JavaScript écrit à la main), affiché seulement si `workflow_can(order, 'cancel')` **et** statut `pending_payment` (le statut `cart` n'est jamais persisté) |
| `templates/account/orders/index.html.twig` | créé | référence, date, statut (`status.label`), TTC ; inclut `_cancel_form` sur les lignes `pending_payment` |
| `templates/account/orders/show.html.twig` | créé | référence, statut, adresses (snapshots ; si `addressesAnonymizedAt` : mention « adresses anonymisées »), lignes snapshot (image `productImage` via Liip si non nulle), port, totaux, récapitulatif TVA par taux (lignes + `shippingVatShares`, sommés dans un petit service ou une méthode `Order::vatSummary(): array<int, array{base: int, vat: int}>` **calculée par sommes, sans `Vat`**) ; inclut `_cancel_form` |

---

## Lot 5 — RGPD (`dev-symfony`)

### 5.1 Fichiers

| Fichier | Statut | Contenu |
|---|---|---|
| `src/Gdpr/AccountAnonymizer.php` | créé | 5.2 |
| `config/services.yaml` | modifié | nouveau paramètre `app.gdpr.unpaid_order_retention_months: 12`, à côté de `app.gdpr.order_retention_years`, avec un commentaire : « Délai avant anonymisation des adresses des commandes jamais payées (pending_payment, cancelled), en mois depuis leur création ; les commandes pending_payment concernées sont d'abord annulées. » |
| `src/Gdpr/RetentionPolicy.php` | créé | classe pure, deux méthodes statiques (ou service sans dépendance), résultat converti par `setTimezone(new \DateTimeZone(date_default_timezone_get()))` (fuseau des colonnes `created_at`) : `paidOrdersCutoff(\DateTimeImmutable $now, int $years): \DateTimeImmutable` = 1er janvier (année de `$now` à `Europe/Brussels` − `$years`) 00:00 `Europe/Brussels` ; `unpaidOrdersCutoff(\DateTimeImmutable $now, int $months): \DateTimeImmutable` = `$now` (à `Europe/Brussels`) − `P{$months}M`. `$years < 1` ou `$months < 1` → `\InvalidArgumentException` (un délai nul purgerait des commandes en cours) |
| `src/Gdpr/OrderAddressPurger.php` | créé | `countEligible(\DateTimeImmutable $paidCutoff, \DateTimeImmutable $unpaidCutoff): array{unpaid: int, all: int}` ; `purgeUnpaid(\DateTimeImmutable $cutoff, int $batchSize = 100): int` ; `purgeAll(\DateTimeImmutable $cutoff, int $batchSize = 100): int` (5.3) |
| `src/Repository/OrderRepository.php` | modifié | `findUnpaidPurgeBatchForUpdate(\DateTimeImmutable $cutoff, int $limit): list<Order>` (`status IN (pending_payment, cancelled)`, `PESSIMISTIC_WRITE`) ; `findAllPurgeBatch(\DateTimeImmutable $cutoff, int $limit): list<Order>` ; `countUnpaidPurgeEligible(…)` ; `countAllPurgeEligible(…)` ; critère commun : `addressesAnonymizedAt IS NULL AND createdAt < :cutoff`, tri `createdAt` |
| `src/Command/AnonymizeOrderAddressesCommand.php` | créé | `#[AsCommand('app:rgpd:anonymiser-adresses-commandes', 'Anonymise les adresses des commandes au-delà des délais de conservation')]` ; options `--dry-run` (affiche les deux nombres seulement) et `--batch-size=100` ; injecte `ClockInterface`, `#[Autowire(param: 'app.gdpr.order_retention_years')] int $retentionYears`, `#[Autowire(param: 'app.gdpr.unpaid_order_retention_months')] int $unpaidRetentionMonths`, `OrderAddressPurger` ; exécute **d'abord** `purgeUnpaid()`, **puis** `purgeAll()` ; affiche les deux dates limites et les nombres traités ; délai invalide → `Command::INVALID` ; sinon `Command::SUCCESS` |
| `src/Form/AccountDeletionFormType.php` | créé | `currentPassword` (`PasswordType`, `mapped: false`, contrainte `UserPassword`), `confirm` (`CheckboxType`, `IsTrue`) |
| `src/Controller/AccountDeletionController.php` | créé | GET, POST `/compte/supprimer` (`app_account_delete`) : `ROLE_ADMIN` → flash + redirection `app_account` ; formulaire valide → `anonymize($user)` → `Security::logout(false)` → rendu `account/deleted.html.twig` (pas de flash : la session est invalidée) |
| `templates/account/delete.html.twig`, `templates/account/deleted.html.twig` | créés | explication (commandes payées conservées pour obligation légale, adresses anonymisées à terme) |

### 5.2 `AccountAnonymizer::anonymize(User $user): void`

Dans `wrapInTransaction` :

1. `$orders = $orderRepository->findByUserForUpdate($user)` (verrou de ligne contre un `pay` concurrent).
2. Pour chaque commande :
   - `$workflow->can($order, Cancel)` → `$workflow->apply($order, Cancel)` puis `anonymizeAddresses($now)` ;
   - sinon, statut `Cancelled` → `anonymizeAddresses($now)` ;
   - sinon (`paid`, `shipped`, `refunded`) → rien.
3. Appel de `$user->anonymize(...)` :
   - email : `sprintf('anonyme-%s@anonyme.invalid', bin2hex($user->getId()->toBinary()))` ;
   - mot de passe : `'!'.bin2hex(random_bytes(32))` ;
   - date : `$clock->now()`.
4. Le flush est fait par `wrapInTransaction`. `orphanRemoval` supprime le carnet.

Lève `\LogicException` si le compte est déjà anonymisé (idempotence explicite).

### 5.3 `OrderAddressPurger` : deux délais

Décision de l'humain (2026-12-05) : délai court, paramétrable, pour les commandes jamais payées.

**Critère « jamais payée » = statut `pending_payment` ou `cancelled`.** Il se déduit du modèle existant, **sans changement de schéma** :
- `cancel` n'est atteignable que depuis `cart` ou `pending_payment` (décision confirmée) : une commande `cancelled` n'a donc jamais été payée ;
- `paid`, `shipped` et `refunded` impliquent toutes un passage par `pay` ;
- `cart` n'est jamais persisté.

Si un jour `cancel` devenait possible après paiement, ce critère deviendrait faux : il faudrait alors une colonne `paid_at` (lot `migrations`). Le test de matrice du workflow (7.2) protège cette hypothèse.

Point de départ du délai court : `createdAt`, la date de création, qui est aussi la date de passage en `pending_payment` (les deux ont lieu dans la même transaction). La date d'annulation n'est pas stockée et n'est pas nécessaire. Le délai est compté de date à date, sans arrondi à l'année : il n'y a pas d'obligation comptable sans paiement.

**`purgeUnpaid($cutoff, $batchSize)`** : boucle de lots, **chaque lot dans sa propre transaction** (`wrapInTransaction`) :
1. `$batch = findUnpaidPurgeBatchForUpdate($cutoff, $batchSize)` (verrou de ligne contre un `pay` concurrent) ;
2. si le lot est vide → fin ;
3. pour chaque commande : statut `pending_payment` → `$workflow->apply($order, Cancel)` (commande abandonnée depuis plus de N mois ; **jamais `setStatus()`**), puis `anonymizeAddresses($now)` ;
4. commit (flush par `wrapInTransaction`), `clear()`, puis on cumule et on recommence.

**`purgeAll($cutoff, $batchSize)`** (délai légal, tous statuts) :
1. `$batch = findAllPurgeBatch($cutoff, $batchSize)` ;
2. si le lot est vide → fin ;
3. `anonymizeAddresses($now)` sur chaque commande, `flush()`, `clear()` ;
4. on cumule et on recommence.

Pas de workflow ici : les commandes non payées de cet âge ont déjà été traitées par `purgeUnpaid()`, exécutée en premier. Les seules restantes sont `paid`, `shipped` ou `refunded`, dont le statut ne change pas.

Dans les deux cas, les commandes traitées sortent du critère d'elles-mêmes (`addressesAnonymizedAt` renseigné). La garde `pay` du lot 1 empêche de payer une commande purgée.

---

## Lot 6 — Données de démo et outillage de test (`dev-symfony`)

| Fichier | Statut | Contenu |
|---|---|---|
| `src/Story/DemoStory.php` | modifié | `creerCommandes()` après `creerZonesDePort()` : pour `client@example.test`, deux adresses de carnet (BE, FR), puis via `OrderBuilder` + `OrderWorkflow::transition()` : une commande `pending_payment`, une `cancelled` (`checkout` puis `cancel`). **Pas de `paid` à l'étape 9** : à l'étape 10, `pay` déclenchera stock et email ; ajouter alors les commandes payées et expédiées. Retirer la phrase « Pas de commandes tant que… ». |
| `src/Factory/AddressFactory.php` | vérifier | qu'elle accepte un `user` imposé (déjà utilisée) |
| `tests/Support/IntegrationTestCase.php` | modifié (testeur) | aide `passerCommande(User $user = null, OrderStatus $etat = PendingPayment): Order`, construite par `OrderBuilder` + `OrderWorkflow::transition()` (chemin réel, pas `placerDansLEtat`) |

---

## Lot 7 — Tests (`testeur`)

`phpunit.dist.xml` échoue sur toute dépréciation, notice ou warning. Base `app_test` construite par les migrations.

### 7.1 Unitaires (`tests/Unit`)

- `OrderTransitionTest` : les valeurs de l'enum sont exactement `checkout`, `pay`, `ship`, `cancel`, `refund`.
- `RetentionPolicyTest` :
  - `paidOrdersCutoff` :
    - 2037-01-15, 10 ans → limite 2027-01-01 00:00 Bruxelles ;
    - 2036-12-31 23:30 Bruxelles → limite 2026-01-01 ;
    - instant 2036-12-31 23:30 **UTC**, soit 2037-01-01 00:30 à Bruxelles → limite 2027-01-01 ;
    - 0 an → `\InvalidArgumentException` ;
  - `unpaidOrdersCutoff` :
    - 2027-03-15 10:00, 12 mois → 2026-03-15 10:00 Bruxelles ;
    - 1 mois → un mois avant ;
    - 0 ou un nombre négatif → `\InvalidArgumentException`.
- `OrderBuilderTest` (avec `ShippingCostCalculator` simulé par un double ou des repositories en mémoire) :
  - lignes recopiées (nom, image, HT, taux, quantité) ;
  - port appliqué avec le HT des lignes ;
  - TTC = somme des `CartLine` + port TTC ;
  - snapshots des adresses égaux aux `Address` ;
  - facturation distincte de la livraison ;
  - commande toujours `cart` et sans référence ;
  - lignes vides → `EmptyCartException` ;
  - pays hors zone → `UndeliverableCountryException`.
- `AddressVoterTest`, `OrderVoterTest` (token simulé) : propriétaire → accordé ; autre client → refusé ; admin → accordé pour `ORDER_VIEW`, **refusé** pour `ORDER_CANCEL` et pour l'adresse ; utilisateur anonyme → refusé ; sujet d'un autre type → abstention ; `ORDER_CANCEL` accordé au propriétaire quel que soit le statut (le statut est vérifié par le service).
- `OrderWorkflowGuardSubscriberTest` : `checkout` — commande sans port → bloquée, complète → non bloquée ; `pay` — adresses anonymisées → bloquée, sinon non bloquée.
- **Architecture** `PasDeSetStatusTest` : parcourt `src/` (`Finder`) et échoue si `->setStatus(` apparaît dans un fichier. Seule la **déclaration** dans `Order.php` est permise.

### 7.2 Intégration (`tests/Integration`, `IntegrationTestCase`)

- `OrderProcessWorkflowTest` (workflow réel du conteneur) :
  - définition : places = `array_map(fn ($c) => $c->value, OrderStatus::cases())`, transitions = valeurs de `OrderTransition`, `initial_marking` = `cart`, type `state_machine` ;
  - **matrice complète** : pour chacun des 6 états (posés par `Construction::placerDansLEtat`) × 5 transitions, `can()` vaut exactement la table de l'ADR 0003. En particulier `cancel` refusé depuis `paid`, `shipped`, `refunded` et `cancelled` ; `refund` refusé depuis `pending_payment` ; `ship` refusé depuis `pending_payment` ; rien depuis `cancelled` ni `refunded` ;
  - `apply()` interdit → `NotEnabledTransitionException`, statut inchangé.
- `OrderWorkflowTest` :
  - `apply()` hors transaction → `LogicException`, statut inchangé, `order_sequence` inchangée ;
  - `transition(Checkout)` → statut `pending_payment` relu en base, référence `CMD-AAAA-000001` ;
  - deux commandes → `…000001`, `…000002` ;
  - garde : commande sans port → `NotEnabledTransitionException` (bloquée par la garde), aucun numéro consommé ;
  - `cancel` d'une commande `pending_payment` → `cancelled`, **référence conservée** ;
  - `pay` → `ship` → `refund` enchaînés.
- `CheckoutHandlerTest` (session simulée : pousser une `Request` avec `Session(new MockArraySessionStorage())` dans `RequestStack`) :
  - commande créée et persistée, `OrderItem`, parts de port et totaux relus en base ;
  - panier vidé **après** commit ;
  - produit épuisé entre l'aperçu et la confirmation → `CartChangedException`, aucune commande, `order_sequence` inchangée, panier ajusté en session ;
  - quantité supérieure au stock → idem ;
  - produit dépublié → idem ;
  - prix modifié → `PriceChangedException`, aucune commande ;
  - adresse d'un autre client → `AddressNotFoundException` ;
  - billing nul → facturation = livraison ;
  - le produit change de prix **après** la commande → `OrderItem` inchangé.
- **Pas de trou en cas d'échec dans la transaction** : un écouteur de test sur `enter.pending_payment` (priorité plus basse que le subscriber de numérotation) lève une exception. Attendu : rollback, aucune commande, prochain numéro toujours `…000001`.
- **Concurrence sur la numérotation au checkout** :
  - nouveau script `tests/Support/checkout_concurrent.php`, sur le modèle de `seconde_transaction.php` ;
  - le parent ouvre une transaction et y applique `checkout` sur une commande (verrou `order_sequence` pris) ;
  - il lance l'enfant (`proc_open`), qui fait un `OrderWorkflow::transition(Checkout)` sur une autre commande préparée ; on vérifie que l'enfant est bloqué (pas de sortie après ~1 s) ;
  - le parent commit ; l'enfant affiche `CMD-AAAA-000002` ;
  - les deux références sont distinctes et consécutives. Marquer `#[Group('concurrence')]` comme le test existant.
- `AccountAnonymizerTest` :
  - commande `pending_payment` → `cancelled` + adresses anonymisées (pays conservé) ;
  - commande `cancelled` → anonymisée ;
  - `paid`, `shipped` et `refunded` → **intactes** ;
  - carnet vide (lignes `address` supprimées) ;
  - ligne `user` présente, email en `@anonyme.invalid`, rôles vides, `anonymizedAt` renseigné ;
  - second appel → `LogicException` ;
  - connexion refusée ensuite (`UserChecker`, déjà testé : un test fonctionnel suffit).
- `CustomerOrderCancellerTest` :
  - `pending_payment` → `Cancelled`, statut `cancelled` relu en base, référence conservée ;
  - `cancelled` → `AlreadyCancelled`, rien ne change ;
  - `paid`, `shipped`, `refunded` → `NotCancellable`, statut inchangé ;
  - après un résultat `NotCancellable`, l'EntityManager reste ouvert (`isOpen()`).
- `AnonymizeOrderAddressesCommandTest` (`CommandTester` + `ClockSensitiveTrait::mockTime(...)`, `created_at` posé par `UPDATE` SQL) :
  - **délai légal** (`mockTime('2037-01-15 10:00:00')`) : commandes payées de 2026 anonymisées, de 2027 intactes ;
  - **délai court** (`mockTime('2027-03-15 10:00:00')`, 12 mois) :
    - `pending_payment` créée le 2026-03-01 → `cancelled` + adresses anonymisées ;
    - `cancelled` créée le 2026-03-01 → anonymisée ;
    - `pending_payment` et `cancelled` créées le 2026-04-01 → intactes ;
    - `paid`, `shipped`, `refunded` créées le 2026-03-01 → **intactes** (délai légal non atteint) ;
  - commande `pending_payment` purgée puis `pay` → `NotEnabledTransitionException` (garde) ;
  - déjà anonymisées non retouchées (date inchangée) ;
  - `--dry-run` n'écrit rien et affiche les deux nombres ;
  - `--batch-size=2` avec 5 commandes de chaque catégorie → toutes traitées ;
  - les paramètres `app.gdpr.order_retention_years` et `app.gdpr.unpaid_order_retention_months` sont respectés (appel direct au service avec 1 an et 1 mois) ;
  - le test de matrice ci-dessus garantit que `cancel` reste impossible après `pay`, hypothèse sur laquelle repose le critère « jamais payée ».

### 7.3 Fonctionnels (`tests/Functional`, `WebTestCase`)

- `CheckoutFonctionnelTest` :
  - anonyme sur `/commande` → redirection vers `/connexion` ;
  - connecté + panier vide → redirection `/panier` ;
  - connecté sans adresse → redirection `/compte/adresses/nouvelle?retour=commande` ;
  - **parcours complet** :
    1. ajout au panier (composant Live `AddToCartButton`) ;
    2. GET `/commande` ;
    3. GET `/commande/recapitulatif?shipping=…` : le TTC affiché est égal à celui du panier + port ;
    4. POST de confirmation avec le jeton lu dans la page.
    
    Attendu : 302 vers `/compte/commandes/{uuid}`, commande `pending_payment` en base avec référence, compteur de panier à 0 ;
  - POST sans jeton CSRF ou avec jeton invalide → 403, aucune commande ;
  - POST avec `expectedTotalInclVatInCents` falsifié → redirection vers le récapitulatif + flash, aucune commande ;
  - UUID d'adresse d'un autre client dans la query → 404 ;
  - UUID mal formé → 404 (`MapQueryString`) ;
  - adresse de livraison hors zone → redirection `/commande` + flash ;
  - double POST (rejouer la même requête) → une seule commande, le second est redirigé vers `/panier` (panier vide).
- `CommandesClientFonctionnelTest` :
  - la liste ne montre que ses commandes ;
  - détail de sa commande → 200 avec référence, lignes snapshot, totaux ;
  - commande d'un autre client → **404** ;
  - UUID inexistant → 404 ;
  - admin → 200 sur la commande d'un client ;
  - le détail affiche le nom snapshot même si le produit a été renommé ou supprimé.
- `AnnulationCommandeFonctionnelTest` :
  - le propriétaire annule sa commande `pending_payment` depuis le détail (jeton lu dans la page) → 302 vers le détail, flash de succès, statut `cancelled` en base, bouton absent ensuite ;
  - bouton présent aussi sur la ligne de la liste « Mes commandes » ;
  - un autre client POSTe sur l'URL d'annulation → **404**, statut inchangé ;
  - un admin POSTe sur l'URL → 404 (`ORDER_CANCEL` réservé au propriétaire) ;
  - commande `paid` (posée par `placerDansLEtat` puis flush) : bouton absent ; POST forcé avec un jeton valide → flash « ne peut plus être annulée », statut inchangé ;
  - jeton CSRF absent ou invalide → 403, statut inchangé ;
  - **double clic** (deux POST successifs avec le même jeton) → le premier annule, le second donne le flash « déjà annulée » ; une seule transition (statut `cancelled`, `updatedAt` cohérent), aucune erreur 500 ;
  - anonyme → redirection vers `/connexion`.
- `CarnetAdressesFonctionnelTest` :
  - création, modification, suppression (jeton CSRF) ;
  - 11ᵉ adresse refusée avec message ;
  - modification ou suppression de l'adresse d'un autre client → 404 ;
  - `?retour=commande` redirige vers `/commande` ; `?retour=https://exemple.org` est ignoré.
- `SuppressionCompteFonctionnelTest` :
  - mauvais mot de passe → erreur, compte intact ;
  - succès → déconnecté, page de confirmation, compte anonymisé, commande `pending_payment` annulée ;
  - nouvelle connexion avec l'ancien email et l'ancien mot de passe → « Identifiants invalides. » ;
  - admin → refus (décision confirmée), compte intact.
- `CartFonctionnelTest` (complément) : lien « Passer commande » présent si le panier n'est pas vide, absent sinon.

---

## Lot 8 — Vérification (`verificateur`)

```
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/
docker compose exec php php bin/console workflow:dump order_process
docker compose exec php php bin/console doctrine:schema:validate
docker compose exec php php bin/console doctrine:fixtures:load -n
docker compose exec php php bin/phpunit
```

Contrôles de revue :

- `grep -rn -- '->setStatus(' src/` ne renvoie rien (hors déclaration) ;
- aucun `float` ;
- aucun `|raw` ;
- aucun appel direct à `WorkflowInterface::apply()` hors `OrderWorkflow`.

---

## Alternatives écartées (résumé ; détail dans l'ADR 0003)

- Persister la commande au statut `cart` pendant la navigation : doublon de la session, commandes fantômes.
- `SELECT … FOR UPDATE` sur les produits au checkout : sans réservation, aucune garantie au paiement.
- Réservation de stock au checkout : contraire à CLAUDE.md §4.4, nécessite une expiration ; **écartée par l'humain** (2026-12-05).
- Colonne `paid_at` pour reconnaître une commande jamais payée : inutile tant que `cancel` est impossible après `pay`. Le statut suffit, sans migration.
- Purger les commandes `pending_payment` sans les annuler : on obtiendrait une commande payable dont les adresses sont anonymisées.
- Gardes en *expression language* : non typées, hors de portée de PHPStan.
- Formulaire Symfony pour la confirmation : il n'y a rien à saisir. Des champs cachés avec `MapRequestPayload` et un DTO `readonly` respectent CLAUDE.md §5.
- Refus d'accès en 403 : révélerait l'existence d'une commande ou d'une adresse.
- `toIterable()` + `clear()` pour la purge : fragile avec ORM 3 ; on le remplace par des lots relus jusqu'à épuisement.

## Réponses de l'humain (2026-12-05)

1. **Stock** : contrôle au paiement, sans réservation au checkout. À l'étape 10, `UPDATE … WHERE stock >= q` dans la transaction de `pay` ; le second client est refusé au paiement, avec un message. Rien ne change à l'étape 9.
2. **Annulation par le client** : oui, pour une commande `pending_payment`, depuis le détail et la liste « Mes commandes » (lot 4).
3. **Conservation des commandes jamais payées** : délai court paramétrable `app.gdpr.unpaid_order_retention_months` (12 par défaut). Critère : statut `pending_payment` ou `cancelled`, sans changement de schéma (lot 5).
4. **Suppression de compte refusée aux `ROLE_ADMIN`** : confirmé.

Il ne reste aucune question ouverte propre à l'étape 9. Le délai de 12 mois, comme celui de 10 ans, reste à faire valider par un juriste (point ouvert RGPD existant).
