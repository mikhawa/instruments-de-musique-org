# Étape 12, lot 10 bis : cartes produit, pastilles et détails visuels

- **Date** : 2026-12-24 10:23
- **Branche** : feature/12-design-level-06-to-15

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| dev-symfony | sonnet (Sonnet 5.6) | trois décisions du lot 10 appliquées ; 76 tests ciblés et 24 captures OK |
| verificateur | haiku (claude-haiku-5-5) | linters et quatre suites PHPUnit : OK |
| session principale | opus (claude-opus-5-6) | brief, relecture, deux corrections CSS (`alert-error`, alignement des cartes), captures de contrôle, fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `assets/styles/components/alerts.css` — modifié
- `assets/styles/components/badges.css` — modifié
- `assets/styles/components/forms.css` — modifié
- `assets/styles/components/tables.css` — modifié
- `assets/styles/pages/catalog.css` — modifié
- `docs/design/charte.md` — modifié
- `templates/account/orders/index.html.twig` — modifié
- `templates/form/theme.html.twig` — modifié
- `templates/product/_list.html.twig` — modifié
- `tests/Functional/CartFonctionnelTest.php` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-24_10-23_Etape-12-lot-10-bis-cartes-pastilles-details.md` — créé

## Résumé des changements

- Cartes produit (catalogue et page d'un instrument) : lien « Voir la fiche » à la place de l'ajout au panier, qui reste sur la fiche produit ; cartes pleine largeur, textes alignés en haut d'une même rangée.
- Pastilles : « Payée » / « Expédiée » en `on-primary` / `primary` (12,30 clair, 7,72 sombre), « En attente » en `on-secondary` / `secondary` (6,48 clair, 7,69 sombre) ; charte §6.6 et §8 à jour.
- Commandes du compte : cellule « Actions » vide masquée dans le tableau empilé.
- Formulaires : case à cocher avant son libellé, alignée à gauche.
- `.alert-error` reçoit le style de `.alert-danger` (avertissement de suppression de compte, erreur de connexion).

## Raison

Décisions de l'humain du 2026-12-24 sur les questions du lot 10, et deux défauts repérés pendant le lot.

## Vérification

`verificateur` : OK. Linters, PHPStan et php-cs-fixer sans erreur ; Unit 233 tests, Functional 319 (11 min 58), Integration 267 (6 min 56), Validation 71 ; aucune dépréciation. Valide aussi la mise à jour Composer `70ff55a`.

Les deux corrections CSS de la session principale ont été faites pendant cette vérification : contrôlées par 18 captures sans défaut au rapport (3 ouvertes), aucun test ne lit le CSS. Non vérifiés : clavier, lecteur d'écran, erreur de connexion à l'écran.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « Reprendre ici ».

## Message de commit proposé

Code déjà commité par l'humain (`6f6e00a`, `bee1886`). Pour la fiche et la mémoire :

```
docs: fiche du lot 10 bis et point de reprise (étape 12)
```
