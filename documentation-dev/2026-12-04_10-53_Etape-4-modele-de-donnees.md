# Étape 4 — Modèle de données

- **Date** : 2026-12-04 10:53
- **Branche** : feature/04-datas-models

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, contrôle du mapping Vich `products` et de `priceInCents`, rédaction de la fiche, mise à jour de MEMORY.md et PLAN.md |
| architecte | opus | conception du schéma : `docs/architecture/database-schema.md`, ADR 0001, décisions dans MEMORY.md ; OK |
| dev-symfony | sonnet | enum `OrderStatus`, 8 entités, 8 repositories, mappings Vich ; OK |
| migrations | sonnet | migration initiale générée, relue, complétée (CHECK `chk_menu_item_single_target`), appliquée, `down` testé ; OK |
| verificateur | haiku | lints, `schema:validate`, `migrations:status`, fixtures, conformité CLAUDE.md : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/architecture/database-schema.md` — créé (déjà committé : « create docs folder »)
- `docs/architecture/decisions/0001-modele-de-donnees.md` — créé (déjà committé)
- `src/Enum/OrderStatus.php` — créé
- `src/Entity/InstrumentFamily.php` — créé
- `src/Entity/Instrument.php` — créé
- `src/Entity/Menu.php` — créé
- `src/Entity/MenuItem.php` — créé
- `src/Entity/Product.php` — créé
- `src/Entity/User.php` — créé
- `src/Entity/Order.php` — créé
- `src/Entity/OrderItem.php` — créé
- `src/Repository/InstrumentFamilyRepository.php` — créé
- `src/Repository/InstrumentRepository.php` — créé
- `src/Repository/MenuRepository.php` — créé
- `src/Repository/MenuItemRepository.php` — créé
- `src/Repository/ProductRepository.php` — créé
- `src/Repository/UserRepository.php` — créé
- `src/Repository/OrderRepository.php` — créé
- `src/Repository/OrderItemRepository.php` — créé
- `config/packages/vich_uploader.yaml` — modifié
- `migrations/Version20261204095210.php` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié

## Résumé des changements

- Slugs `VARCHAR(150)` comme PK (setter à usage unique), UUIDv7 (`BINARY(16)` sur MariaDB 11.4) pour `User` et `Order`, `INT AUTO_INCREMENT` pour `MenuItem` et `OrderItem` ; table `orders`.
- Montants, stock et quantités en `INT UNSIGNED` (suffixe `InCents`), aucun `float`.
- `MenuItem` : trois cibles nullables, « exactement une » garantie par `Assert\Callback` et par un `CHECK` SQL ajouté à la main dans la migration (testé : insertion sans cible rejetée).
- `OrderItem` immuable (`readOnly`, propriétés `readonly`, fabrique `fromProduct()` qui ajoute la ligne à la commande et recalcule le total).
- `Order.status` en `enumType` `OrderStatus` ; `setStatus()` `@internal`, réservé au `MethodMarkingStore` (appelé nulle part ailleurs).
- Mappings Vich `products` (fichiers conservés pour les snapshots), `families`, `instruments`.
- Écarts signalés par `dev-symfony` : `User::eraseCredentials()` vide (exigé par `UserInterface`), `Stringable` sur toutes les entités à slug, `setUrl('')` → `null` dans `MenuItem`.
- `messenger_messages` créée par la migration (transport Doctrine configuré).

## Raison

Étape 4 de PLAN.md : poser le modèle de données conforme à CLAUDE.md §4 avant les données de démo (étape 5).

## Vérification

`verificateur` : **OK** (lint:container, lint:twig, lint:yaml, PHPUnit sans test, `doctrine:schema:validate` mapping + sync OK, 0 migration en attente, `doctrine:fixtures:load -n`, HTTP 404 attendu, `strict_types` sur les 18 fichiers PHP, aucun `float`, aucun appel à `setStatus()`). Contre-vérification de la session principale : mapping Vich `products` bien en `delete_on_update/remove: false` ; `Product::priceInCents` nullable côté PHP seulement (colonne NOT NULL + `Assert\NotNull`), conforme au document.

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise, Points ouverts) ; décisions ajoutées par `architecte`.

## Message de commit proposé

```
feat: entités du modèle de données, mappings Vich et migration initiale
```
