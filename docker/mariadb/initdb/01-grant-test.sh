#!/bin/bash
# Exécuté une seule fois, à la première initialisation du volume MariaDB.
# Donne à l'utilisateur applicatif les droits sur les bases de test
# (<base>_test, <base>_test1, ... pour ParaTest), nécessaires à
# `doctrine:database:create --env=test` (dbname_suffix `_test`).
# Pas de « set -eu » : le script est sourcé par l'entrypoint (pour disposer de
# docker_process_sql), ces options s'appliqueraient au shell de l'entrypoint et le
# feraient échouer (« $1: unbound variable »), sans que le GRANT soit exécuté.

db="${MARIADB_DATABASE:-app}"
user="${MARIADB_USER:-app}"

# Le joker "_" de GRANT est échappé pour rester littéral ; "%" couvre les suffixes.
docker_process_sql <<SQL
GRANT ALL PRIVILEGES ON \`${db//_/\\_}\\_test%\`.* TO '${user}'@'%';
FLUSH PRIVILEGES;
SQL
