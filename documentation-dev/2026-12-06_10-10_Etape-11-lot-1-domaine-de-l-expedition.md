# Étape 11 — lot 1 : domaine de l'expédition

- **Date** : 2026-12-06 10:10
- **Branche** : feature/11-back-office-esayadmin

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration, rédaction de la fiche |
| dev-symfony | sonnet (Sonnet 5.5) | lot 1 du plan `etape-11-back-office.md` (§1.1 à 1.3), fait |
| verificateur | haiku | vérification ciblée (`tests/Unit`, lints, PHPStan, php-cs-fixer, schéma) : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Shipping/Carrier.php` — créé
- `src/Shipping/ShipmentDetails.php` — créé
- `src/EventSubscriber/OrderShipmentRecorder.php` — créé
- `src/Entity/Order.php` — modifié
- `src/EventSubscriber/OrderWorkflowGuardSubscriber.php` — modifié
- `tests/Support/CreeDesCommandes.php` — modifié
- `tests/Unit/Shipping/ShipmentDetailsTest.php` — créé
- `tests/Unit/OrderTest.php` — modifié
- `tests/Unit/Order/OrderWorkflowGuardSubscriberTest.php` — modifié
- `documentation-dev/2026-12-06_10-10_Etape-11-lot-1-domaine-de-l-expedition.md` — créé

## Résumé des changements

- `enum Carrier` (bpost, PostNL, DHL, UPS, Colissimo, Mondial Relay, autre) avec libellés ; `trackingUrl()` renvoie `null` (liens non confirmés, `@phpstan-ignore return.unusedType` ciblé).
- `ShipmentDetails` (`final readonly`, clé de contexte `shipment`) : numéro normalisé et validé `^[A-Z0-9][A-Z0-9-]{3,39}$`.
- `Order` : `carrier`, `trackingNumber`, `shippedAt`, `recordShipment()` (statut `paid` seulement, une fois) ; `anonymizeAddresses()` efface le numéro de suivi.
- `OrderShipmentRecorder` (`transition.ship`) exige un `ShipmentDetails` dans le contexte (`LogicException` sinon).
- Garde `guard.ship` : refus si les adresses sont anonymisées.
- `CreeDesCommandes` fournit un `ShipmentDetails` pour `ship`.
- Écart au plan : `OrderWorkflowGuardSubscriberTest` adapté (3 gardes écoutées) avec 2 tests de `guardShip`.

## Raison

Plan de l'étape 11, lot 1 (ADR 0005 §14) : poser le domaine de l'expédition suivie avant la migration (lot 2) et les services de l'admin (lot 3).

## Vérification

`verificateur` : **OK** — `tests/Unit` 182 tests / 3315 assertions, `lint:container` / `lint:twig` / `lint:yaml` OK, PHPStan OK, php-cs-fixer 0 fichier. `doctrine:schema:validate` : base désynchronisée uniquement sur les 3 colonnes de `orders` (attendu, lot 2). Tests d'intégration et fonctionnels appelant `ship` cassés **attendus** jusqu'aux lots 2 et 4 (non lancés).

## Mémoire

Inchangé.

## Message de commit proposé

```
feat: domaine de l'expédition (Carrier, ShipmentDetails, Order::recordShipment, garde et écouteur ship)
```
