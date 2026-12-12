# Entrée `symfony/security-csrf` dans `symfony.lock`

- **Date** : 2026-12-12 13:07
- **Branche** : feature/11-lasts-lots

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | diagnostic du message de Composer, ajout de l'entrée, contrôle, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `symfony.lock` — modifié
- `documentation-dev/2026-12-12_13-07_Entree-security-csrf-symfony-lock.md` — créé

## Résumé des changements

- Ajout de `"symfony/security-csrf": { "version": "7.4" }` dans `symfony.lock` (entrée sans recette).

## Raison

À chaque `composer install` / `update`, Symfony Flex affichait « Skipping recipe for symfony/security-csrf: all versions of the recipe conflict with your package versions. » : le paquet (v7.4.25) n'avait pas d'entrée dans `symfony.lock`, Flex tentait donc d'appliquer une recette qui ne s'applique à aucune version. La configuration correspondante (`config/packages/csrf.yaml`, CSRF sans état pour `submit`, `authenticate`, `logout`) existe déjà depuis le squelette (`8e4f0fc`) ; rien ne manquait.

## Vérification

Sans objet pour `verificateur` (aucun code PHP, Twig ni YAML modifié). Contrôles faits : `symfony.lock` reste du JSON valide ; `composer install --no-scripts` répond « Nothing to install, update or remove » sans le message ; `composer validate` OK.

## Mémoire

Inchangé.

## Message de commit proposé

```
chore: entrée symfony/security-csrf dans symfony.lock (message de recette Flex)
```
