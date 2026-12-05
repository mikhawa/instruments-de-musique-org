# Étape 10 — lots 1, 1 bis et 2 : traces du paiement, migration, domaine du paiement

- **Date** : 2026-12-05 20:37
- **Branche** : feature/10-paiement-factice

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, rédaction de la fiche, point de reprise |
| dev-symfony | sonnet | lot 1 : traces du paiement sur `Order` et `recordPayment()` — OK |
| migrations | sonnet | lot 1 bis : migration (3 colonnes, index unique, 2 `CHECK` manuels), appliquée en dev, aller-retour OK |
| verificateur | haiku | lots 1 + 1 bis : **ÉCHEC** (13 erreurs PHPUnit sur 378, toutes dues au `CHECK chk_orders_paid_status`) |
| dev-symfony | sonnet | lot 2 : domaine du paiement + correction de l'aide de test et des appels directs à `Pay` — OK |
| verificateur | haiku | lots 1 à 2 : **OK** |

**Échecs et reprises** : le premier passage de `verificateur` a échoué (attendu en partie) : `tests/Support/CreeDesCommandes.php` appliquait `pay` sans date de paiement, refusé par le nouveau `CHECK`. Le plan (§0.4) ne citait que deux fichiers ; l'aide de test touchait en fait 13 tests dans 7 fichiers. Correction faite au lot 2, dont les ajustements de `OrderWorkflowTest` et `AnonymizeOrderAddressesCommandTest` (avancés du lot 7). Les lots 1 / 1 bis et une partie du lot 2 ont été commités par l'humain en cours de route (`2cf8c5a`, `72370c2`).

## Fichier(s) modifié(s)

- `src/Entity/Order.php` — modifié
- `migrations/Version20261205192409.php` — créé
- `src/Payment/PaymentGatewayInterface.php` — créé
- `src/Payment/PaymentStatus.php` — créé
- `src/Payment/PaymentResult.php` — créé
- `src/Payment/PaymentOutcome.php` — créé
- `src/Payment/PaymentHandling.php` — créé
- `src/Payment/PaymentResultHandler.php` — créé
- `src/Payment/Fake/FakePaymentGateway.php` — créé
- `src/Payment/Fake/FakePaymentScenario.php` — créé
- `src/Inventory/StockShortage.php` — créé
- `src/Inventory/StockKeeper.php` — créé
- `src/Inventory/InsufficientStockException.php` — créé
- `src/EventSubscriber/OrderPaymentRecorder.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `src/Order/OrderWorkflow.php` — modifié
- `src/Security/Voter/OrderVoter.php` — modifié
- `tests/Support/CreeDesCommandes.php` — modifié
- `tests/Integration/OrderWorkflowTest.php` — modifié
- `tests/Integration/AnonymizeOrderAddressesCommandTest.php` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-05_20-37_Etape-10-lots-1-a-2-paiement-domaine.md` — créé

## Résumé des changements

- `Order` : `paymentGateway` (20), `paymentReference` (64), `paidAt`, unique `uniq_orders_payment` ; `recordPayment()` (seulement en `pending_payment`, une seule fois), getters sans setter.
- Migration : colonnes + index ; `CHECK chk_orders_payment_complete` (tout ou rien) et `chk_orders_paid_status` (`paid_at` ⇔ paid / shipped / refunded) ; `abortIf` si une commande payée existe déjà ; `down()` symétrique.
- Domaine : `PaymentGatewayInterface`, `PaymentResult` (clé de contexte `payment`), `PaymentStatus`, `PaymentOutcome`, `PaymentHandling`, `PaymentResultHandler::handle()` (verrou, idempotence, pré-contrôle du stock, annulation d'office sur rupture, sans exception), `FakePaymentGateway` (`#[AsAlias]`, référence `FAKE-` + ULID), `FakePaymentScenario`.
- Stock : `StockKeeper` (aperçu sans verrou, `lockAndFindShortages()` en `FOR UPDATE` trié, `withdraw()` filet), `StockShortage`, `InsufficientStockException` ; `ProductRepository` : `findStockLevels`, `lockStockLevels`, `decrementStock` (SQL DBAL).
- `OrderPaymentRecorder` (`transition.pay`) exige un `PaymentResult` réussi pour la commande puis appelle `recordPayment()` ; `OrderWorkflow::apply()` refuse les clés `workflow_disable_*` ; `OrderVoter::PAY` (propriétaire seulement).
- Limites connues : `FakePaymentGateway::start()` lèvera `RouteNotFoundException` tant que la route `app_fake_payment` (lot 4) n'existe pas ; pas encore de décrémentation du stock ni d'email au `pay` (lot 3).

## Raison

Plan `docs/architecture/plans/etape-10-paiement.md` (lots 1, 1 bis, 2) et ADR 0004 : poser la trace du paiement en base avec sa cohérence SQL, et un point d'entrée unique et sans exception pour le résultat d'un paiement.

## Vérification

`verificateur` : **OK** — PHPStan sans erreur, php-cs-fixer 0 fichier, `lint:container` / `lint:twig` / `lint:yaml` OK, `doctrine:schema:validate` synchronisé, PHPUnit 378 tests / 4017 assertions sans erreur. (Premier passage, avant le lot 2 : ÉCHEC, 13 erreurs `CHECK`, voir ci-dessus.)

## Mémoire

`.claude/MEMORY.md` : « Point de reprise ».

## Message de commit proposé

```
feat(paiement): domaine du paiement (PaymentResultHandler, StockKeeper, OrderPaymentRecorder, voter PAY)

Lots 1 à 2 de l'étape 10 : traces du paiement sur Order et migration avec
CHECK de cohérence ; aide de test passerCommande() et appels directs à Pay
fournissent désormais un PaymentResult.
```
