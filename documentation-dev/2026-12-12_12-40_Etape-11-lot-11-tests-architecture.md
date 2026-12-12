# Étape 11, lot 11 — tests complémentaires et garde-fous d'architecture

- **Date** : 2026-12-12 12:40
- **Branche** : feature/11-lot-11

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration, rédaction de la fiche et du point de reprise |
| testeur | sonnet (Sonnet 5.5) | 13 tests d'architecture (`AdministrationArchitectureTest`) + outil `CodeSource`, retrait du bloc `when@test` ; relecture des tests des lots 1 à 10 sans trou évident ; `tests/Unit` (210), `tests/Integration/Admin` (35), `tests/Functional/Admin` (118) OK |
| verificateur | haiku (Haiku 5.5) | **OK** : linters (conteneur, Twig, YAML), PHPStan, php-cs-fixer, suite PHPUnit complète (757 tests, 5280 assertions, 35 min 36 s) |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `tests/Unit/Architecture/CodeSource.php` — créé
- `tests/Unit/Architecture/AdministrationArchitectureTest.php` — créé
- `config/services.yaml` — modifié
- `documentation-dev/2026-12-12_12-40_Etape-11-lot-11-tests-architecture.md` — créé
- `.claude/MEMORY.md` — modifié

Les trois premiers fichiers ont été commités par l'humain dans `8bd7738`.

## Résumé des changements

- `CodeSource` : parcourt `src/` avec `token_get_all` et retire commentaires et docblocs avant recherche (sinon faux positifs : `EuroCentsType` cite « MoneyType », `CsrfProtectedTrait` cite `#[IsCsrfTokenValid]`).
- `AdministrationArchitectureTest` vérifie :
  - `OrderTransition::Ship` seulement dans `Admin/AdminOrderTransitioner.php`, `Pay` seulement dans `Payment/PaymentResultHandler.php`, `Refund` absent de `Controller/Admin` et `Admin` ;
  - `->recordShipment(`, `->setStockLevel(`, `->setRoles(` seulement dans les fichiers prévus (`setRoles` : sous-ensemble autorisé, `Entity/User.php` ne l'appelle pas) ;
  - `->setStock(` et `->setStatus(` absents de `Controller/Admin` ;
  - aucun `MoneyField`, `MoneyType`, `IsCsrfTokenValid` ;
  - `#[IsGranted('ROLE_ADMIN')]` sur chaque classe de `Controller/Admin` (réflexion) ;
  - seuls `OrderConfirmationMailer` et `OrderShippedMailer` utilisent `MailerInterface` / `TemplatedEmail` ;
  - point ouvert **I3** : aucun `apply|transition|can($x, 'pay'|'ship'|'refund')` littéral.
- Bloc `when@test` retiré de `config/services.yaml` : les quatre services sont désormais injectés par les CRUD, le conteneur de test les expose sans configuration.
- Test optionnel de concurrence (ajustement de stock pendant un `FOR UPDATE` de paiement) non écrit : il exige deux processus comme `PaiementConcurrenceTest`.

## Raison

Lot 11 du plan `docs/architecture/plans/etape-11-back-office.md` : garde-fous d'architecture du back-office et retrait de la configuration de test provisoire (lot 3).

## Vérification

`verificateur` : **OK** — 757 tests, 5280 assertions, aucune dépréciation ni warning ; PHPStan sans erreur ; php-cs-fixer 0 fichier à corriger.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Points ouverts » (bloc `when@test` soldé, I3 couvert, durée de la suite).

## Message de commit proposé

```
docs: fiche du lot 11 (étape 11) et point de reprise
```
