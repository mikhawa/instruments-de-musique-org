# Étape 9 — lot 6 : commandes de démo

- **Date** : 2026-12-05 13:13
- **Branche** : feature/09-commande-and-workflow

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, arrêt et reprise du lot 6, contrôles fixtures / schéma, diagnostic `app_test`, correctifs php-cs-fixer et `DemoStoryTest`, rédaction de la fiche |
| dev-symfony | sonnet | `creerCommandes()` dans `DemoStory` (commité par l'humain : `13fc240 Create demoStory`) ; arrêté par la session principale avant son compte rendu, à la demande de l'humain |
| verificateur | haiku | 1er passage : linters et PHPStan OK, PHPUnit bloqué (`Unknown database 'app_test'`), php-cs-fixer KO sur 2 contrôleurs → ÉCHEC |
| verificateur | haiku | 2e passage (après GRANT par l'humain) : PHPUnit bloqué (`doctrine:database:drop` en échec) → ÉCHEC |
| verificateur | haiku | 3e passage : OK — 259 tests, 3615 assertions ; PHPStan, php-cs-fixer et linters OK |

**Échecs et reprises** :
- `dev-symfony` trop long : arrêté, reprise par la session principale (le code était déjà écrit et commité).
- PHPUnit ne démarrait pas : droit `app\_test%` absent sur le volume MariaDB de ce poste (appliqué à la main par l'humain), puis **plusieurs exécutions PHPUnit simultanées** sur `app_test` (agent arrêté, session principale, humain) qui se supprimaient la base l'une l'autre ; résolu par `docker compose restart php` et une seule exécution à la fois.
- `DemoStoryTest` attendait 1 adresse pour le client de démo ; le lot 6 en crée 2 → test mis à jour.

## Fichier(s) modifié(s)

- `src/Story/DemoStory.php` — modifié (commité par l'humain)
- `src/Controller/AccountAddressController.php` — modifié (ordre des imports ; commité par l'humain)
- `src/Controller/AccountDeletionController.php` — modifié (ordre des imports, import `PostAuthenticationToken` inutilisé retiré ; commité par l'humain)
- `tests/Integration/DemoStoryTest.php` — modifié
- `documentation-dev/2026-12-05_13-13_Etape-9-lot-6-commandes-de-demo.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `DemoStory::creerCommandes()` : seconde adresse (Paris, FR) pour `client@example.test`, puis deux commandes construites par `OrderBuilder` (lignes `CartLine` fournies directement, sans session) et passées par `OrderWorkflow::transition()` : `CMD-2026-000001` en `pending_payment` (BE, 640,09 € TTC) et `CMD-2026-000002` en `cancelled` (`checkout` puis `cancel`, FR, 1 004,30 € TTC). Aucune commande payée (étape 10).
- php-cs-fixer appliqué aux deux contrôleurs des lots 4 et 5 (la CI « Qualité » aurait échoué).
- `DemoStoryTest` : 2 adresses attendues pour le client de démo.

## Raison

Lot 6 du plan `docs/architecture/plans/etape-09-commande.md` : disposer de commandes de démo réalistes, créées par le chemin réel (jamais `setStatus()`).

## Vérification

`verificateur` : OK — PHPUnit 259 tests / 3615 assertions, PHPStan niveau 8 sans erreur, php-cs-fixer 0 écart, `lint:container` / `lint:twig` / `lint:yaml` OK. Contrôlés aussi par la session principale : `doctrine:fixtures:load -n` passe, `doctrine:schema:validate` « in sync ».

## Mémoire

`.claude/MEMORY.md` : Point de reprise, À faire, point ouvert « Base de test `app_test` » (exécutions simultanées).

## Message de commit proposé

```
test(demo): le client de démo a deux adresses (lot 6 de l'étape 9)
```
