#!/bin/sh
set -e
cd /app
[ $# -gt 0 ] || set -- common sqlite ladybug mariadb postgres falkordb neo4j valkey youtrackdb
# COVERAGE=1 loads turbocov and writes a Clover report for each backend to var/coverage/.
if [ -n "$COVERAGE" ]; then
  export PHP_INI_SCAN_DIR="/usr/local/etc/php/conf.d:/usr/local/etc/php/coverage.d"
  mkdir -p var/coverage
fi
for backend in "$@"; do
  opts=--no-progress
  [ -z "$COVERAGE" ] || opts="$opts --cache-directory var/phpunit-cache --coverage-clover var/coverage/$backend.xml"
  case $backend in
    common)   echo "== Not backend-specific"; vendor/bin/paratest $opts --exclude-group sql --exclude-group ladybug --exclude-group falkordb --exclude-group neo4j --exclude-group valkey --exclude-group youtrackdb ;;
    sqlite)   echo "== SQLite";     GRAPH_TEST_DATABASE_URL='sqlite:///:memory:'                        vendor/bin/paratest $opts --group sql ;;
    ladybug)  echo "== LadybugDB";  vendor/bin/paratest $opts --group ladybug ;;
    mariadb)  echo "== MariaDB";    GRAPH_TEST_DATABASE_URL='mysql://app:secret@mariadb:3306/app'       vendor/bin/paratest $opts --group sql ;;
    postgres) echo "== PostgreSQL"; GRAPH_TEST_DATABASE_URL='postgresql://app:secret@postgres:5432/app' vendor/bin/paratest $opts --group sql ;;
    falkordb) echo "== FalkorDB";   FALKORDB_TEST_HOST=falkordb                                         vendor/bin/paratest $opts --group falkordb ;;
    neo4j)    echo "== Neo4j";      NEO4J_TEST_URL='bolt://neo4j:secret-password@neo4j:7687'             vendor/bin/paratest $opts --group neo4j ;;
    valkey)   echo "== Valkey";     VALKEY_TEST_HOST=valkey VALKEY_CLUSTER_TEST_SEED=valkey-cluster:7000 vendor/bin/paratest $opts --group valkey ;;
    youtrackdb) echo "== YouTrackDB"; vendor/bin/paratest $opts --group youtrackdb ;;
    *)        echo "Unknown backend \"$backend\": common, sqlite, ladybug, mariadb, postgres, falkordb, neo4j, valkey or youtrackdb" >&2; exit 1 ;;
  esac
done
