# Étape 12 — lot 1 : jetons CSS, polices, base

- **Date** : 2026-12-13 11:09
- **Branche** : feature/12-design-level-01

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | Report des réponses aux questions du plan, brief, fiche, mémoire |
| dev-symfony | sonnet | Jetons, polices, feuilles de base, feuille transitoire ; tests fonctionnels OK (292) |
| verificateur | haiku | Verdict OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/architecture/plans/etape-12-design.md` — modifié (questions 1 à 5 : valeurs par défaut acceptées par l'humain)
- `assets/styles/app.css` — modifié (point d'entrée : `@layer` + `@import`)
- `assets/styles/tokens.css` — créé
- `assets/styles/fonts.css` — créé
- `assets/styles/base.css` — créé
- `assets/styles/layout.css` — créé
- `assets/styles/legacy.css` — créé
- `assets/fonts/playfair-display/playfair-display-latin-wght-normal.woff2` — créé
- `assets/fonts/playfair-display/OFL.txt` — créé
- `assets/fonts/raleway/raleway-latin-wght-normal.woff2` — créé
- `assets/fonts/raleway/OFL.txt` — créé
- `assets/fonts/red-hat-mono/red-hat-mono-latin-wght-normal.woff2` — créé
- `assets/fonts/red-hat-mono/OFL.txt` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-13_11-09_Etape-12-lot-1-jetons-polices-base.md` — créé

## Résumé des changements

- Réponses de l'humain : valeurs par défaut des questions 1 à 5 du plan acceptées ; 6 à 8 hors étape.
- `tokens.css` : 35 jetons `--color-*` (tableau §2.2 de la charte, générés par script) dans les blocs clair, `[data-theme="dark"]` et `prefers-color-scheme: dark` ; typographie en `rem` (variantes bureau ≥ 768 px, `label-sm` 12 px), `--space-*` (`--space-page` 16 / 24 / 40), rayons, mouvement (durées nulles sous `prefers-reduced-motion`), aucune ombre.
- Polices variables WOFF2 latin (paquets `@fontsource-variable/*` 5.3.1 du registre npm, OFL-1.1, récupérées par `curl` sans Node), `font-display: swap`, piles de secours.
- `base.css` (remise à zéro, titres en Playfair, focus visible), `layout.css` (`.container` 80rem, grille 4 → 12 colonnes).
- `legacy.css` : anciennes règles conservées, couleurs remplacées par les variables (à supprimer au fil des lots 3 à 9). Aucun gabarit modifié.
- AssetMapper réécrit les `@import` et les `url()` des polices avec leur empreinte.

## Raison

Poser les fondations visuelles dont dépendent les lots 2 à 11, sans régression.

## Vérification

`verificateur` : **OK** — lint container / Twig / YAML OK ; `tests/Unit` 210 tests OK ; PHPStan sans erreur ; php-cs-fixer 0 fichier ; feuilles et polices servies en HTTP 200 ; aucun hexadécimal hors `tokens.css`, aucune ressource externe ; jetons conformes à la charte (blocs sombres identiques). Tests fonctionnels : 292 OK (exécutés par `dev-symfony`). Contrôle visuel non fait (pas de navigateur ; thème par cookie au lot 2).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise ».

## Message de commit proposé

```
feat: jetons CSS, polices auto-hébergées et base typographique (étape 12, lot 1)
```
