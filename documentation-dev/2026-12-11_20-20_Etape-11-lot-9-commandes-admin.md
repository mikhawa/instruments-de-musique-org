# Étape 11, lot 9 — commandes : lecture seule, expédition, annulation (back-office)

- **Date** : 2026-12-11 20:20
- **Branche** : feature/11-lot-5-admin

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration, rédaction de la fiche et du point de reprise |
| dev-symfony | sonnet (Sonnet 5.5) | CRUD `Order` en lecture seule, actions « Expédier » et « Annuler la commande », gabarits, 18 tests ; `tests/Functional/Admin` OK (103 tests) |
| verificateur | haiku (Haiku 5.5) | **OK** : linters, PHPStan, php-cs-fixer, règles du projet, suite PHPUnit complète (730 tests) |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `src/Controller/Admin/OrderCrudController.php` — créé
- `src/Form/Admin/ShipmentData.php` — créé
- `src/Form/Admin/ShipmentFormType.php` — créé
- `templates/admin/order/detail.html.twig` — créé
- `templates/admin/order/ship.html.twig` — créé
- `templates/admin/action/post_csrf.html.twig` — créé
- `src/Controller/Admin/DashboardController.php` — modifié
- `tests/Functional/Admin/CommandeAdminTest.php` — créé
- `documentation-dev/2026-12-11_20-20_Etape-11-lot-9-commandes-admin.md` — créé
- `.claude/MEMORY.md` — modifié

Les fichiers de code, de gabarit et de test ont été commités par l'humain dans `aaf2ca9`.

## Résumé des changements

- `/admin/commandes` (`OrderCrudController`, `#[AdminRoute]`, `#[IsGranted('ROLE_ADMIN')]`) : `NEW` / `EDIT` / `DELETE` / `BATCH_DELETE` désactivées, aucun champ de formulaire ; index trié par date décroissante, paniers exclus, recherche sur numéro / email / nom, filtres statut / dates / client ; colonnes calculées en `TextField` + `formatValue`.
- Détail (`templates/admin/order/detail.html.twig`) : bandeau « Paiement simulé », lignes figées (lien produit ou « produit supprimé »), montants par `money`, récapitulatif de TVA, adresses ou date d'anonymisation, bloc expédition (« effacé (RGPD) »). Aucun `|raw`.
- « Expédier » (`/{entityId}/expedier`, GET|POST) : refus par flash + 303 si `canShip()` est faux (adresses anonymisées ou statut) ; `ShipmentFormType` (jeton `admin-expedition-<uuid>`, 422 si invalide) → `AdminOrderTransitioner::ship()` ; flash distinct sans email si le compte est anonymisé.
- « Annuler la commande » (POST seul, 405 en GET) : `denyUnlessCsrfValid()` (jeton `admin-commande-annuler-<uuid>`, 403) → `AdminOrderTransitioner::cancel()`.
- Gabarit d'action générique `post_csrf.html.twig` (préfixe du jeton et texte de confirmation passés en attributs `data-csrf-prefix` / `data-confirm`), réutilisable au lot 10.
- Menu du tableau de bord : entrée « Commandes » activée.
- Écarts / points à connaître : écriture directe (`edit`, `new`, `delete`) testée en acceptant 403, 404 ou 405 avec base inchangée (code exact non relevé) ; la route de détail d'un panier n'est pas testée (aucun panier n'est persisté, ADR 0003).
- Aucune migration ; services des lots 1 à 4 réutilisés sans modification.

## Raison

Lot 9 de l'étape 11 (plan `docs/architecture/plans/etape-11-back-office.md`, ADR 0005 §14) : consulter, expédier et annuler les commandes depuis l'admin, sans contourner le workflow.

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig` (38 fichiers), `lint:yaml` (33 fichiers), PHPStan (231 fichiers, 0 erreur), php-cs-fixer (0 fichier à corriger sur 241), règles `strict_types` / `float` / `MoneyField` / `setStatus` / `|raw` / transitions (`ship` et `cancel` via `AdminOrderTransitioner` seulement) ; **suite PHPUnit complète OK : 730 tests, 5159 assertions, 27 min 18 s**, sans blocage.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » (lot 9 fait, prochain lot 10).

## Message de commit proposé

```
docs: fiche du lot 9 (étape 11) et point de reprise
```
