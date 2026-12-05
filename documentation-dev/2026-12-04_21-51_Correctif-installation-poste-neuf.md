# Correctif d'installation sur un poste neuf (APP_SECRET, droits de la base de test)

- **Date** : 2026-12-04 21:51
- **Branche** : feature/08-install-home

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | diagnostic des deux erreurs, correctifs, GRANT manuel, mémoire, rédaction de la fiche |
| verificateur | haiku | 1er passage : linters OK, PHPUnit bloqué (accès refusé à `app_test`) → ÉCHEC |
| verificateur | haiku | 2e passage après correctif : linters OK, 204 tests / 3433 assertions OK |

**Échecs et reprises** : le premier passage de `verificateur` a révélé le second problème (droits sur `app_test`), corrigé par la session principale, puis vérifié à nouveau.

## Fichier(s) modifié(s)

- `.env.dev` — modifié
- `docker/mariadb/initdb/01-grant-test.sh` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-04_21-51_Correctif-installation-poste-neuf.md` — créé

## Résumé des changements

- **« A non-empty secret is required. »** (rendu de `base.html.twig`, ligne 19) : `APP_SECRET` est vide dans `.env`, et la valeur de dev n'existait que dans `.env.local`, qui n'est pas versionné et manque donc sur un nouveau clone. Un secret **de développement uniquement** est désormais dans `.env.dev` (versionné, comme dans la recette Symfony 7.x). Il reste surchargeable dans `.env.local`.
- **Accès refusé à `app_test` (1044)** : le script d'init MariaDB n'est pas exécutable, donc l'entrypoint le *source*. Son `set -eu` s'appliquait au shell de l'entrypoint, qui plantait (`$1: unbound variable`) avant le GRANT. `set -eu` a été retiré, avec un commentaire explicatif.
- GRANT `app\_test%` appliqué à la main en root sur le volume actuel. C'est non destructif, et nécessaire pour tout volume créé avant ce correctif.

## Raison

Un clone neuf (`git clone` + `docker compose up`) doit fonctionner sans étape manuelle cachée.

## Vérification

`verificateur` : OK. `lint:container`, `lint:twig` et `lint:yaml` passent, et PHPUnit aussi : 204 tests, 3433 assertions, aucun échec.

## Mémoire

`.claude/MEMORY.md` : décision « squelette Symfony » (emplacement du secret de dev), point ouvert « Base de test `app_test` », Point de reprise.

## Message de commit proposé

```
fix: installation sur poste neuf (APP_SECRET de dev dans .env.dev, script initdb MariaDB sans set -eu)
```
