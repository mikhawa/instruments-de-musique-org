# CI « Qualité » : checkout compatible avec le dépôt SHA-256

- **Date** : 2026-12-07 14:18
- **Branche** : fix/01-Github-actions-PHPStan-and-PHP-cs-fixer-not-good

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | diagnostic (API GitHub publique), correctif du workflow, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `.github/workflows/qualite.yml` — modifié

## Résumé des changements

- Les 4 exécutions de « Qualité » (#1 à #4) échouaient dès l'étape `actions/checkout@v4` des deux jobs : `couldn't find remote ref <sha de 64 caractères>`. PHPStan et php-cs-fixer n'ont jamais tourné.
- Cause : le dépôt est en **SHA-256** (`git rev-parse --show-object-format`) ; `actions/checkout` crée un dépôt SHA-1 et ne peut pas récupérer le commit.
- `actions/checkout@v4` remplacé dans les deux jobs par un checkout manuel : `git init --object-format=sha256`, `fetch --depth=1` authentifié par `github.token`, vérification que `HEAD` est bien le commit attendu.
- Pull requests : GitHub ne crée pas `refs/pull/N/merge` pour un dépôt SHA-256 (seulement `refs/pull/N/head`, vérifié par `git ls-remote`) → la CI vérifie la tête de la branche, pas le résultat de la fusion.

## Raison

Rendre la CI « Qualité » enfin opérationnelle.

## Vérification

Checkout simulé en local depuis GitHub (dépôt SHA-256, `refs/heads/main`) : OK ; syntaxe YAML vérifiée (`yaml.safe_load`). `verificateur` sans objet (aucun code PHP ni config Symfony modifié ; conteneur `php` arrêté). Validation réelle : première exécution sur GitHub après le push.

## Mémoire

`.claude/MEMORY.md` : décision ajoutée (dépôt SHA-256, checkout manuel).

## Message de commit proposé

```
fix(ci): checkout manuel compatible avec le dépôt SHA-256 (actions/checkout échouait)
```
