# Mise à jour de CLAUDE.md (/init)

- **Date** : 2026-12-04 21:46
- **Branche** : main

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | analyse du dépôt, mise à jour de `CLAUDE.md`, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `documentation-dev/2026-12-04_21-46_Mise-a-jour-CLAUDE-md.md` — créé

## Résumé des changements

- « État actuel du dépôt » : retrait de la mention périmée « squelette et `compose.yaml` pas encore créés » ; liste de ce qui reste à créer (workflow `order_process`, dashboard EasyAdmin, panier, paiement) ; renvoi vers `PLAN.md`.
- §3 : précision que `workflow:dump` ne fonctionne qu'une fois le workflow configuré ; organisation des tests (Unit / Validation / Integration / Functional), base `app_test` reconstruite par les migrations (CHECK SQL testés), factories et `DemoStory`.
- Nouveau §4.2 bis : emplacement de la logique métier existante (`Vat`, `ShippingCostCalculator`, `OrderReferenceGenerator`, filtre `money`, composant `Menu`, `UserRegistrar`, `UserChecker`) et renvoi aux ADR.
- §9 : `database-schema.md` et les ADR 0001 / 0002 existent ; les autres documents sont marqués « à créer ».

## Raison

Le CLAUDE.md décrivait encore l'état d'avant l'étape 1 ; les futures sessions risquaient de recréer des éléments existants ou de dupliquer la logique TVA / port.

## Vérification

Sans objet (documentation seulement).

## Mémoire

Inchangé.

## Message de commit proposé

```
docs: mise à jour de CLAUDE.md (état du dépôt, organisation des tests, logique métier existante)
```
