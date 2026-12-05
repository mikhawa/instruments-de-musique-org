# Raccourcis bash dans l'image PHP

- **Date** : 2026-12-05 08:03
- **Branche** : feature/09-commande-and-workflow

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | ajout des alias à l'image, reconstruction et contrôle, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docker/php/bash_aliases` — créé
- `docker/php/Dockerfile` — modifié
- `README.md` — modifié

## Résumé des changements

- Nouveau fichier `docker/php/bash_aliases` (alias Symfony, Doctrine, tests, Composer listés dans le README).
- Le `Dockerfile` le copie dans `/home/app/.bash_aliases` (propriétaire `app`), fichier chargé par le `~/.bashrc` Debian par défaut.
- README : la note « à ajouter à l'image » est remplacée par l'emplacement réel des alias.

## Raison

Disposer des raccourcis habituels dans `docker compose exec php bash` sans configuration manuelle.

## Vérification

Pas de code applicatif modifié (`verificateur` sans objet). Image reconstruite (`docker compose up -d --build php`) ; `bash -ic 'alias …; pbc --version'` affiche les alias et `Symfony v7.4.25`.

Remarques : `phpstan` et `php-cs-fixer` ne sont pas installés dans `vendor/` (les alias échoueront tant qu'ils ne le sont pas) ; `test` et `cc` masquent la commande intégrée `test` et le compilateur C, mais seulement dans le shell interactif (les scripts ne sont pas touchés).

## Mémoire

inchangé

## Message de commit proposé

```
chore(docker): raccourcis bash dans l'image php
```
