# Étape 11, lot 6 : CRUD produits

- **Date** : 2026-12-07 20:38
- **Branche** : feature/11-lot-5-admin

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, relecture rapide du contrôleur, rédaction de la fiche |
| admin-crud | sonnet (surclassé depuis haiku, par cohérence avec le lot 5) | `ProductCrudController`, entrée « Produits » du tableau de bord ; `DeletionGuard` couvrait déjà `Product` |
| testeur | sonnet | `ProduitAdminTest` (9 tests), index produits ajouté à `AccesAdminTest` ; aucun bug trouvé |
| verificateur | haiku | OK : lints, PHPStan, php-cs-fixer, PHPUnit ciblé 315 tests / 3602 assertions |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Controller/Admin/ProductCrudController.php` — créé
- `src/Controller/Admin/DashboardController.php` — modifié
- `tests/Functional/Admin/ProduitAdminTest.php` — créé
- `tests/Functional/Admin/AccesAdminTest.php` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- CRUD produits `/admin/produits` (routes `admin_produits_*`) : `#[AdminRoute]`, `#[IsGranted('ROLE_ADMIN')]`, `BATCH_DELETE` désactivée, action DETAIL.
- Slug à la création seulement ; prix HT saisi par `EuroCentsType` (aucun `float`, ni `MoneyField` ni `MoneyType`), aide « Modifier un prix ne change pas les commandes existantes. » ; HT et TTC affichés via `MoneyExtension::format()` (injectée dans le contrôleur) ; TVA en `ChoiceField` 0 / 6 / 12 / 21 %.
- Stock initial saisi à la création seulement, absent de l'édition (ajustement au lot 7 via `StockAdjuster`).
- Image Vich (mapping `products`), description en texte riche nettoyé, filtres `isPublished` / `instrument` / `stock`.
- Suppression : `DeletionGuard` refusait déjà un produit commandé (« dépubliez-le plutôt »), sans changement.
- Tableau de bord : section « Boutique » avec l'entrée « Produits ».
- Tests : « 19,99 » → 1999, « 19,999 » / « abc » → 422 ; stock et slug forgés ignorés ; stock non réécrit après une décrémentation SQL concurrente ; envoi d'image (fichier nettoyé) ; suppression d'un produit commandé bloquée, d'un produit jamais commandé permise ; `<script>` absent de la page publique et du détail admin ; accès (anonyme / `ROLE_USER` / admin).
- Écart : le compteur « produits publiés épuisés » du tableau de bord ne pointe pas encore vers l'index filtré (URL de `NumericFilter` non validée) → reporté au lot 7.

## Raison

Lot 6 de l'étape 11 (plan `docs/architecture/plans/etape-11-back-office.md`, ADR 0005) : gestion des produits dans le back-office, sans `float` et sans écriture du stock par formulaire.

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig`, `lint:yaml`, PHPStan niveau 8 (220 fichiers), php-cs-fixer (0 fichier), PHPUnit **ciblé** (`tests/Functional/Admin`, `AuthentificationTest`, `tests/Unit`, `tests/Validation`) 315 tests / 3602 assertions ; aucune image de test laissée dans `public/`. Suite complète non relancée (lot limité à l'admin ; verte au lot 5) : à relancer avant la fusion de l'étape.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » (lot 6 fait, prochaine action lot 7, lien du compteur « épuisés » à faire).

## Message de commit proposé

```
feat: CRUD produits dans l'admin (prix en centimes, stock initial à la création, suppression gardée) — étape 11, lot 6
```
