# ADR 0002 (adresses, TVA, port, numérotation, RGPD) et tests du modèle de données

- **Date** : 2026-12-04 12:00
- **Branche** : feature/04-datas-models

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | recueil des décisions utilisateur (6 points métier + 3 points techniques), correction de CLAUDE.md §4.2, mise à jour de MEMORY.md (Points ouverts), orchestration, fiche |
| architecte | opus | ADR 0002 + mise à jour de `database-schema.md` (nouvelles entités, plan §8.2, tests §9) ; OK |
| dev-symfony | sonnet | `Vat`, 7 nouvelles entités, 4 entités modifiées, repositories, `ShippingCostCalculator`, `OrderReferenceGenerator`, paramètre RGPD ; OK |
| migrations | sonnet | `Version20261204101441` : renommages manuels (Doctrine les devinait mal), défauts temporaires, `abortIf`, 2 `CHECK` ; aller-retour et absence de dérive vérifiés ; OK |
| testeur | sonnet | factories Foundry, 154 tests (unitaires, validation, intégration, concurrence) ; Foundry en `reset.mode: migrate` ; intégration bloquée (droits BDD) |
| devops | sonnet | script initdb `GRANT` sur `app_test%` + montage dans `compose.yaml`, README ; OK |
| verificateur | haiku | ÉCHEC : 1 erreur, 1 échec (OrderReferenceGeneratorTest), groupe `concurrence` non détecté, `setStatus()` appelé dans OrderTest |
| testeur | sonnet | corrections des tests (transaction manuelle, pipes non bloquants, attribut `#[Group]`, helper `placerDansLEtat()` via `MethodMarkingStore`) ; OK |
| verificateur | haiku | revérification complète : OK |

**Échecs et reprises** :
- Tests d'intégration non exécutables (utilisateur MariaDB `app` sans droit sur `app_test`) → `devops` (script initdb) ; GRANT sur le volume existant exécuté par l'humain.
- Première passe complète de `verificateur` en ÉCHEC → renvoi à `testeur`. Le test de concurrence échouait à cause du test lui-même (lecture bloquante de stderr dans la boucle d'attente), pas du générateur. Code de production inchangé.

## Fichier(s) modifié(s)

- `CLAUDE.md` — créé ou modifié
- `README.md` — créé ou modifié
- `compose.yaml` — créé ou modifié
- `config/packages/zenstruck_foundry.yaml` — créé ou modifié
- `config/services.yaml` — créé ou modifié
- `docker/mariadb/initdb/01-grant-test.sh` — créé ou modifié
- `docs/architecture/database-schema.md` — créé ou modifié
- `docs/architecture/decisions/0001-modele-de-donnees.md` — créé ou modifié
- `docs/architecture/decisions/0002-adresses-tva-port-numerotation-rgpd.md` — créé ou modifié
- `migrations/Version20261204101441.php` — créé ou modifié
- `src/Entity/Address.php` — créé ou modifié
- `src/Entity/Embeddable/AddressSnapshot.php` — créé ou modifié
- `src/Entity/Order.php` — créé ou modifié
- `src/Entity/OrderItem.php` — créé ou modifié
- `src/Entity/OrderSequence.php` — créé ou modifié
- `src/Entity/OrderShippingVatShare.php` — créé ou modifié
- `src/Entity/Product.php` — créé ou modifié
- `src/Entity/ShippingRate.php` — créé ou modifié
- `src/Entity/ShippingZone.php` — créé ou modifié
- `src/Entity/ShippingZoneCountry.php` — créé ou modifié
- `src/Entity/User.php` — créé ou modifié
- `src/Factory/InstrumentFactory.php` — créé ou modifié
- `src/Factory/InstrumentFamilyFactory.php` — créé ou modifié
- `src/Factory/MenuFactory.php` — créé ou modifié
- `src/Factory/ProductFactory.php` — créé ou modifié
- `src/Factory/UserFactory.php` — créé ou modifié
- `src/Order/OrderReferenceGenerator.php` — créé ou modifié
- `src/Pricing/Vat.php` — créé ou modifié
- `src/Repository/AddressRepository.php` — créé ou modifié
- `src/Repository/OrderSequenceRepository.php` — créé ou modifié
- `src/Repository/OrderShippingVatShareRepository.php` — créé ou modifié
- `src/Repository/ShippingRateRepository.php` — créé ou modifié
- `src/Repository/ShippingZoneCountryRepository.php` — créé ou modifié
- `src/Repository/ShippingZoneRepository.php` — créé ou modifié
- `src/Shipping/ShippingCostCalculator.php` — créé ou modifié
- `src/Shipping/UndeliverableCountryException.php` — créé ou modifié
- `tests/Integration/CommandePersistanceTest.php` — créé ou modifié
- `tests/Integration/OrderReferenceGeneratorTest.php` — créé ou modifié
- `tests/Integration/ShippingCostCalculatorTest.php` — créé ou modifié
- `tests/Integration/SuppressionsEtContraintesTest.php` — créé ou modifié
- `tests/Integration/ValidationUnicitesTest.php` — créé ou modifié
- `tests/Support/Construction.php` — créé ou modifié
- `tests/Support/IntegrationTestCase.php` — créé ou modifié
- `tests/Support/seconde_transaction.php` — créé ou modifié
- `tests/Unit/IdentifiantsEtRolesTest.php` — créé ou modifié
- `tests/Unit/OrderItemTest.php` — créé ou modifié
- `tests/Unit/OrderTest.php` — créé ou modifié
- `tests/Unit/SlugUsageUniqueTest.php` — créé ou modifié
- `tests/Unit/VatTest.php` — créé ou modifié
- `tests/Validation/ValidationTest.php` — créé ou modifié
- `tests/Integration/OrderReferenceGeneratorTest.php` — modifié (correction, non committé)
- `tests/Support/Construction.php` — modifié (correction, non committé)
- `tests/Unit/OrderTest.php` — modifié (correction, non committé)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Décisions utilisateur : carnet `Address` + snapshot des adresses dans `Order` ; prix HT et taux de TVA par produit (points de base) ; arrondi par ligne ; port par zone / pays, soumis à la TVA au prorata des taux du panier ; compte obligatoire ; numéro `CMD-AAAA-NNNNNN` via table compteur verrouillée ; RGPD par anonymisation (commandes conservées, délai paramétrable, 10 ans par défaut).
- Base de test construite par les migrations (Foundry `reset.mode: migrate`) pour embarquer les `CHECK`.
- Reporté aux étapes 7 / 9 : `OrderReferenceSubscriber`, `AccountAnonymizer`, `UserChecker`, `AddressVoter`, commande RGPD.

## Raison

Trancher les points ouverts de l'ADR 0001 avant les données de démo, et couvrir le modèle par des tests.

## Vérification

`verificateur` : **OK** après reprise — PHPUnit 154 tests / 3221 assertions, groupe `concurrence` OK, lints OK, `schema:validate` OK, 2 migrations à jour, `docker compose config -q` OK, `strict_types` sur les 59 fichiers PHP, aucun `float`, aucun appel à `setStatus()`.

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise, À faire, Points ouverts) ; décisions ajoutées par `architecte`.

## Message de commit proposé

```
test: corrections des tests de numérotation (transaction, concurrence) et statut via MethodMarkingStore
```
