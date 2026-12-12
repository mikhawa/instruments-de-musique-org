# Plan : nouvelle étape 12 « Design du site public »

- **Date** : 2026-12-12 20:27
- **Branche** : feature/12-design-before-quality

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | modification de `PLAN.md` et du point de reprise, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `CLAUDE.md` — modifié
- `README.md` — modifié
- `-b` — supprimé (cookie curl versionné par erreur dans `82875af`)
- `documentation-dev/2026-12-12_20-27_Plan-etape-12-design.md` — créé

## Résumé des changements

- Nouvelle étape 12 « Design du site public » : direction artistique à trancher, charte en variables CSS (AssetMapper, polices auto-hébergées), layout, mise en forme de toutes les pages publiques, responsive et accessibilité, images, emails, retouche légère du back-office, non-régression, guide `docs/design/charte.md`.
- L'ancienne étape 12 (qualité, sécurité, documentation) devient l'étape 13 ; l'ancienne étape 13 (CI et préproduction) devient l'étape 14.
- Étape 13 : les éléments déjà faits (`docker-setup.md`, PHPStan / PHP-CS-Fixer) restent non cochés et sont reformulés en « revérifier après l'étape 12 », à la demande de l'humain : s'assurer que le design ne fait perdre ni qualité ni sécurité.
- Relecture des fichiers avant l'étape 12 : point de reprise daté du jour (étape 11 fusionnée dans `main`, PR #6) ; « Plus tard » de `PLAN.md` sans l'expédition (faite à l'étape 11) ; étapes 11 et 12 ajoutées aux étapes à planifier ; `docs/design/charte.md` (à créer) dans CLAUDE.md §9 ; README : la vente existe déjà, seul le paiement réel (Stripe) reste à venir.
- Fichier `-b` (cookie curl) retiré de Git ; point ouvert correspondant retiré de `.claude/MEMORY.md`.

## Raison

Demande de l'humain : faire du design une étape importante, avant la qualité et la CI.

## Vérification

Sans objet (documentation seulement).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », date et branche du jour, étape 11 fusionnée, prochaine action = étape 12 (design) ; « Points ouverts » : fichier `-b` retiré.

## Message de commit proposé

```
docs: nouvelle étape 12 « Design du site public » ; qualité en 13, CI et préproduction en 14

Relecture avant l'étape 12 (mémoire, README, CLAUDE.md) et suppression
du fichier `-b` (cookie curl versionné par erreur).
```
