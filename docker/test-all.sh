#!/bin/sh
set -e
cd /app
[ $# -gt 0 ] || set -- common sqlite ladybug mariadb postgres falkordb
for backend in "$@"; do
  case $backend in
    common)   echo "== Not backend-specific"; vendor/bin/paratest --no-progress --exclude-group sql --exclude-group ladybug --exclude-group falkordb ;;
    sqlite)   echo "== SQLite";     GRAPH_TEST_DATABASE_URL='sqlite:///:memory:'                        vendor/bin/paratest --no-progress --group sql ;;
    ladybug)  echo "== LadybugDB";  vendor/bin/paratest --no-progress --group ladybug ;;
    mariadb)  echo "== MariaDB";    GRAPH_TEST_DATABASE_URL='mysql://app:secret@mariadb:3306/app'       vendor/bin/paratest --no-progress --group sql ;;
    postgres) echo "== PostgreSQL"; GRAPH_TEST_DATABASE_URL='postgresql://app:secret@postgres:5432/app' vendor/bin/paratest --no-progress --group sql ;;
    falkordb) echo "== FalkorDB";   FALKORDB_TEST_HOST=falkordb                                         vendor/bin/paratest --no-progress --group falkordb ;;
    *)        echo "Unknown backend \"$backend\": common, sqlite, ladybug, mariadb, postgres or falkordb" >&2; exit 1 ;;
  esac
done
