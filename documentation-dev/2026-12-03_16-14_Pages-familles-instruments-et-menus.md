# Pages familles, instruments et menus

- **Date** : 2026-12-03 16:14
- **Branche** : main

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | rédaction des règles et des étapes, mise à jour de la mémoire, rédaction de la fiche |

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-03_16-14_Pages-familles-instruments-et-menus.md` — créé

## Résumé des changements

- CLAUDE.md : nouveau §4.1 « Pages éditoriales : familles, instruments et menus » (entités `InstrumentFamily` / `Instrument`, une page par famille et par instrument, URLs à slug, menus générés depuis la base dont un par famille, tout modifiable dans EasyAdmin, textes riches via `sanitize_html`, images dans `public/uploads/families/` et `public/uploads/instruments/`). Sections suivantes renumérotées (§4.2 à §4.5) ; slugs étendus aux deux nouvelles entités.
- PLAN.md : `symfony/html-sanitizer` (étape 3), entités familles / instruments (étape 4), données de démo (étape 5), étape 6 devenue « Front public : familles, instruments, menus et catalogue », CRUD familles / instruments (étape 11), tests des pages et menus (étape 12), étape 6 ajoutée aux étapes à planifier.

## Raison

Demande de l'utilisateur : détailler les pages et les menus d'instruments, jusque-là réduits à une ligne dans CLAUDE.md.

## Vérification

Sans objet (documentation uniquement).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « Décisions » et « Points ouverts » mis à jour.

## Message de commit proposé

```
docs: pages familles / instruments et menus dans CLAUDE.md et PLAN.md
```
