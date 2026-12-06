# Étape 11 — lot 2 : migration des colonnes d'expédition

- **Date** : 2026-12-06 10:14
- **Branche** : feature/11-back-office-esayadmin

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration, rédaction de la fiche, point de reprise |
| migrations | sonnet (Sonnet 5.5) | migration `Version20261206091128` + test des contraintes SQL, fait |
| verificateur | haiku | vérification ciblée (migrations, schéma, `tests/Unit`, test des CHECK, lints, PHPStan, php-cs-fixer) : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `migrations/Version20261206091128.php` — créé
- `tests/Integration/ExpeditionContraintesSqlTest.php` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-06_10-14_Etape-11-lot-2-migration-expedition.md` — créé

## Résumé des changements

- `orders` : colonnes `carrier` VARCHAR(20), `tracking_number` VARCHAR(64), `shipped_at` DATETIME, nullables.
- Reprise des commandes déjà `shipped` (bases de dev) avant les contraintes : `shipped_at = updated_at`, `carrier = 'other'`, `tracking_number = 'NON-RENSEIGNE'`.
- Contraintes `chk_orders_shipped_status`, `chk_orders_carrier_shipped`, `chk_orders_tracking` (cohérence statut ↔ expédition, numéro facultatif seulement après anonymisation des adresses).
- `down()` symétrique (contraintes puis colonnes).
- Test d'intégration : 6 cas en SQL direct (4 violations avec le nom de la contrainte, 2 cas acceptés).

## Raison

Plan de l'étape 11, lot 2 (ADR 0005 §14) : verrouiller en base la cohérence entre le statut `shipped` et les données d'expédition.

## Vérification

`verificateur` : **OK** — migrations à jour, `doctrine:schema:validate` in sync, `ExpeditionContraintesSqlTest` 6/6, `tests/Unit` 182 tests / 3315 assertions, lints OK, PHPStan OK, php-cs-fixer 0 fichier. `down` puis `up` testés par `migrations`. Tests appelant `ship` sans contexte toujours cassés **attendus** jusqu'au lot 4 (non lancés). À documenter au lot 14 : colonnes et CHECK dans `docs/architecture/database-schema.md`.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise ».

## Message de commit proposé

```
feat: migration des colonnes d'expédition de orders et contraintes CHECK (étape 11, lot 2)
```
