# Décisions de design, ADR 0006 et plan de l'étape 12

- **Date** : 2026-12-13 10:53
- **Branche** : feature/12-design-level-01

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | Report des décisions de l'humain dans la charte et `PLAN.md`, briefs de l'architecte, fiche, mémoire |
| architecte | opus (Opus 5.5) | ADR 0006 (accepté) puis plan de l'étape 12 en 15 lots (demande ajoutée en cours de mission), ligne dans `decisions.md` |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/design/charte.md` — modifié
- `PLAN.md` — modifié
- `docs/architecture/decisions/0006-design-css-themes.md` — créé
- `docs/architecture/plans/etape-12-design.md` — créé
- `.claude/memoire/decisions.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-13_10-53_Decisions-design-ADR-0006-et-plan-etape-12.md` — créé

## Résumé des changements

- Décisions de l'humain du 2026-12-13 : propositions de la charte §9 acceptées (`label-sm` 12 px, marges 16 / 24 / 40 px, capitales pour les seules étiquettes de métadonnées, survol par opacité 0,9 dans les deux thèmes, `accent` en décor, « Ajouter au panier » en `primary`, champs bordés en `outline`) et **CSS simple**.
- `docs/design/charte.md` : en-tête, §3.2, §4, §6.1, §6.4, §8 et §9 mis à jour (§9 « tranchés le 2026-12-13 »).
- `PLAN.md` : case « CSS simple ou Tailwind » cochée.
- ADR 0006 : Stitch en référence visuelle, CSS simple servi par AssetMapper, thème par cookie `theme` (`light` / `dark`, liste blanche vérifiée en PHP par une extension Twig `theme()` adossée à une enum, `data-theme` sur `<html>`), polices WOFF2 et icônes SVG locales, aucun impact métier.
- Plan `etape-12-design.md` : inventaire de l'existant (Turbo actif, flashes dupliqués dans dix gabarits, pas de pages d'erreur ni de thème de formulaire), invariants, 15 lots (jetons → thème → layout → composants / formulaires → pages → erreurs → passe responsive / accessibilité → emails / admin → tests d'architecture → audit → vérification → docs), 8 questions ouvertes non bloquantes avec valeur par défaut.

## Raison

Consigner les choix de l'étape 12 avant tout code et découper l'étape en lots vérifiables.

## Vérification

Sans objet (documentation seulement).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » réécrit ; `.claude/memoire/decisions.md` : ligne ADR 0006 (par `architecte`).

## Message de commit proposé

```
docs: ADR 0006 (design CSS simple, thèmes clair / sombre par cookie) et plan de l'étape 12
```
