#!/usr/bin/env bash
# Führt einen Teil der Integrationstests aus (CI-Matrix): Shard INDEX von TOTAL, Dateien reihum verteilt.
# Aufruf aus backend/: bash ../scripts/ci/phpunit-shard.sh INDEX TOTAL [weitere phpunit-Optionen]
# Lokal alles: ./vendor/bin/phpunit --testsuite integration
set -euo pipefail

index="${1:?INDEX (1..TOTAL) fehlt}"
total="${2:?TOTAL fehlt}"
shift 2

mapfile -t all < <(find tests/Integration -name '*Test.php' | LC_ALL=C sort)
[[ "${#all[@]}" -gt 0 ]] || { echo "Keine Integrationstests gefunden (Aufruf aus backend/?)" >&2; exit 1; }

config="phpunit.shard-${index}.xml"
trap 'rm -f "$config"' EXIT
{
  echo '<?xml version="1.0" encoding="UTF-8"?>'
  echo '<phpunit bootstrap="tests/bootstrap.php" colors="true" cacheDirectory=".phpunit.cache">'
  echo '  <testsuites><testsuite name="integration-shard">'
  for i in "${!all[@]}"; do
    if (( i % total == index - 1 )); then
      echo "    <file>${all[$i]}</file>"
      echo "shard ${index}/${total}: ${all[$i]}" >&2
    fi
  done
  echo '  </testsuite></testsuites>'
  echo '</phpunit>'
} > "$config"

php -d memory_limit=-1 ./vendor/bin/phpunit -c "$config" "$@"
