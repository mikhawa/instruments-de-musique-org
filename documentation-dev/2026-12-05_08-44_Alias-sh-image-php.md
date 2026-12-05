# Alias du conteneur php disponibles dans sh

- **Date** : 2026-12-05 08:44
- **Branche** : feature/09-commande-and-workflow

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | diagnostic, correction de l'image, tests, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docker/php/Dockerfile` — modifié
- `docker/php/bash_aliases` — modifié
- `README.md` — modifié

## Résumé des changements

- `ENV ENV=/home/app/.bash_aliases` dans le `Dockerfile` : `sh` (dash sur Debian) lit ce fichier en mode interactif, alors qu'il ignore `~/.bashrc`.
- Commentaire d'en-tête de `bash_aliases` : chargement par bash et par sh, syntaxe POSIX obligatoire.
- README : les alias sont disponibles avec `exec php sh` comme avec `exec php bash`.

## Raison

L'alias `uphp` du README ouvre `docker compose exec php sh` : les raccourcis, chargés seulement par le `~/.bashrc` de bash, n'y étaient pas disponibles.

## Vérification

Pas de code applicatif modifié (`verificateur` sans objet). Image reconstruite ; `sh -i` : alias présents et `pbc --version` → `Symfony v7.4.25` ; `bash -i` : alias présents ; `sh -c` non interactif : alias absents (scripts non affectés).

## Mémoire

inchangé

## Message de commit proposé

```
fix(docker): alias du conteneur php disponibles aussi dans sh
```
