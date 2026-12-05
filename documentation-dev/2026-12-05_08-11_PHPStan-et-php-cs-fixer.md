# PHPStan (Symfony + Doctrine, baseline) et php-cs-fixer en dev

- **Date** : 2026-12-05 08:11
- **Branche** : feature/09-commande-and-workflow

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | installation des paquets, configuration PHPStan, baseline, `composer.json`, rédaction de la fiche |
| verificateur | haiku | après installation de phpstan / php-cs-fixer : OK, 259 tests |
| verificateur | haiku | après ajout des extensions PHPStan : OK, 259 tests, 3603 assertions, linters OK |

**Échecs et reprises** : génération de la baseline : 2 erreurs non ignorables (`classConstant.nativeTypeNotSupported`, `DemoStory`) dues à `composer.json` qui déclarait `php >=8.2` ; corrigé par le passage à `php >=8.5`.

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `.gitignore` — modifié
- `.php-cs-fixer.dist.php` — créé
- `phpstan.dist.neon` — créé
- `phpstan-baseline.neon` — créé
- `tools/phpstan/object-manager.php` — créé
- `tools/phpstan/console-application.php` — créé
- `docker/php/bash_aliases` — modifié
- `README.md` — modifié

## Résumé des changements

- Dépendances de dev : `phpstan/phpstan`, `phpstan/extension-installer`, `phpstan/phpstan-symfony`, `phpstan/phpstan-doctrine`, `friendsofphp/php-cs-fixer` (recette Flex : `.php-cs-fixer.dist.php` règles `@Symfony`, `declare(strict_types=1);` ajouté à la main).
- `phpstan.dist.neon` : niveau 8, `src` + `tests`, conteneur compilé de dev, chargeurs `tools/phpstan/` (EntityManager et application console).
- `phpstan-baseline.neon` : 77 erreurs existantes ignorées (principalement `?string` sur des colonnes non nulles, appels sur valeur nullable, `object` renvoyé par Foundry dans les tests) ; `phpstan` passe sans erreur.
- `composer.json` : `php >=8.5`, `name` (`cf2m/instruments-de-musique`) et `description` ajoutés ; `composer validate --strict` passe.
- Alias `phpstan` : `vendor/bin/phpstan analyse --memory-limit=1G` (utilise la configuration au lieu de `src --level=8`).

## Raison

Disposer de l'analyse statique et du formatage automatique en dev, sans bloquer sur la dette existante (baseline), avant la CI.

## Vérification

`verificateur` : OK (259 tests, 3603 assertions ; `lint:container`, `lint:twig`, `lint:yaml` OK). Les derniers changements de `composer.json` (contrainte PHP, `name`, `description`) ne touchent que le hash du lock, sans changement de paquet. `vendor/bin/phpstan analyse` : « No errors ». `php-cs-fixer fix --dry-run` : 3 fichiers à reformater (non corrigés).

## Mémoire

`.claude/MEMORY.md` : décision PHPStan / php-cs-fixer ajoutée.

## Message de commit proposé

```
chore: composer.json en php >=8.5, nom et description du projet
```
