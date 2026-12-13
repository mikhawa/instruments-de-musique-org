# Étape 12, lot 5 : pages éditoriales

- **Date** : 2026-12-13 18:26
- **Branche** : feature/12-design-level-05

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | orchestration, brief, contrôle des exécutions PHPUnit concurrentes, rédaction de la fiche |
| dev-symfony | sonnet | accueil atlas, pages famille et instrument, fil d'Ariane, `editorial.css`, tests du fil d'Ariane ; 309 tests fonctionnels OK |
| verificateur | haiku | lints, PHPStan, php-cs-fixer, `tests/Functional` (309) et `tests/Unit` (219), contrôle du CSS servi : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `templates/partials/_breadcrumb.html.twig` — créé
- `templates/home/index.html.twig` — modifié
- `templates/family/show.html.twig` — modifié
- `templates/instrument/show.html.twig` — modifié
- `templates/product/_list.html.twig` — modifié
- `assets/styles/pages/editorial.css` — créé
- `assets/styles/app.css` — modifié
- `assets/styles/legacy.css` — modifié
- `tests/Functional/FrontPublicTest.php` — modifié

## Résumé des changements

- Accueil en atlas : en-tête éditorial, introduction, grille de familles en `card-interactive` (image `thumb_medium` 4:3), aucune donnée inventée.
- Famille : fil d'Ariane, `nav.sub-nav` par le composant `Menu`, présentation en `sanitize_html`, grille des instruments publiés.
- Instrument : fil d'Ariane à 3 niveaux, image, présentation et histoire en `sanitize_html`, fiche technique `dl.datalist` réduite au seul champ existant (« Famille », avec lien), produits liés en cartes.
- Fil d'Ariane partagé (`nav aria-label="Fil d'Ariane"`, `ol`, `aria-current="page"` sur le dernier élément).
- `editorial.css` en `@layer pages`, mobile d'abord, grille 1 → 4 colonnes, `aspect-ratio` 4/3, aucune ombre.
- Retiré de `legacy.css` : `.sub-nav`, `.breadcrumb`, `.lead`, `.cards`, `.card a`, `.card img`, `.card h2/h3`. Restent pour les lots 6 / 7 : `.intro`, `.rich-text`, `.muted`, `.price`, règles du panier.
- Écarts : `product/_list.html.twig` converti en cartes dès ce lot (imposé par le retrait de `.cards`), à affiner au lot 6 ; `nav.breadcrumb` de `product/show` (sans `ol`) à migrer au lot 6.

## Raison

Lot 5 du plan `docs/architecture/plans/etape-12-design.md` (ADR 0006).

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig` (49), `lint:yaml` (33), PHPStan sans erreur, php-cs-fixer 0 correction, `tests/Functional` 309 tests / 1198 assertions, `tests/Unit` 219 tests / 3382 assertions ; `pages/editorial-*.css` servi en 200 ; pas de `|raw`, contenus riches en `sanitize_html`, aucune URL externe ajoutée. Rendu navigateur non vérifié.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour.

## Message de commit proposé

Code déjà commité par l'humain (`135aaed`). Pour la fiche :

```
docs: fiche du lot 5 de l'étape 12 et point de reprise
```
