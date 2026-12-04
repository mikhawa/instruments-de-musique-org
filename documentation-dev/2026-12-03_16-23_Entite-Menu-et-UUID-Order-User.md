# Entité Menu à part et UUID pour Order / User

- **Date** : 2026-12-03 16:23
- **Branche** : feature/00-etape-0

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | report des deux décisions dans les règles, le plan et les agents ; mémoire ; fiche |

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `.claude/agents/dev-symfony.md` — modifié
- `.claude/agents/migrations.md` — modifié
- `.claude/agents/architecte.md` — modifié
- `.claude/agents/auditeur-securite.md` — modifié
- `.claude/agents/admin-crud.md` — modifié
- `documentation-dev/2026-12-03_16-23_Entite-Menu-et-UUID-Order-User.md` — créé

## Résumé des changements

- Menus : entités à part `Menu` (nom, slug, `position`, `isPublished`, famille optionnelle) et `MenuItem` (libellé, cible famille / instrument / URL libre, `position`, `isPublished`) ; un menu principal et au moins un par famille ; affichage par composant Twig ; CRUD EasyAdmin.
- Clés primaires : slugs pour `InstrumentFamily`, `Instrument`, `Menu`, `Product` ; UUIDv7 pour `Order` et `User` (accès aux commandes contrôlé par voter).
- PLAN.md (étapes 4, 5, 6, 11) et agents alignés ; points ouverts correspondants retirés de la mémoire.

## Raison

Décisions de l'utilisateur sur les deux points ouverts laissés à la fiche précédente.

## Vérification

Sans objet (documentation uniquement).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « Décisions » et « Points ouverts » mis à jour.

## Message de commit proposé

```
docs: entités Menu / MenuItem et UUIDv7 pour Order et User
```
