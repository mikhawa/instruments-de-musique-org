# Plan — Étape 10 : paiement factice, stock au paiement, email de confirmation

- **Décisions :** [ADR 0004](../decisions/0004-paiement-factice-stock-email.md) (et ADR 0001 à 0003)
- **Enchaînement :**
  - `dev-symfony` : lots 1 à 4 et 6 ;
  - `migrations` : lot 1 bis ;
  - `devops` : lot 5 ;
  - `testeur` : lot 7 ;
  - `auditeur-securite` : lot 8 ;
  - `verificateur` : lot 9 ;
  - `redacteur-docs` : lot 10.
- **Hors périmètre :**
  - Stripe Test Mode (composant `Webhook`) : seul le point d'extension est posé ;
  - remboursement et restitution de stock ;
  - CRUD EasyAdmin des commandes, avec `ship` et `refund` depuis l'admin (étape 11) ;
  - expiration automatique des commandes impayées (déjà couverte par la purge RGPD) ;
  - facture PDF (numérotation des factures non tranchée).
- **Prérequis :** aucun. Les cinq questions ont été tranchées par l'humain le 2026-12-05 (voir « Réponses de l'humain » en fin de plan) et le plan les intègre. En particulier, une rupture au paiement **annule la commande d'office**.

## 0. Invariants et règles transverses

### 0.1 Invariants à préserver

- Montants en centimes `int`, jamais de `float`. Aucun nouveau calcul de TVA : l'email et les pages lisent les montants figés d'`Order` et d'`OrderItem`.
- `Order` et `User` en UUIDv7. Routes en `requirements: ['id' => Requirement::UUID_V7]`.
- `OrderItem` reste un snapshot : l'email et la page de paiement lisent `productName`, `quantity` et les montants figés, **jamais** `item.product` (sauf `StockKeeper`, qui a besoin du slug pour l'`UPDATE`).
- **Jamais `setStatus()`.** `pay` et `cancel` passent par `App\Order\OrderWorkflow`, dans une transaction.
- **Aucune exception pour un cas métier attendu à l'intérieur de `wrapInTransaction()`** : Doctrine ORM 3 fermerait l'EntityManager. On renvoie un résultat (`PaymentOutcome`), comme `CustomerOrderCanceller`.
- `PaymentGatewayInterface` est la seule dépendance « passerelle » des contrôleurs du tunnel. Seul `FakePaymentController` connaît `FakePaymentGateway`.
- Contrôleurs maigres : pas de requête Doctrine ni de règle métier. La correspondance « issue → message flash » est de la présentation et peut rester dans le contrôleur (`match`), comme dans `AccountOrderController::cancel()`.
- CSRF des POST par `CsrfProtectedTrait::denyUnlessCsrfValid()` en première ligne (vraie 403) ; jamais `#[IsCsrfTokenValid]`. Refus d'accès en **404** (`#[IsGranted(..., statusCode: 404)]`).
- PHPStan niveau 8 sans baseline, php-cs-fixer, `declare(strict_types=1);`, collections typées en PHPDoc, `$event->getSubject()` vérifié par `instanceof Order`.

### 0.2 Événements du workflow pour `pay` (ordre d'exécution, vérifié dans `Workflow::apply()`)

| Événement | Écouteur | Rôle | Étape |
|---|---|---|---|
| `workflow.order_process.guard.pay` | `OrderWorkflowGuardSubscriber::guardPay` | bloque si adresses anonymisées — **inchangé** | 9 |
| `workflow.order_process.transition.pay` | `OrderPaymentRecorder` (créé) | exige `context['payment']` (`PaymentResult` réussi, même commande) → `Order::recordPayment()` ; sinon `\LogicException` | **10** |
| `workflow.order_process.enter.paid` | — | — | — |
| *(setMarking : statut `paid`)* | | | |
| `workflow.order_process.completed.pay` | `OrderPaidSubscriber::withdrawStock` (priorité 10) | `UPDATE … WHERE stock >= q` par produit ; 0 ligne → `InsufficientStockException` (filet) | **10** |
| `workflow.order_process.completed.pay` | `OrderPaidSubscriber::sendConfirmation` (priorité 0) | `TemplatedEmail` → transport `async` Doctrine, inséré dans la transaction | **10** |
| `workflow.order_process.completed.cancel` | — (aucun email à l'étape 10) | le contexte `cancel_reason = 'out_of_stock'` est transmis lors d'une annulation sur rupture, pour un futur email | — |

### 0.3 Schéma

Une migration (lot 1 bis) : trois colonnes, un index unique et deux `CHECK` sur `orders`. Après le lot 1 bis, `doctrine:schema:validate` doit rester « in sync » (les `CHECK` ne sont pas introspectés).

### 0.4 Tests existants cassés par le lot 2 (attendu)

`pay` exige désormais un `PaymentResult` dans le contexte. Les appels qui suivent échoueront tant qu'ils ne le fournissent pas. `tests/Support/CreeDesCommandes.php` est corrigé dès le lot 2 ; les autres le sont au lot 7 (`testeur`) :

- `tests/Integration/OrderWorkflowTest.php` (`testPaiementExpeditionPuisRemboursementEnchaines`) ;
- `tests/Integration/AnonymizeOrderAddressesCommandTest.php` (lignes ~116 et ~126 : `transition($order, Pay)` sur commande purgée). Fournir le contexte, pour que le test prouve que c'est **la garde** qui bloque, pas l'absence de contexte ;
- tout autre appel direct à `OrderTransition::Pay`, à retrouver par `grep -rn "OrderTransition::Pay" tests/`.

---

## Lot 1 — Entité `Order` : traces du paiement (`dev-symfony`)

### 1.1 `src/Entity/Order.php` (modifié)

- Nouvelles propriétés mappées :
  - `?string $paymentGateway = null` : `#[ORM\Column(length: 20, nullable: true)]` ;
  - `?string $paymentReference = null` : `#[ORM\Column(length: 64, nullable: true)]` ;
  - `?\DateTimeImmutable $paidAt = null` : `#[ORM\Column(nullable: true)]`.
- `#[ORM\UniqueConstraint(name: 'uniq_orders_payment', columns: ['payment_gateway', 'payment_reference'])]` sur la classe.
- `recordPayment(string $gateway, string $reference, \DateTimeImmutable $paidAt): void`. Docblock : « réservée à `OrderPaymentRecorder` (`transition.pay`) ».
  - `\LogicException` si le statut n'est pas `PendingPayment` ou si `paidAt` est déjà renseigné ;
  - `\InvalidArgumentException` si `$gateway` ou `$reference` est vide ou trop long (20 / 64).
- Getters `getPaymentGateway()`, `getPaymentReference()` et `getPaidAt()`. Aucun setter.

---

## Lot 1 bis — Migration (`migrations`)

`docker compose exec php php bin/console make:migration`, puis compléter à la main :

```sql
-- up()
ALTER TABLE orders ADD payment_gateway VARCHAR(20) DEFAULT NULL, ADD payment_reference VARCHAR(64) DEFAULT NULL,
    ADD paid_at DATETIME DEFAULT NULL;                                   -- (immutable)
CREATE UNIQUE INDEX uniq_orders_payment ON orders (payment_gateway, payment_reference);
ALTER TABLE orders ADD CONSTRAINT chk_orders_payment_complete CHECK (
    (payment_gateway IS NULL AND payment_reference IS NULL AND paid_at IS NULL)
    OR (payment_gateway IS NOT NULL AND payment_reference IS NOT NULL AND paid_at IS NOT NULL));
ALTER TABLE orders ADD CONSTRAINT chk_orders_paid_status CHECK (
    (status IN ('paid', 'shipped', 'refunded')) = (paid_at IS NOT NULL));
-- down() : DROP CONSTRAINT x2, DROP INDEX, DROP COLUMN x3 (ordre inverse)
```

- Les valeurs de `status` sont celles de `OrderStatus` (vérifier les chaînes exactes dans `src/Enum/OrderStatus.php`).
- Précondition : aucune commande `paid`, `shipped` ou `refunded` n'existe en base avant cette étape. `pay` n'était appelé que par les tests, et la base de test est reconstruite. Sur une base de dev ancienne, recharger les fixtures en cas d'échec.
- Contrôles :
  - `doctrine:migrations:migrate -n` ;
  - `doctrine:schema:validate` ;
  - migration `down` puis `up` sur la base de dev.

---

## Lot 2 — Domaine du paiement (`dev-symfony`)

### 2.1 Fichiers

| Fichier | Statut | Rôle |
|---|---|---|
| `src/Payment/PaymentGatewayInterface.php` | créé | `getName(): string` ; `start(Order $order): string` (URL ; aucune écriture en base) |
| `src/Payment/PaymentStatus.php` | créé | `enum PaymentStatus: string` : `Succeeded = 'succeeded'`, `Declined = 'declined'`, `Abandoned = 'abandoned'` |
| `src/Payment/PaymentResult.php` | créé | `final readonly class` : `string $gateway`, `Uuid $orderId`, `PaymentStatus $status`, `string $transactionReference`, `?string $message = null` ; `const CONTEXT_KEY = 'payment'` ; fabriques `succeeded()`, `declined()`, `abandoned()` ; le constructeur refuse une référence vide |
| `src/Payment/PaymentOutcome.php` | créé | `enum` sans valeur : `Paid`, `AlreadyPaid`, `Declined`, `OutOfStock` (docblock : « rupture constatée, commande **annulée d'office** »), `NotPayable`, `Cancelled`, `AlreadyCancelled`, `NotCancellable`, `UnknownOrder` |
| `src/Payment/PaymentHandling.php` | créé | `final readonly class` : `PaymentOutcome $outcome`, `?Order $order`, `list<StockShortage> $shortages = []` |
| `src/Payment/PaymentResultHandler.php` | créé | point d'entrée unique du résultat (2.2) |
| `src/Payment/Fake/FakePaymentGateway.php` | créé | `#[AsAlias(PaymentGatewayInterface::class)]` ; `getName()` = `'fake'` ; `start()` = URL absolue de `app_fake_payment` ; `simulate(Order, FakePaymentScenario): PaymentResult` (référence `FAKE-` + `Ulid` : 31 caractères, nouvelle à chaque appel) |
| `src/Payment/Fake/FakePaymentScenario.php` | créé | `enum FakePaymentScenario: string` : `Success = 'succes'`, `Declined = 'echec'`, `Abandon = 'abandon'` ; `label()` en français |
| `src/Inventory/StockShortage.php` | créé | `final readonly class` : `string $productName` (snapshot), `?string $productSlug`, `int $requested`, `int $available` ; `message(): string`, par exemple « Harpe celtique 34 cordes : 1 demandé(s), 0 disponible(s). » ou « … n'est plus en vente. » si le produit est supprimé |
| `src/Inventory/StockKeeper.php` | créé | 2.3 |
| `src/Inventory/InsufficientStockException.php` | créé | `\RuntimeException` (filet du subscriber, **pas** un cas attendu) |
| `src/Repository/ProductRepository.php` | modifié | 2.4 |
| `src/EventSubscriber/OrderPaymentRecorder.php` | créé | 2.5 |
| `src/Order/OrderWorkflow.php` | modifié | `apply()` refuse toute clé de contexte commençant par `workflow_disable_` (`\LogicException`) : ces clés sauteraient `completed.pay` (stock et email) |
| `src/Security/Voter/OrderVoter.php` | modifié | `public const string PAY = 'ORDER_PAY'` : propriétaire seulement, sans regarder le statut ; ajouté à `supports()` et au `match` |
| `tests/Support/CreeDesCommandes.php` | modifié | `passerCommande()` fournit `[PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-TEST-'.<ulid>, $order->getId())]` à la transition `Pay` ; nouveau paramètre optionnel `int $quantite = 2` (tests de stock) |

### 2.2 `App\Payment\PaymentResultHandler`

```php
final class PaymentResultHandler
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly OrderWorkflow $workflow,
        private readonly StockKeeper $stock,
        private readonly CustomerOrderCanceller $canceller,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {}

    /** Aucune exception pour les cas attendus : l'EntityManager reste ouvert. */
    public function handle(PaymentResult $result): PaymentHandling;
}
```

1. `$order = $this->orders->find($result->orderId)`. Si `null`, renvoyer `UnknownOrder` et journaliser un avertissement (cas du webhook).
2. **`Abandoned`** : `$this->canceller->cancel($order)`, puis traduire `CancellationResult` en `Cancelled`, `AlreadyCancelled` ou `NotCancellable`.
3. **`Declined`** : `wrapInTransaction` + `refresh($order, PESSIMISTIC_WRITE)`.
   - `PendingPayment` → `Declined` (journal `notice`) ;
   - `Paid`, `Shipped`, `Refunded` → `AlreadyPaid` ;
   - sinon → `NotPayable`.
   - Aucune écriture.
4. **`Succeeded`** : `wrapInTransaction` :
   1. `refresh($order, LockMode::PESSIMISTIC_WRITE)` ;
   2. statut `Paid`, `Shipped` ou `Refunded` → `AlreadyPaid`. Si la référence diffère de `getPaymentReference()`, journal `warning` « double encaissement à rembourser » ;
   3. `!$this->workflow->can($order, OrderTransition::Pay)` → `NotPayable`. Si le statut est `Cancelled`, journal `warning` « paiement reçu pour une commande annulée » ;
   4. `$shortages = $this->stock->lockAndFindShortages($order)`. Si la liste n'est pas vide, **annulation d'office dans la même transaction** (décision de l'humain) :
      - `$this->workflow->apply($order, OrderTransition::Cancel, [self::CANCEL_REASON_KEY => 'out_of_stock'])`, avec `CANCEL_REASON_KEY = 'cancel_reason'`. La commande est déjà verrouillée et vient d'être relue `pending_payment`, et `cancel` n'a pas de garde : la transition est toujours possible (sinon, `\LogicException` : invariant violé) ;
      - renvoyer `OutOfStock` avec les ruptures, sans exception. Le `flush()` de `wrapInTransaction()` valide l'annulation, et l'EntityManager reste ouvert ;
      - journal `notice` (UUID, référence, slugs en rupture) ;
      - stock intact, aucun email en file ;
   5. `$this->workflow->apply($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => $result])` → `Paid` (journal `info`).
5. Les exceptions inattendues (SQL, `InsufficientStockException`, `LogicException`) remontent : rollback, puis 500.
6. **Rupture détectée par le filet** (`InsufficientStockException` levée par `completed.pay`, seulement si `pay` a été appliquée sans passer par le handler) : rollback de `pay`, EntityManager fermé, **pas d'annulation** dans la même requête (il faudrait `resetManager()`). La commande reste `pending_payment`. Le prochain passage par le handler constatera la rupture et l'annulera. Voir ADR 0004 §2.

### 2.3 `App\Inventory\StockKeeper`

```php
final class StockKeeper
{
    /** Quantités demandées par slug (lignes regroupées) ; les lignes sans produit sont rendues à part. */
    // private function demand(Order $order): array{array<string,int>, list<OrderItem>}

    /** @return list<StockShortage> lecture SANS verrou (alerte non bloquante de la page de paiement) */
    public function previewShortages(Order $order): array;

    /**
     * Verrouille les lignes product concernées (FOR UPDATE, slugs triés) et renvoie les ruptures.
     * Exige une transaction active (\LogicException sinon).
     * @return list<StockShortage>
     */
    public function lockAndFindShortages(Order $order): array;

    /**
     * Décrémente le stock de chaque produit (UPDATE conditionnel). Exige une transaction active.
     * @throws InsufficientStockException 0 ligne modifiée, ou ligne sans produit (filet : n'arrive pas après lockAndFindShortages)
     */
    public function withdraw(Order $order): void;
}
```

- Un produit **dépublié** mais en stock reste vendable : la vente est honorée (décision de l'humain, 2026-12-05). `StockKeeper` ne lit donc pas `is_published`.
- Un produit **supprimé** (`OrderItem::getProduct() === null`) est toujours une rupture (`available = 0`, « n'est plus en vente »).
- L'`UPDATE` passe par DBAL : il ne touche pas `product.updated_at`, car un mouvement de stock n'est pas une modification éditoriale. Les entités `Product` déjà chargées gardent l'ancien stock en mémoire. C'est sans risque, puisque l'ORM n'écrit que les champs modifiés. Les tests doivent faire `clear()` ou relire en SQL.

### 2.4 `App\Repository\ProductRepository` (ajouts, SQL natif DBAL)

- `findStockLevels(list<string> $slugs): array<string, int>` :
  ```sql
  SELECT slug, stock FROM product WHERE slug IN (:slugs)
  ```
  avec `ArrayParameterType::STRING`. Liste vide → `[]`.
- `lockStockLevels(list<string> $slugs): array<string, int>` : même requête, avec `ORDER BY slug FOR UPDATE`. Lève une `\LogicException` hors transaction.
- `decrementStock(string $slug, int $quantity): bool` :
  ```sql
  UPDATE product SET stock = stock - :q WHERE slug = :s AND stock >= :q
  ```
  Renvoie `executeStatement() === 1`. `\InvalidArgumentException` si `$quantity < 1`.

### 2.5 `App\EventSubscriber\OrderPaymentRecorder`

- Écoute `workflow.order_process.transition.pay`.
- Lit `$event->getContext()[PaymentResult::CONTEXT_KEY]`, qui doit être un `PaymentResult` au statut `Succeeded` et dont `orderId` est égal à `$order->getId()`. Sinon, `\LogicException('La transition « pay » exige un paiement réussi pour cette commande.')`.
- Appelle `$order->recordPayment($result->gateway, $result->transactionReference, $this->clock->now())`. Injection de `Psr\Clock\ClockInterface`.

---

## Lot 3 — `completed.pay` : stock et email (`dev-symfony`)

### 3.1 Fichiers

| Fichier | Statut | Rôle |
|---|---|---|
| `src/EventSubscriber/OrderPaidSubscriber.php` | créé | `workflow.order_process.completed.pay` → `[['withdrawStock', 10], ['sendConfirmation', 0]]` |
| `src/Mailer/OrderConfirmationMailer.php` | créé | construit et envoie le `TemplatedEmail` (3.2) |
| `templates/emails/order_confirmation.html.twig` | créé | version HTML |
| `templates/emails/order_confirmation.txt.twig` | créé | version texte (pas de conversion automatique approximative) |
| `config/services.yaml` | modifié | paramètre `app.mailer.sender: '%env(MAILER_SENDER)%'` |
| `.env` | modifié | `MAILER_SENDER="Instruments de musique <boutique@example.test>"` ; `DEFAULT_URI=http://localhost:8000` (URL absolue dans l'email hors HTTP, par exemple lors des fixtures) |

### 3.2 `App\Mailer\OrderConfirmationMailer`

```php
final class OrderConfirmationMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $urls,
        #[Autowire(param: 'app.mailer.sender')] private readonly string $sender,
    ) {}

    public function send(Order $order): void;

    /** @return array<string, mixed> contexte du gabarit : UNIQUEMENT scalaires et tableaux (sérialisé vers messenger_messages) */
    public function context(Order $order): array;
}
```

- `context()` est public pour être testé directement. Il contient :
  - `reference`, `firstName` (snapshot de facturation), `paidAt` (chaîne ISO 8601) ;
  - `items` : liste de `{name, quantity, unitPriceExclVatInCents, lineTotalInclVatInCents}` ;
  - `shippingInclVatInCents`, `totalExclVatInCents`, `totalVatInCents`, `totalInclVatInCents` ;
  - `vatSummary` (`Order::vatSummary()`) ;
  - `shippingAddress` : lignes déjà formatées, pays en clair par `Countries::getName($code, 'fr')` ;
  - `orderUrl` (`app_account_order_show`, `ABSOLUTE_URL`).
- `send()` :
  - `->from(Address::create($this->sender))` ;
  - `->to(new Address($user->getEmail(), …))`. Un email `null` déclenche une `\LogicException` : un compte anonymisé ne peut pas payer (ses commandes ouvertes sont annulées) ;
  - `->subject(sprintf('Confirmation de votre commande %s', $reference))` ;
  - `->locale('fr')`, puis les deux gabarits et `->context()`.
- **Jamais d'entité dans le contexte** : le `TemplatedEmail` est sérialisé non rendu, puis rendu par le worker (ADR 0004 §5).
- Gabarits :
  - montants par le filtre `money` ;
  - aucun `|raw` ;
  - mention « Paiement simulé (environnement de démonstration) — aucun débit réel » ;
  - lien vers la commande.

### 3.3 `App\EventSubscriber\OrderPaidSubscriber`

- `withdrawStock(CompletedEvent $event)` : `$this->stock->withdraw($order)`.
- `sendConfirmation(CompletedEvent $event)` : `$this->mailer->send($order)`.
- Les deux méthodes vérifient `instanceof Order` et ne rattrapent **aucune** exception : une erreur doit annuler la transaction de `pay`.

---

## Lot 4 — Contrôleurs et vues (`dev-symfony`)

### 4.1 Routes

Toutes sont sous `^/commande` (`access_control` `ROLE_USER`), avec `#[IsGranted('ROLE_USER')]` sur la classe.

| Méthode | Chemin | Nom | Contrôleur | Détail |
|---|---|---|---|---|
| GET | `/commande/{id}/paiement` | `app_checkout_payment` | `PaymentController::show` | `#[IsGranted(OrderVoter::PAY, 'order', statusCode: 404)]`, `#[MapEntity(expr: 'repository.findOneWithDetails(id)')]`. Statut ≠ `pending_payment` → redirection vers `app_account_order_show` avec flash `info` (« déjà payée » ou « ne peut plus être payée »). Sinon : récapitulatif (lignes snapshot, totaux), alerte non bloquante si `StockKeeper::previewShortages()` n'est pas vide, formulaire POST « Payer » (`data-turbo="false"`, prévu pour une passerelle externe), lien « Annuler la commande » (formulaire existant `_cancel_form`) |
| POST | `/commande/{id}/paiement` | `app_checkout_payment_start` | `PaymentController::start` | `#[IsGranted(PAY, 404)]` puis `denyUnlessCsrfValid($request, 'paiement-demarrer-'.$order->getId())`. Statut ≠ `pending_payment` → même redirection que ci-dessus. Sinon → `$this->redirect($this->gateway->start($order), 303)` |
| GET | `/commande/{id}/paiement-factice` | `app_fake_payment` | `FakePaymentController::show` | 404 si la passerelle active n'est pas `FakePaymentGateway` (`$this->gateway instanceof FakePaymentGateway`). `#[IsGranted(PAY, 404)]`. Statut ≠ `pending_payment` → redirection vers `app_account_order_show` + flash. Sinon : page « passerelle » (bandeau de simulation, marchand, numéro, montant TTC, trois boutons `name="scenario"` dans **un** formulaire, jeton `paiement-factice-{id}`) |
| POST | `/commande/{id}/paiement-factice` | `app_fake_payment_submit` | `FakePaymentController::submit` | même contrôle de passerelle, `#[IsGranted(PAY, 404)]`, `denyUnlessCsrfValid($request, 'paiement-factice-'.$order->getId())`, `#[MapRequestPayload] FakePaymentPayload $payload` (valeur inconnue → 422), `handle($fake->simulate($order, $payload->scenario))`, puis message flash et redirection (4.2) |

Ordre des contrôles dans `submit` : passerelle (404), voter (404), CSRF (403), charge utile (422). Un tiers voit donc une 404 même avec un jeton valide.

### 4.2 Issues → messages flash et redirections (`FakePaymentController::submit`)

| Issue | Flash | Redirection |
|---|---|---|
| `Paid` | `success` « Paiement accepté : commande %s payée. Un email de confirmation vous a été envoyé. » | `app_account_order_show` |
| `AlreadyPaid` | `info` « Cette commande est déjà payée. » | `app_account_order_show` |
| `Declined` | `error` « Paiement refusé : fonds insuffisants. Aucun montant n'a été débité. » | `app_checkout_payment` (« retour au checkout », CLAUDE.md §4.5) |
| `OutOfStock` | `error` « Paiement impossible : un article n'est plus disponible en quantité suffisante. », puis un flash `error` par `StockShortage::message()`, puis `info` « Votre commande %s a été annulée. Aucun montant n'a été débité. » | `app_account_order_show` (commande désormais `cancelled` : la page de paiement redirigerait de toute façon) |
| `NotPayable` | `error` « Cette commande ne peut plus être payée. » | `app_account_order_show` |
| `Cancelled` | `info` « Paiement abandonné : la commande %s est annulée. » | `app_account_order_show` |
| `AlreadyCancelled` | `info` « Cette commande est déjà annulée. » | `app_account_order_show` |
| `NotCancellable` | `error` « Cette commande ne peut plus être annulée. » | `app_account_order_show` |
| `UnknownOrder` | impossible ici (commande résolue par `MapEntity`) : `\LogicException` | — |

### 4.3 Fichiers

| Fichier | Statut | Contenu |
|---|---|---|
| `src/Controller/PaymentController.php` | créé | 4.1 ; injecte `PaymentGatewayInterface` et `StockKeeper` |
| `src/Controller/FakePaymentController.php` | créé | 4.1 et 4.2 ; injecte `PaymentGatewayInterface`, `FakePaymentGateway`, `PaymentResultHandler` ; `use CsrfProtectedTrait` |
| `src/Dto/FakePaymentPayload.php` | créé | `final readonly class` : `#[Assert\NotNull] public FakePaymentScenario $scenario` |
| `src/Controller/CheckoutController.php` | modifié | `place()` : flash « Commande %s enregistrée. Procédez au paiement. », puis redirection vers `app_checkout_payment` (le commentaire « Étape 10 » disparaît) |
| `templates/payment/show.html.twig` | créé | page de paiement du tunnel |
| `templates/payment/fake_gateway.html.twig` | créé | page de la passerelle factice, visuellement distincte (bandeau « Paiement simulé — aucun débit réel ») |
| `templates/account/orders/show.html.twig` | modifié | `pending_payment` + `is_granted('ORDER_PAY', order)` → lien « Payer » vers `app_checkout_payment` ; si `order.paidAt` : « Payée le … (réf. %s) » |
| `templates/account/orders/index.html.twig` | modifié | lien « Payer » sur les lignes `pending_payment` |

---

## Lot 5 — Worker Messenger en dev (`devops`)

- `compose.yaml` : nouveau service `worker`.
  - même build et mêmes volumes que `php` ;
  - `command: php bin/console messenger:consume async --time-limit=3600 --memory-limit=128M -vv` ;
  - `restart: unless-stopped` ;
  - `depends_on: database (service_healthy), mailer`.
- Commentaire dans `compose.yaml` : redémarrer le worker après une modification du code ou des gabarits d'email (`docker compose restart worker`).
- Vérification :
  1. payer une commande ;
  2. l'email apparaît dans Mailpit (`http://localhost:8025`) ;
  3. `messenger:failed:show` est vide.
- À signaler à la session principale : CLAUDE.md §2.1 annonce « cinq services ». La mise à jour est à faire par la session principale ou l'humain, pas par un sous-agent.

---

## Lot 6 — Commandes de démo payées et expédiées (`dev-symfony`)

`src/Story/DemoStory.php`, méthode `creerCommandes()`, injection de `PaymentResultHandler` et `FakePaymentGateway`. Deux commandes s'ajoutent aux deux existantes :

- **payée** : client de démo, adresse BE, `cajon-flamenco` × 1 + `partition-suites-violoncelle-bach` × 2 (deux taux de TVA, 21 % et 6 %). Chemin : `checkout`, puis `handle(simulate(Success))`, avec assertion `Paid` ;
- **expédiée** : adresse FR, `trompette-si-bemol-etude` × 1. Chemin : `checkout`, `handle(simulate(Success))`, puis `OrderWorkflow::transition($order, Ship)`.
- Ne pas utiliser la harpe ni la timbale (stock 1) : elles restent disponibles pour démontrer le refus sur le dernier exemplaire.
- Conséquences :
  - stock de démo après chargement : cajón 24, partitions 38, trompette 8 ;
  - deux emails sont mis en file au chargement des fixtures, et remis à Mailpit si le worker tourne. C'est voulu, cela montre le gabarit ;
  - mettre à jour le docblock de la story.

---

## Lot 7 — Tests (`testeur`)

Règles : une seule exécution de `bin/phpunit` à la fois (voir les points ouverts). Relire le stock en SQL ou après `clear()`. Compter les emails mis en file par `SELECT COUNT(*) FROM messenger_messages`.

### 7.1 Unitaires (`tests/Unit`)

- `OrderTest` (complément), `recordPayment()` :
  - refusée hors `pending_payment` ;
  - refusée deux fois ;
  - refusée si la passerelle ou la référence est vide ou trop longue ;
  - getters renseignés.
- `PaymentResultTest` : fabriques, statut, référence vide refusée.
- `FakePaymentGatewayTest` :
  - `simulate()` renvoie le bon `PaymentStatus` pour chaque scénario ;
  - référence `^FAKE-[0-9A-HJKMNP-TV-Z]{26}$`, différente à chaque appel ;
  - `getName() === 'fake'`.
- `StockShortageTest` : messages (produit présent ou supprimé).
- `FakePaymentScenarioTest` : valeurs `succes`, `echec`, `abandon` et libellés.
- `Architecture` (complément) :
  - `->recordPayment(` n'apparaît dans `src/` que dans `OrderPaymentRecorder` ;
  - `OrderTransition::Pay` n'est appliquée dans `src/` que par `PaymentResultHandler` (et `DemoStory` passe par le handler).

### 7.2 Intégration (`tests/Integration`)

- `PaymentResultHandlerTest` :
  - **succès** → `Paid` :
    - statut `paid` relu en base ;
    - `payment_gateway = 'fake'`, `payment_reference` = celle du résultat, `paid_at` renseigné ;
    - stock décrémenté de la quantité ;
    - 1 ligne dans `messenger_messages` ;
  - **succès rejoué** (même commande, nouvelle référence) → `AlreadyPaid`, stock décrémenté **une seule fois**, 1 seul email en file ;
  - **échec** → `Declined`, commande `pending_payment`, stock et `messenger_messages` inchangés ;
  - **abandon** → `Cancelled` ; puis `AlreadyCancelled` ; abandon sur une commande payée → `NotCancellable` ;
  - **rupture** :
    - produit à stock 1, commande de 2 → `OutOfStock` avec une `StockShortage` (demandé 2, disponible 1) ;
    - commande **`cancelled`** relue en base, référence conservée, `paid_at` et colonnes de paiement NULL ;
    - stock intact, 0 email (`messenger_messages` inchangé) ;
    - **`EntityManager::isOpen()` reste vrai** ;
    - un second `handle()` succès sur cette commande → `NotPayable`, rien n'est écrit ;
    - un abandon sur cette commande → `AlreadyCancelled` ;
  - **rupture partielle** (deux lignes, une seule en rupture) → `OutOfStock` avec une seule `StockShortage`, commande annulée, **aucun** stock décrémenté (pas de paiement partiel) ;
  - **produit supprimé** après la commande (`OrderItem.product` NULL) → `OutOfStock` (« n'est plus en vente »), commande annulée ;
  - **produit dépublié** avec stock suffisant → `Paid` (décision de l'humain) ;
  - commande `cancelled`, ou adresses anonymisées → `NotPayable`, rien n'est écrit ;
  - UUID inconnu → `UnknownOrder`.
- `OrderPaymentRecorderTest` :
  - `OrderWorkflow::transition($order, Pay)` sans contexte → `\LogicException`, statut inchangé en base ;
  - contexte d'une autre commande → `\LogicException` ;
  - contexte `Declined` → `\LogicException`.
- `OrderWorkflowTest` (complément) : contexte `['workflow_disable_completed_event' => true]` refusé (`\LogicException`).
- `StockKeeperTest` :
  - `lockAndFindShortages()` et `withdraw()` hors transaction → `\LogicException` ;
  - regroupement des quantités ;
  - `withdraw()` sur stock insuffisant (appel direct, sans pré-contrôle) → `InsufficientStockException` ;
  - `previewShortages()` sans transaction.
- `PaiementStockFiletTest` :
  - `OrderWorkflow::transition($order, Pay, contexte valide)` sur un produit dont le stock a été mis à 0 en SQL → `InsufficientStockException` ;
  - rollback : statut **`pending_payment`** (le filet n'annule pas), `paid_at` NULL et 0 email, relus après réouverture de l'EM ou par une connexion neuve ;
  - puis `handle()` succès (kernel ou EM neuf) → `OutOfStock`, commande annulée.
- `SuppressionsEtContraintesTest` (complément, `CHECK` et index) : par SQL direct,
  - `paid_at` renseigné sur une commande `pending_payment` → violation `chk_orders_paid_status` ;
  - statut `paid` sans `paid_at` → violation ;
  - seulement deux des trois colonnes de paiement renseignées → violation `chk_orders_payment_complete` ;
  - même couple (`payment_gateway`, `payment_reference`) sur deux commandes → violation `uniq_orders_payment`.
- `OrderConfirmationMailerTest` :
  - `context()` ne contient que des scalaires et des tableaux (`array_walk_recursive`) ;
  - montants égaux à ceux de la commande ;
  - URL absolue ;
  - après un paiement réel, l'enveloppe lue sur `messenger.transport.async` (`get()`) contient un `SendEmailMessage` dont le `TemplatedEmail` a le bon destinataire, l'objet `Confirmation de votre commande CMD-…` et le bon expéditeur ;
  - rendu par le service `twig.mime_body_renderer` : le HTML et le texte contiennent la référence, le TTC formaté par `MoneyExtension`, le nom figé de chaque ligne et la mention de simulation.
- `PaiementConcurrenceTest` (`#[Group('concurrence')]`, sur le modèle de `CheckoutConcurrenceTest`, script enfant `tests/Support/paiement_concurrent.php`), **dernier exemplaire** :
  1. un produit à stock 2, deux commandes `pending_payment` de 2 (deux clients) ;
  2. le parent ouvre une transaction et appelle `handle()` sur la première : `Paid`, sans commit ;
  3. l'enfant appelle `handle()` sur la seconde et doit **attendre** (verrou `FOR UPDATE` sur `product`) ;
  4. le parent valide ; l'enfant affiche `OutOfStock`.

  Attendu en base : stock 0, première commande `paid`, seconde **`cancelled`** sans `paid_at`, exactement 1 ligne `messenger_messages`.
- `DemoStoryTest` (complément) :
  - statuts des 4 commandes de démo (`pending_payment`, `cancelled`, `paid`, `shipped`) ;
  - payée et expédiée avec `payment_gateway = 'fake'` ;
  - stocks cajón 24, partitions 38, trompette 8.
- Corrections listées en §0.4.

### 7.3 Fonctionnels (`tests/Functional`, base `CommandeWebTestCase`)

- `PaiementFacticeFonctionnelTest` :
  - **parcours complet** :
    1. checkout (POST de confirmation) → 302 vers `/commande/{uuid}/paiement` ;
    2. GET → 200 avec le TTC ;
    3. POST « Payer » (jeton lu dans la page) → 303 vers `/commande/{uuid}/paiement-factice` ;
    4. GET → 200 avec le bandeau de simulation et 3 boutons.
  - **succès** → 302 vers `/compte/commandes/{uuid}` et flash de succès. En base : `paid` et stock décrémenté. `assertQueuedEmailCount(1)` (avant de suivre la redirection), objet contenant la référence, destinataire = client ;
  - **échec** → 302 vers `/commande/{uuid}/paiement` et flash « fonds insuffisants ». En base : `pending_payment`, stock intact. `assertQueuedEmailCount(0)` ;
  - **abandon** → 302 vers le détail, flash, statut `cancelled`, 0 email ;
  - **double clic succès** (deux POST, même jeton) → second flash « déjà payée », stock décrémenté une fois, une seule ligne `messenger_messages` ;
  - **dernier exemplaire** :
    1. deux clients ont une commande `pending_payment` sur un produit à stock 1 ;
    2. le premier paie → `paid` ;
    3. le second paie → redirection vers `/compte/commandes/{uuid}`, flash de rupture avec le nom du produit et flash « Votre commande … a été annulée » ;
    4. statut `cancelled`, stock 0, `assertQueuedEmailCount(0)` pour cette requête ;
    5. le détail n'affiche plus ni « Payer » ni « Annuler » ;
    6. un GET de `/commande/{uuid}/paiement` et de `/commande/{uuid}/paiement-factice` redirige vers le détail avec un flash ;
  - **alerte non bloquante** : une commande `pending_payment` dont le stock est tombé à 0 (mis en SQL) affiche l'alerte sur sa page de paiement. Le POST « succès » produit ensuite l'annulation d'office ;
  - **tiers** :
    - GET de la page factice ou de la page de paiement → **404** ;
    - POST avec un jeton valide de sa session (`jetonCsrfDeLaSession()`) → **404**, statut inchangé ;
  - **admin** : GET et POST → 404 (`ORDER_PAY` réservé au propriétaire) ;
  - **anonyme** → redirection vers `/connexion` ;
  - **CSRF** absent ou invalide → 403, statut inchangé ;
  - `scenario` inconnu → 422, statut inchangé ;
  - commande déjà payée ou annulée :
    - GET de la page factice → redirection vers le détail + flash ;
    - POST succès forcé (jeton valide) → `AlreadyPaid` ou `NotPayable`, rien ne change ;
  - adresses anonymisées (purge) puis POST succès → flash « ne peut plus être payée ».
- `CheckoutFonctionnelTest` (mis à jour) : la confirmation redirige désormais vers `/commande/{uuid}/paiement`.
- `CommandesClientFonctionnelTest` (complément) :
  - lien « Payer » présent sur une commande `pending_payment`, absent sinon ;
  - commande payée → « Payée le … » et sa référence de paiement.

---

## Lot 8 — Audit de sécurité (`auditeur-securite`)

Points à examiner en priorité :

- impossible de marquer une commande `paid` sans passer par le handler et la page factice : voter `PAY`, CSRF, `context['payment']` exigé par `transition.pay` ;
- aucune fuite d'existence de commande : 404 partout pour un tiers, et l'ordre des contrôles garantit 404 avant 403 ;
- `start()` ne renvoie qu'une URL générée par le routeur : pas de redirection ouverte ;
- `scenario` validé par l'enum ;
- contexte d'email sans donnée superflue, journaux sans données personnelles (UUID et référence seulement) ;
- conséquence de la passerelle factice active hors dev (accepté par l'humain pour la préproduction de démonstration) : n'importe quel client peut « payer » ses propres commandes. Vérifier la présence permanente du bandeau « Paiement simulé — aucun débit réel » ;
- annulation d'office sur rupture : un client ne peut pas faire annuler la commande d'un tiers (voter `PAY` avant tout traitement).

## Lot 9 — Vérification (`verificateur`)

```
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/
docker compose exec php php bin/console workflow:dump order_process
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console doctrine:schema:validate
docker compose exec php php bin/console doctrine:fixtures:load -n
docker compose exec php vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec php vendor/bin/php-cs-fixer fix --dry-run --diff
docker compose exec php php bin/phpunit
```

Contrôles de revue :

- `grep -rn -- '->setStatus(' src/` vide (hors déclaration) ;
- aucun `float` ;
- aucun `|raw` ;
- aucun `#[IsCsrfTokenValid]` ;
- aucun `WorkflowInterface::apply()` hors `OrderWorkflow` ;
- aucune entité dans un contexte de `TemplatedEmail`.

## Lot 10 — Documentation (`redacteur-docs`)

- `docs/architecture/database-schema.md` :
  - §3.7 `orders` : trois colonnes, `uniq_orders_payment` ;
  - §4 : deux `CHECK`.
- Note courte sur le worker et Mailpit dans `docs/devops/docker-setup.md` (à créer) : démarrage, redémarrage après une modification, `messenger:failed:show` / `retry`.

---

## Alternatives écartées (résumé ; détail dans l'ADR 0004)

- Laisser l'`UPDATE` conditionnel échouer et attraper l'exception : l'EntityManager serait fermé et l'`Order` serait `paid` en mémoire seulement. On préfère un pré-contrôle sous `FOR UPDATE`, l'`UPDATE` restant le filet.
- Contrôle du stock dans une garde `guard.pay` : verrous posés à chaque `can()` ou `enabledTransitions()`, et ruptures non transportables.
- Rupture au paiement : commande laissée en `pending_payment` (recommandation initiale) : **écartée par l'humain** au profit de l'annulation d'office.
- Annulation sur rupture dans une transaction séparée (`CustomerOrderCanceller`) : le verrou serait relâché entre le constat et l'annulation, et il faudrait tout revérifier.
- Annulation après déclenchement du filet `completed.pay` : l'EntityManager est fermé, et `resetManager()` en cours de requête est fragile.
- `recordPayment()` appelé par le handler hors transition : une commande pourrait devenir `paid` sans trace.
- Entité `Payment` / `PaymentAttempt` : superflue pour le factice, à reconsidérer avec Stripe.
- Email synchrone dans `completed.pay` : un rollback ultérieur laisserait partir l'email, et une panne SMTP bloquerait le paiement. Email envoyé par le handler après commit : contraire à CLAUDE.md §4.4, et l'email peut être perdu.
- Rendu Twig de l'email dans la transaction : une erreur de gabarit bloquerait les paiements. Le rendu se fait dans le worker, avec un contexte scalaire.
- Transport `in-memory` en test : il ignore les rollbacks, et fausserait les tests « rupture = pas d'email ».
- Trois routes POST (une par bouton) : on garde un seul formulaire, un seul jeton et un champ `scenario` validé par enum.
- `GET` qui démarre le paiement : avec Stripe, un `GET` créerait une session externe (préchargement, robots). On passe par un `POST` + CSRF.
- Paramètre `PAYMENT_GATEWAY` et fabrique dès maintenant : une seule implémentation, donc un simple alias suffit.

## Réponses de l'humain (2026-12-05)

1. **Rupture au paiement : annulation d'office** (contraire à la recommandation initiale, qui gardait `pending_payment`) :
   - `cancel` est appliquée dans la transaction du pré-contrôle, sous le verrou de la commande, sans exception (lot 2.2, étape 4) ;
   - l'issue est `OutOfStock`, au sens « commande annulée » ;
   - un flash d'erreur par rupture s'affiche, puis « Votre commande … a été annulée. Aucun montant n'a été débité. », avec redirection vers le détail de la commande ;
   - aucune garde n'est modifiée ;
   - le filet `completed.pay` n'annule pas (rollback seulement) : la prochaine tentative passe par le handler, qui annule.
   - **Email d'annulation : non à l'étape 10** (recommandation, l'email n'étant pas exigé). Le client voit le résultat immédiatement, et aucune autre annulation n'envoie d'email. À ajouter avec Stripe (résultat par webhook, hors présence du client) par un écouteur `completed.cancel` lisant `cancel_reason`, déjà transmis.
2. **Produit dépublié mais stock suffisant : vente honorée.**
3. **Paiement factice hors dev** (préproduction de démonstration) : **oui**, avec le bandeau permanent « Paiement simulé — aucun débit réel ».
4. **Emails en dev** : service Docker `worker` (lot 5), Messenger `async`.
5. **Expéditeur** : paramètre configurable `app.mailer.sender` (variable `MAILER_SENDER`), défaut `Instruments de musique <boutique@example.test>`. Un vrai domaine (SPF / DKIM) sera à fixer avant une préproduction publique.

Les autres points restent ouverts, hors étape :

- remboursement (`refund`) et restitution de stock ;
- traitement des encaissements orphelins avec Stripe (remboursement automatique ou capture différée), qui inclut désormais les annulations d'office après encaissement ;
- email d'annulation (avec Stripe) ;
- facture PDF et numérotation des factures (ADR 0002).
