# Hook Claude Code : php-cs-fixer et PHPStan après chaque fichier PHP

- **Date** : 2026-12-05 08:23
- **Branche** : feature/09-commande-and-workflow

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | script du hook, configuration, tests, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `.claude/hooks/php-qualite.sh` — créé
- `.claude/settings.json` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Hook `PostToolUse` sur `Edit|Write|MultiEdit` (réglages du projet, versionnés) qui appelle `.claude/hooks/php-qualite.sh`.
- Le script ne traite que les fichiers `.php` du projet (hors `vendor/` et `var/`), puis lance dans le conteneur php :
  1. `php-cs-fixer fix` sur le fichier (correction automatique, exclusions de `.php-cs-fixer.dist.php` respectées) ;
  2. `phpstan analyse` sur le fichier (configuration `phpstan.dist.neon`).
- Erreur PHPStan → code 2 : la sortie est renvoyée à Claude, qui doit corriger. Conteneur php arrêté → simple avertissement, rien n'est bloqué.
- `jq` absent de l'hôte : le JSON du hook est lu avec `python3`.

## Raison

Corriger le style et détecter les erreurs de typage dès l'écriture d'un fichier PHP, sans attendre la CI.

## Vérification

Pas de code applicatif modifié (`verificateur` sans objet). Tests manuels : fichier propre → code 0, aucune modification ; fichier temporaire mal formaté avec erreur de type → reformaté et erreur PHPStan remontée (code 2) ; création réelle d'un fichier PHP par l'outil Write → hook déclenché et fichier reformaté. Fichiers temporaires supprimés.

## Mémoire

`.claude/MEMORY.md` : décision « qualité » complétée (hook).

## Message de commit proposé

```
chore(claude): hook php-cs-fixer + PHPStan après chaque modification de fichier PHP
```
