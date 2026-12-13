# Charte graphique « Résonance » relevée dans Stitch

- **Date** : 2026-12-12 21:38
- **Branche** : feature/12-design-level-01

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Connexion au serveur MCP `stitch`, lecture des deux chartes (claire et sombre) et de leurs composants, calcul des contrastes WCAG, rédaction de `docs/design/charte.md` et de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/design/charte.md` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-12_21-38_Charte-graphique-Stitch.md` — créé

## Résumé des changements

- Guide de la charte : identité, rôles et palettes claire / sombre (tous les jetons), proposition de variables CSS par thème (`data-theme` sur `<html>`), typographie (3 familles auto-hébergées, échelle complète), grille et espacements, rayons, élévation sans ombre, mouvement (+ `prefers-reduced-motion`), composants de la planche (boutons, cartes, puces, typographie), icônes sans CDN, ton éditorial.
- Tableau des contrastes WCAG mesurés dans les deux thèmes, avec les règles qui en découlent (`accent` clair à 3,34 : décor seulement ; `on-primary` sur `primary-container` en sombre à 1,53 : interdit).
- Six écarts relevés dans Stitch, à trancher (`label-sm` 11 / 12 px, `page-margin`, capitales des étiquettes, survols différents, jeton `accent`, écrans manquants).

## Raison

Étape 12 de `PLAN.md` : la charte doit exister dans le dépôt avant d'écrire le CSS ; Stitch reste la source visuelle, sans reprise de son HTML.

## Vérification

Sans objet (documentation seulement, aucun code modifié).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour.

## Message de commit proposé

```
docs: charte graphique Résonance relevée dans Stitch (docs/design/charte.md)
```
