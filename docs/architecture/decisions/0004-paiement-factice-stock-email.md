# 0004 — Paiement : passerelle abstraite, paiement factice, stock au paiement, email de confirmation

- **Date :** 2026-12-05
- **Statut :** proposé — complète l'[ADR 0003](0003-commande-workflow-checkout-rgpd.md) ; les points marqués « à trancher » sont listés en fin de document
- **Plan d'implémentation :** [`docs/architecture/plans/etape-10-paiement.md`](../plans/etape-10-paiement.md)

## Contexte

Étape 10 de `PLAN.md`. À l'issue de l'étape 9, une commande naît au statut `pending_payment` (numéro attribué), et le workflow `order_process` sait appliquer `pay`, mais :

- rien ne déclenche `pay` (pas de passerelle, pas de `FakePaymentController`) ;
- le stock n'est ni contrôlé ni décrémenté au paiement. L'ADR 0003 §6 a fixé le principe, confirmé par l'humain : **contrôle au paiement, sans réservation**, garanti par `UPDATE product SET stock = stock - :q WHERE slug = :s AND stock >= :q` dans la transaction de `pay` ;
- aucun email n'est envoyé. CLAUDE.md §4.4 impose un `EventSubscriber` sur `workflow.order_process.completed.pay` pour le stock **et** l'email ;
- la commande ne garde aucune trace du paiement (`paymentReference` : point ouvert du modèle).

Contraintes déjà établies :

- toute transition passe par `App\Order\OrderWorkflow`, dans une transaction qui contient aussi le `flush()` (ADR 0003 §2) ;
- Doctrine ORM 3 **ferme l'EntityManager** sur toute exception levée dans `wrapInTransaction()`. Les cas métier attendus doivent donc être traités sans exception (modèle de `CustomerOrderCanceller` et `CancellationResult`) ;
- `SendEmailMessage` est routé vers le transport `async` (`doctrine://default`). L'insertion dans `messenger_messages` se fait sur la connexion par défaut, donc **dans la transaction en cours** ;
- vérifié dans `vendor/` (Symfony 7.4) : `Workflow::apply()` déclenche `transition` (marquage encore `pending_payment`), puis `enter`, puis `setMarking()`, puis `completed`. `TransitionEvent` et `CompletedEvent` exposent le contexte de `apply()` (`getContext()`) ;
- vérifié dans `vendor/` : avec un bus, `Mailer::send()` sérialise le `TemplatedEmail` **non rendu** (gabarits et contexte). Le rendu Twig a lieu dans le worker. Le contexte de l'email doit donc être sérialisable : ni entité ni proxy Doctrine.

## Décision

### 1. Passerelle abstraite et point d'entrée unique du résultat

- `App\Payment\PaymentGatewayInterface` ne couvre que ce qui dépend de la passerelle **au départ** du paiement :
  - `getName(): string` : identifiant court stocké en base (`fake`, plus tard `stripe`) ;
  - `start(Order $order): string` : URL vers laquelle envoyer le client. Aucune écriture en base de notre côté.
- Le **retour** du paiement arrive par un canal propre à chaque passerelle :
  - le `FakePaymentController` pour la passerelle factice ;
  - un consommateur `#[AsRemoteEventConsumer]` du composant `Webhook` pour Stripe, plus tard.

  Chaque canal le convertit en un objet neutre, `App\Payment\PaymentResult` (`final readonly` : passerelle, UUID de la commande, statut `PaymentStatus` `Succeeded` / `Declined` / `Abandoned`, référence de transaction, message). Il le remet ensuite à **un seul service**, `App\Payment\PaymentResultHandler::handle()`.
- Les contrôleurs du tunnel (`CheckoutController`, `PaymentController`) ne connaissent que l'interface. La passerelle active est fixée par **un alias de service** (`#[AsAlias(PaymentGatewayInterface::class)]` sur `FakePaymentGateway`). Passer à Stripe revient à déplacer cet alias, ou à le faire choisir par variable d'environnement quand il y aura deux implémentations. Aucun contrôleur existant n'est modifié.
  - *Écarté pour l'instant — paramètre `PAYMENT_GATEWAY` et fabrique* : avec une seule implémentation, ce serait de la configuration morte.
- Le `FakePaymentController` *est* l'interface utilisateur de la passerelle factice. Il répond **404** si la passerelle active n'est pas `FakePaymentGateway`.

### 2. Traitement du résultat : verrou, pré-contrôle du stock, résultat sans exception

`PaymentResultHandler::handle(PaymentResult): PaymentHandling` renvoie un `enum PaymentOutcome`, accompagné des ruptures éventuelles. Il ne lève **aucune exception pour les cas attendus**, ce qui laisse l'EntityManager ouvert.

- **`Abandoned`** : délégué à `CustomerOrderCanceller::cancel()`, qui ouvre sa propre transaction et verrouille la commande. Les issues `Cancelled`, `AlreadyCancelled` et `NotCancellable` sont reprises telles quelles.
- **`Declined`** : la commande est relue sous verrou, mais rien ne change. Elle reste `pending_payment`. Issue `Declined`, ou `AlreadyPaid` / `NotPayable` selon le statut relu. L'échec est journalisé ; aucune table de tentatives n'est créée.
- **`Succeeded`**, dans **une seule transaction** :
  1. `refresh($order, PESSIMISTIC_WRITE)`. Cela sérialise le paiement avec l'annulation (`CustomerOrderCanceller`), l'anonymisation de compte (`AccountAnonymizer`) et un double clic ;
  2. statut `paid`, `shipped` ou `refunded` → `AlreadyPaid`, sans écriture. C'est l'idempotence : double clic, ou webhook rejoué. Si la référence de transaction diffère, un avertissement est journalisé (double encaissement à rembourser, cas réel avec Stripe) ;
  3. `!OrderWorkflow::can($order, Pay)` → `NotPayable`. Cela couvre une commande annulée ou dont les adresses sont anonymisées (garde `guard.pay` existante, inchangée) ;
  4. **pré-contrôle du stock sous verrou** : `SELECT slug, stock FROM product WHERE slug IN (…) ORDER BY slug FOR UPDATE`. Les quantités sont regroupées par produit. On verrouille par slug croissant, pour éviter les interblocages entre deux paiements qui partagent des produits. Une ligne dont le produit a été supprimé (`OrderItem.product` à `NULL`) compte comme une rupture. En cas de rupture, l'issue est `OutOfStock` avec la liste des ruptures. La commande **reste `pending_payment`**, conformément à l'ADR 0003 §6. Aucune exception : la transaction se valide sans aucune écriture, et les verrous sont relâchés ;
  5. `OrderWorkflow::apply($order, Pay, ['payment' => $result])` → `Paid`.
- Le pré-contrôle ne remplace pas l'`UPDATE` conditionnel, il le rend infaillible dans le chemin nominal. Les lignes `product` restent verrouillées jusqu'au commit, donc l'`UPDATE … WHERE stock >= q` du subscriber réussit forcément. Si un autre code appelle `OrderWorkflow::transition($order, Pay, …)` sans passer par le handler, l'`UPDATE` reste le dernier filet. Il lève alors `InsufficientStockException` : rollback complet, EntityManager fermé, erreur 500. C'est acceptable, car ce chemin n'est pas nominal.
- *Écarté — laisser l'`UPDATE` échouer et attraper l'exception (ADR 0003, « Conséquences »)* : l'EntityManager serait fermé au milieu de la requête. Il faudrait `resetManager()` pour afficher ou journaliser quoi que ce soit, et un `Order` resterait en mémoire au statut `paid` sans l'être en base.
- *Écarté — contrôle du stock dans une garde `guard.pay`* : les gardes sont aussi évaluées par `can()` et `enabledTransitions()` (affichage, futur back-office). Un `SELECT … FOR UPDATE` dans une garde poserait des verrous en lecture de page. Et un refus de garde ne transporte pas proprement la liste des ruptures.

### 3. Enregistrement du paiement : par le contexte de la transition

- `pay` exige un `PaymentResult` (statut `Succeeded`, même UUID de commande) dans le contexte, sous la clé `PaymentResult::CONTEXT_KEY` (`'payment'`).
- L'écouteur `OrderPaymentRecorder`, sur `workflow.order_process.transition.pay`, appelle `Order::recordPayment($gateway, $reference, $paidAt)`. Le marquage est encore `pending_payment` à ce moment. Sans contexte valide, l'écouteur lève une `\LogicException`.
- Résultat : **aucune commande ne peut devenir `paid` sans trace du paiement**, quel que soit l'appelant (handler, `DemoStory`, aides de test, futur back-office).
- `OrderWorkflow::apply()` refuse aussi les clés de contexte `workflow_disable_*`, qui permettraient de sauter `completed.pay` et donc le stock et l'email.
- *Écarté — `recordPayment()` appelé par le handler avant `apply()`* : un appel direct à `transition(Pay)` produirait une commande payée sans référence.

### 4. Schéma : `payment_gateway`, `payment_reference`, `paid_at`

Une migration ajoute à `orders` :

| Colonne | Type | Nul | Rôle |
|---|---|---|---|
| `payment_gateway` | `VARCHAR(20)` | oui | `fake`, plus tard `stripe` : indique où rembourser |
| `payment_reference` | `VARCHAR(64)` | oui | identifiant de transaction de la passerelle (`FAKE-<ULID>` ; Stripe : `pi_…`) |
| `paid_at` | `DATETIME` (immutable) | oui | horodatage du paiement (comptabilité, affichage) |

- Index unique `uniq_orders_payment (payment_gateway, payment_reference)`. MariaDB accepte plusieurs `NULL`. Une même transaction ne peut pas payer deux commandes.
- `CHECK` écrits à la main dans la migration (testés, puisque `app_test` est construite par les migrations) :
  - `chk_orders_payment_complete` : les trois colonnes sont toutes nulles ou toutes renseignées ;
  - `chk_orders_paid_status` : `paid_at IS NOT NULL` si et seulement si `status IN ('paid', 'shipped', 'refunded')`.
- Les données de paiement ne sont **pas** anonymisées par le RGPD : elles ne sont pas personnelles et relèvent de la pièce comptable. Le critère « jamais payée » de la purge (ADR 0003 §12) reste fondé sur le statut, sans changement.
- *Écarté — entité `Payment` / `PaymentAttempt` (une ligne par tentative)* : utile avec Stripe (plusieurs PaymentIntents, remboursements partiels), superflu pour le paiement factice. À reconsidérer au passage à Stripe.

### 5. Subscriber `completed.pay` : stock puis email

`App\EventSubscriber\OrderPaidSubscriber` écoute `workflow.order_process.completed.pay` avec deux méthodes ordonnées par priorité :

1. `withdrawStock` (priorité 10) : `StockKeeper::withdraw($order)`, un `UPDATE` conditionnel par produit (DBAL). 0 ligne modifiée → `InsufficientStockException` (voir §2, filet seulement) ;
2. `sendConfirmation` (priorité 0) : `OrderConfirmationMailer::send($order)`. Le `TemplatedEmail` part vers le transport `async` Doctrine, et la ligne `messenger_messages` est insérée **dans la transaction de `pay`**.

C'est un *outbox* transactionnel sans code supplémentaire. Si `pay` est annulée, l'email l'est aussi. Si `pay` est validée, l'email est garanti, puis remis par le worker **après le commit**.

- Le contexte du `TemplatedEmail` ne contient **que des scalaires et des tableaux** : numéro, prénom, lignes (nom figé, quantité, total TTC en centimes), totaux, adresse de livraison figée, URL absolue de la commande. Le rendu (et le filtre `money`) a lieu dans le worker. Une erreur de gabarit ne bloque donc jamais un paiement : elle part en reprise, puis dans le transport `failed`.
- L'URL absolue est générée au moment de l'envoi (`UrlGeneratorInterface::ABSOLUTE_URL`). Hors HTTP (fixtures), elle s'appuie sur `DEFAULT_URI`, à régler sur `http://localhost:8000` en dev.
- En dev, un service Docker `worker` (`messenger:consume async`) remet les emails à Mailpit. Sans worker, les emails restent dans `messenger_messages`.
- *Écarté — envoi synchrone dans `completed.pay`* : un rollback ultérieur laisserait partir un email pour une commande non payée, et une panne SMTP ferait échouer le paiement.
- *Écarté — envoi après commit par le handler (hors subscriber)* : contraire à CLAUDE.md §4.4, et un email serait perdu si le processus s'arrêtait entre le commit et l'envoi.
- *Écarté — transport `in-memory` en test* : il ignore les rollbacks, si bien que les tests « rupture = pas d'email » seraient faux. Les tests gardent le transport Doctrine et comptent les lignes de `messenger_messages`.

### 6. Tunnel et accès

- Nouveau droit `OrderVoter::PAY` (`ORDER_PAY`), réservé au propriétaire : un administrateur ne paie pas à la place du client. Un refus donne une 404. Comme pour `CANCEL`, le voter ne regarde pas le statut : le handler le vérifie sous verrou.
- Après confirmation, le checkout redirige vers `GET /commande/{id}/paiement` : récapitulatif, alerte non bloquante si le stock semble insuffisant, bouton « Payer ». Le bouton envoie un `POST` (CSRF) qui appelle `PaymentGatewayInterface::start()` puis redirige (303) vers l'URL obtenue. En factice, c'est `GET /commande/{id}/paiement-factice`. Ce `POST` évite qu'un `GET` déclenche un effet externe, comme la création d'une session Stripe.
- La page factice propose trois boutons dans un seul formulaire `POST` (champ `scenario`, CSRF propre à la commande, `CsrfProtectedTrait`). « Échec » ramène à `GET /commande/{id}/paiement` (« retour au checkout », CLAUDE.md §4.5) avec un message flash.
- Un bandeau « Paiement simulé — aucun débit réel » est toujours affiché sur la page factice.

## Conséquences

- Une commande `paid` porte toujours `payment_gateway`, `payment_reference` et `paid_at` (garanti par l'écouteur `transition.pay` et par les `CHECK`). Les aides de test et `DemoStory` qui appliquent `pay` doivent fournir un `PaymentResult`.
- Le stock d'un produit ne baisse qu'au paiement. Deux commandes `pending_payment` peuvent viser le même dernier exemplaire. La première payée l'obtient, la seconde reçoit `OutOfStock` et reste `pending_payment` : le client peut l'annuler, ou la payer après réassort.
- Les paiements qui partagent un produit sont sérialisés sur les lignes `product` le temps de leur transaction. Le verrouillage par slug croissant évite les interblocages.
- Avec une vraie passerelle qui encaisse avant notre transaction, `OutOfStock`, `NotPayable` (commande annulée entre-temps) ou un double encaissement imposent un remboursement. Ces cas sont journalisés en avertissement. Leur traitement (remboursement automatique, ou capture différée : autoriser, puis capturer seulement après `Paid`) sera décidé au passage à Stripe.
- Les emails exigent un worker Messenger : service `worker` dans `compose.yaml` en dev, et supervision à prévoir en préproduction.
- `refund` ne restitue pas le stock (retour physique à constater d'abord) : hors périmètre.
- Une migration, avec deux `CHECK` écrits à la main ; `database-schema.md` est à mettre à jour.

## À trancher par l'humain

1. Rupture au paiement : la commande reste `pending_payment` (recommandé, conforme à l'ADR 0003), ou elle est annulée automatiquement ?
2. Produit dépublié entre la commande et le paiement : honorer la vente si le stock suffit (recommandé), ou refuser ?
3. Paiement factice autorisé hors dev (préproduction de démonstration), avec bandeau : oui (recommandé, c'est le but de la sandbox) ?
4. Worker Messenger en service Docker `worker` (recommandé), ou transport `sync` en dev ?
5. Adresse d'expédition des emails (`MAILER_SENDER`, valeur par défaut proposée : `Instruments de musique <boutique@example.test>`).
