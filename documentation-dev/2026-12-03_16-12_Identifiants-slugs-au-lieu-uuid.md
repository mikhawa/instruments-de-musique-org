# Identifiants : slugs au lieu d'UUID

- **Date** : 2026-12-03 16:12
- **Branche** : main

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | analyse de CLAUDE.md (/init), remplacement des UUID par des slugs, rédaction de la fiche |

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `.claude/agents/dev-symfony.md` — modifié
- `.claude/agents/migrations.md` — modifié
- `.claude/agents/auditeur-securite.md` — modifié
- `.claude/agents/architecte.md` — modifié
- `.claude/agents/admin-crud.md` — modifié
- `documentation-dev/2026-12-03_16-12_Identifiants-slugs-au-lieu-uuid.md` — créé

## Résumé des changements

- CLAUDE.md §4.1 : clés primaires `Product`, `Order`, `User` = slugs (`VARCHAR`, uniques, non modifiables) ; mention du type `uuid` retirée.
- Panier : `[productUuid => quantity]` devient `[productSlug => quantity]` (CLAUDE.md §4.2, PLAN.md, agent `dev-symfony`).
- PLAN.md et agents (`dev-symfony`, `migrations`, `auditeur-securite`, `architecte`, `admin-crud`) alignés sur les slugs.

## Raison

CLAUDE.md était contradictoire (slugs et `uuid` dans la même phrase) ; décision de l'utilisateur : des slugs.

## Vérification

Sans objet (documentation et configuration des agents uniquement).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « Décisions » mis à jour.

## Message de commit proposé

```
docs: clés primaires en slugs au lieu d'UUID
```
