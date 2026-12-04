#!/bin/bash
# Exécuté une seule fois, à la première initialisation du volume MariaDB.
# Donne à l'utilisateur applicatif les droits sur les bases de test
# (<base>_test, <base>_test1, ... pour ParaTest), nécessaires à
# `doctrine:database:create --env=test` (dbname_suffix `_test`).
set -eu

db="${MARIADB_DATABASE:-app}"
user="${MARIADB_USER:-app}"

# Le joker "_" de GRANT est échappé pour rester littéral ; "%" couvre les suffixes.
docker_process_sql <<SQL
GRANT ALL PRIVILEGES ON \`${db//_/\\_}\\_test%\`.* TO '${user}'@'%';
FLUSH PRIVILEGES;
SQL
