#!/bin/sh
set -e
cd /app
[ $# -gt 0 ] || set -- common
for backend in "$@"; do
  case $backend in
    common)   echo "== Not backend-specific"; vendor/bin/paratest --no-progress ;;
    *)        echo "Unknown backend \"$backend\": common" >&2; exit 1 ;;
  esac
done
