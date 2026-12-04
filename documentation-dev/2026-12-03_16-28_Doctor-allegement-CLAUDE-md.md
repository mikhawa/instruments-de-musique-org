# /doctor : allègement de CLAUDE.md §6

- **Date** : 2026-12-03 16:28
- **Branche** : feature/00-etape-0

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | diagnostic `/doctor` de la configuration Claude Code, coupe dans CLAUDE.md, rédaction de la fiche |

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `documentation-dev/2026-12-03_16-28_Doctor-allegement-CLAUDE-md.md` — créé

## Résumé des changements

- CLAUDE.md §6 : la liste Haiku / Sonnet / Opus des agents (doublon de `.claude/models.md` et des en-têtes des agents) est remplacée par un renvoi.
- Hors dépôt (configuration personnelle `~/.claude/settings.json`, non versionnée) : 5 skills inutilisées et le plugin `product-management` désactivés.

## Raison

Réduire le contexte chargé à chaque session sans perdre d'information.

## Vérification

Sans objet (documentation uniquement).

## Mémoire

Inchangé.

## Message de commit proposé

```
docs: CLAUDE.md §6 renvoie à models.md au lieu de dupliquer la liste des agents
```
