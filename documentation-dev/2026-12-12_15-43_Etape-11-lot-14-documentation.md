# Étape 11, lot 14 — documentation du back-office (fin de l'étape 11)

- **Date** : 2026-12-12 15:43
- **Branche** : feature/11-lasts-lots

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration ; mise à jour de CLAUDE.md (§1, §4.2 bis, §9) et PLAN.md (étape 11 cochée) ; fiche et point de reprise |
| redacteur-docs | haiku (Haiku 5.5) | guide `docs/admin/back-office.md`, schéma de l'expédition dans `database-schema.md`, correction du README (6 services, renvoi au guide) ; rédigé à partir du code (`debug:router`, `--help` de la commande) |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `docs/admin/back-office.md` — créé
- `docs/architecture/database-schema.md` — modifié
- `README.md` — modifié
- `CLAUDE.md` — modifié
- `PLAN.md` — modifié
- `documentation-dev/2026-12-12_15-43_Etape-11-lot-14-documentation.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `docs/admin/back-office.md` : accès et premier administrateur (`app:utilisateur:role-admin`, option `--retirer`), clients (promotion, retrait, anonymisation et garde-fous), slugs / code pays définitifs, stock par ajustement, dépublier plutôt que supprimer, zones et tarifs (échange de seuils en deux enregistrements), commandes et expédition (transporteur, numéro de suivi, email), images (JPEG / PNG / WebP, 5 Mo, 25 Mpx), textes riches nettoyés, prix en euros stockés en centimes, journal `admin`, limites.
- `database-schema.md` : §3.7 `orders` — `carrier`, `tracking_number`, `shipped_at` et `recordShipment()` ; §4 — trois `CHECK` de `Version20261206091128`.
- `README.md` : 6 services (avec `worker`), renvoi au guide d'administration.
- CLAUDE.md : §1 (état du dépôt), §4.2 bis (puce « Back-office » : `AdminOrderTransitioner`, `StockAdjuster`, `AdminRoleManager`, `DeletionGuard`, `EuroCentsType`, `OrderShipmentRecorder`, `OrderShippedMailer`, canal `admin`, gabarit flash), §9 (ADR 0005, plan de l'étape 11, guide).
- PLAN.md : étape 11 cochée, ligne récapitulative (tests d'architecture, audit, vérification, documentation).

Écarts relevés par `redacteur-docs` (documentés dans le guide, sans changement de code) :
- « Annuler » depuis l'admin n'est possible que depuis `cart` / `pending_payment` (workflow) : une commande payée ne s'annule pas ; l'ADR 0005 et le plan parlent d'annulation sans cette précision.
- La règle « pas soi-même » du rôle admin ne vaut que dans l'écran Clients (la commande console ne passe pas d'acteur).
- Liste des transporteurs et URL de suivi : encore à définir (question ouverte de l'ADR 0005).

## Raison

Lot 14 du plan `docs/architecture/plans/etape-11-back-office.md` ; clôture de l'étape 11.

## Vérification

Sans objet (documentation seulement ; la dernière vérification complète du code est celle des lots 12 et 13 : 836 tests OK).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise » (étape 11 terminée, prochaine étape à choisir), « À faire » (étape 11 cochée).

## Message de commit proposé

```
docs: guide du back-office, schéma de l'expédition, CLAUDE.md et PLAN.md (étape 11, lot 14)
```
