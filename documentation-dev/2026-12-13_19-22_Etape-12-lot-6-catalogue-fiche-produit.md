# Étape 12, lot 6 : catalogue et fiche produit

- **Date** : 2026-12-13 19:22
- **Branche** : feature/12-design-level-06-to-15

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | orchestration, brief, contrôle des exécutions PHPUnit (aucun blocage constaté), rédaction de la fiche |
| dev-symfony | sonnet | cartes produit, fiche produit, `catalog.css`, `findPublished` avec jointures, test du fil d'Ariane ; 310 tests fonctionnels OK |
| verificateur | haiku | lints, PHPStan, php-cs-fixer, `tests/Functional` (310), `tests/Unit` (219), `tests/Integration` (263), contrôle du CSS servi : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `assets/styles/pages/catalog.css` — créé
- `assets/styles/app.css` — modifié
- `assets/styles/legacy.css` — modifié
- `templates/product/_list.html.twig` — modifié
- `templates/product/index.html.twig` — modifié
- `templates/product/show.html.twig` — modifié
- `templates/components/AddToCartButton.html.twig` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `tests/Functional/FrontPublicTest.php` — modifié

## Résumé des changements

- Catalogue : `article.card-action.product-card` dans `.card-grid` — image 4:3 (lien décoratif `aria-hidden`), étiquette « instrument · famille » (si publiés), titre en lien, disponibilité en texte (« En stock » / « Épuisé »), prix TTC `money`, bouton Live en pied de carte ; `_list` toujours partagé avec la page instrument.
- `/produits` et fiche produit : fil d'Ariane via `_breadcrumb.html.twig` (`ol`, `aria-current`) ; fiche en deux colonnes dès 768 px, lien vers l'instrument, prix TTC, disponibilité, `.datalist` (prix HT, taux de TVA, repris de la vue précédente), description en `sanitize_html`.
- Réassurance (`ul.reassurance`) : « Prix affichés toutes taxes comprises (TVA incluse). » et « Site de démonstration : le paiement est simulé, aucun débit réel n'est effectué. » — aucune promesse de livraison, garantie ou retour.
- `AddToCartButton` : racine `.add-to-cart`, `data-live-action-param="add"` et rupture de stock inchangés (ajout d'un conteneur `.add-to-cart-row`).
- `ProductRepository::findPublished` : `leftJoin` + `addSelect` instrument et famille (évite un N+1 sur les étiquettes).
- Retiré de `legacy.css` : `.intro`, `.intro img`, `.rich-text`, `.price`, `.add-to-cart`, `.add-to-cart input[type="number"]`. Restent : `.muted`, `.cart-*`, `.visually-hidden` (lot 7).
- Points pour le lot 10 : un composant Live (et un champ de quantité) par carte du catalogue ; contrastes `secondary` / `primary` sur les cartes ; niveau de titre `h3` des cartes sur la page instrument.

## Raison

Lot 6 du plan `docs/architecture/plans/etape-12-design.md` (charte §6.6, ADR 0006).

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig` (49), `lint:yaml` (33), PHPStan sans erreur, php-cs-fixer 0 correction, `tests/Functional` 310 / 1204 assertions (22 min, contre 10 à 13 min auparavant), `tests/Unit` 219 / 3382, `tests/Integration` 263 / 862 ; `pages/catalog-*.css` servi en 200 ; pas de `|raw`, aucun calcul de montant dans Twig, aucune URL externe.

Remarque (antérieure au lot) : le taux de TVA est affiché par `(vatRateBasisPoints / 100)|number_format(0)` dans `templates/product/show.html.twig` et `templates/admin/order/detail.html.twig` : 550 points de base s'afficheraient « 6 % ». `checkout/review` et `account/orders/show` le formatent correctement (« 5,50 % »). À corriger par un filtre Twig unique de formatage de taux.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « Points ouverts » (arrondi du taux de TVA) mis à jour.

## Message de commit proposé

Code déjà commité par l'humain (`cec0d4d`). Pour la fiche :

```
docs: fiche du lot 6 de l'étape 12 et point de reprise
```
