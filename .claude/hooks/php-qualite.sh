#!/usr/bin/env bash
# Hook PostToolUse (Edit|Write|MultiEdit) : après la création ou la modification d'un
# fichier PHP du projet, lance php-cs-fixer (correction automatique) puis PHPStan sur
# ce seul fichier, dans le conteneur php.
#
# - Entrée : le JSON du hook sur stdin (tool_input.file_path).
# - Fichier non PHP, hors du projet, ou exclu (vendor/, var/) : rien à faire.
# - Conteneur php arrêté : avertissement, sans bloquer.
# - Erreurs PHPStan : code de sortie 2, la sortie est renvoyée à Claude pour correction.

set -u

racine="${CLAUDE_PROJECT_DIR:-$(cd "$(dirname "$0")/../.." && pwd)}"

fichier="$(python3 -c 'import json, sys
d = json.load(sys.stdin)
print((d.get("tool_input") or {}).get("file_path") or (d.get("tool_response") or {}).get("filePath") or "")')"

case "$fichier" in
    *.php) ;;
    *) exit 0 ;;
esac

# Chemin relatif au projet (le dépôt est monté dans /var/www/html du conteneur)
case "$fichier" in
    "$racine"/*) relatif="${fichier#"$racine"/}" ;;
    /*) exit 0 ;;
    *) relatif="$fichier" ;;
esac

case "$relatif" in
    vendor/*|var/*) exit 0 ;;
esac

[ -f "$racine/$relatif" ] || exit 0

cd "$racine" || exit 0

if ! docker compose ps --status running --services 2>/dev/null | grep -qx php; then
    echo "Hook qualité : conteneur php arrêté, php-cs-fixer et PHPStan non lancés sur $relatif." >&2
    exit 0
fi

# 1. Style : correction automatique (respecte les exclusions de .php-cs-fixer.dist.php)
if ! sortie_cs="$(docker compose exec -T php vendor/bin/php-cs-fixer fix --quiet --path-mode=intersection -- "$relatif" 2>&1)"; then
    echo "php-cs-fixer a échoué sur $relatif :" >&2
    echo "$sortie_cs" >&2
    exit 2
fi

# 2. Analyse statique du fichier (configuration phpstan.dist.neon)
if ! sortie_stan="$(docker compose exec -T php vendor/bin/phpstan analyse --memory-limit=1G --no-progress --error-format=raw -- "$relatif" 2>&1)"; then
    echo "PHPStan signale des erreurs dans $relatif :" >&2
    echo "$sortie_stan" >&2
    exit 2
fi

exit 0
