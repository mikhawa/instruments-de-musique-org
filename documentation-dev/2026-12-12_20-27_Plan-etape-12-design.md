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
- `documentation-dev/2026-12-12_20-27_Plan-etape-12-design.md` — créé

## Résumé des changements

- Nouvelle étape 12 « Design du site public » : direction artistique à trancher, charte en variables CSS (AssetMapper, polices auto-hébergées), layout, mise en forme de toutes les pages publiques, responsive et accessibilité, images, emails, retouche légère du back-office, non-régression, guide `docs/design/charte.md`.
- L'ancienne étape 12 (qualité, sécurité, documentation) devient l'étape 13 ; l'ancienne étape 13 (CI et préproduction) devient l'étape 14.
- Étape 13 : les éléments déjà faits (`docker-setup.md`, PHPStan / PHP-CS-Fixer) restent non cochés et sont reformulés en « revérifier après l'étape 12 », à la demande de l'humain : s'assurer que le design ne fait perdre ni qualité ni sécurité.

## Raison

Demande de l'humain : faire du design une étape importante, avant la qualité et la CI.

## Vérification

Sans objet (documentation seulement).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », prochaine action mise à jour (étape 12 = design).

## Message de commit proposé

```
docs: nouvelle étape 12 « Design du site public » ; qualité en 13, CI et préproduction en 14
```
