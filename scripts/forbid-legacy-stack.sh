#!/usr/bin/env bash
# Fail when a removed technology comes back: `make forbid-legacy-stack`.
# PostgreSQL replaced MongoDB (#398); Mercure, EMF, direct AWS calls and TLS in the container went
# away for Kubernetes (#401). Documents may name them, and so may this script and its tests.
set -euo pipefail

ROOT_DIR="${1:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
cd "${ROOT_DIR}"
shopt -s nullglob

status=0
checked=0

# forbid <pattern> <reason> <path>...: the reason names what replaced the technology.
forbid() {
  local pattern="$1" reason="$2" path found existing=()
  shift 2
  for path in "$@"; do
    if [ -e "${path}" ]; then
      existing+=("${path}")
    fi
  done
  if [ "${#existing[@]}" -eq 0 ]; then
    return 0
  fi
  checked=1
  # API Platform generates config/reference.php, packages may list a removed one as optional in
  # composer.lock. Git ignores deploy/chart/charts/ (a download) and public/bundles/ (the assets
  # of the installed packages).
  found="$(grep -rnIE "${pattern}" "${existing[@]}" \
    --exclude=reference.php --exclude=composer.lock \
    --exclude-dir=charts --exclude-dir=bundles || true)"
  if [ -n "${found}" ]; then
    printf '%s\nforbid-legacy-stack: %s\n' "${found}" "${reason}" >&2
    status=1
  fi
}

SETTINGS=(.env .env.test docker-compose*.yml Dockerfile composer.json frankenphp config src deploy)

forbid '[Mm][Oo][Nn][Gg][Oo]|[Dd]octrine[-_/][Oo][Dd][Mm]|ODM\\\\' 'PostgreSQL replaced MongoDB (#398)' \
  "${SETTINGS[@]}" symfony.lock Makefile migrations .github/workflows workspace.dsl scripts/check-image.sh
forbid '\bDB_URL\b' 'the database URL is DATABASE_URL (#398)' \
  "${SETTINGS[@]}" scripts/check-image.sh
forbid '[Mm]ercure|MERCURE' 'the Mercure hub is gone (S15.2)' \
  "${SETTINGS[@]}" public templates translations workspace.dsl
forbid 'Emf[A-Z]|[a-z]Emf|\bEMF\b|CloudWatch|cloudWatch|awsEmf' 'metrics are Prometheus series, not EMF records (S15.4)' \
  "${SETTINGS[@]}" public templates translations workspace.dsl
forbid 'Aws\\|SqsClient' 'nothing calls AWS directly; the local queue goes through Messenger (S15.4)' \
  "${SETTINGS[@]}" public templates translations workspace.dsl
forbid 'sqs://|amazon-sqs|aws/aws-sdk' 'Kafka replaced SQS (S15.3)' \
  "${SETTINGS[@]}" symfony.lock public templates translations workspace.dsl
forbid 'auto_setup[^a-z0-9]*(true|yes|on|1|%env)\b' 'the platform creates the topics, not the service (S15.3)' \
  .env .env.test docker-compose*.yml config src deploy
forbid 'auto_https (on|disable)|^[[:space:]]*tls ' 'TLS ends at the edge of the platform (S15.2)' \
  "${SETTINGS[@]}" public templates translations workspace.dsl

if [ -e composer.lock ]; then
  checked=1
  if grep -nE '^ {12}"name": "(mongodb/|doctrine/mongodb)' composer.lock >&2; then
    echo 'forbid-legacy-stack: PostgreSQL replaced MongoDB (#398)' >&2
    status=1
  fi
fi

if [ "${checked}" -eq 0 ]; then
  echo "forbid-legacy-stack: nothing to check in ${ROOT_DIR}" >&2
  exit 1
fi
if [ "${status}" -eq 0 ]; then
  echo 'forbid-legacy-stack: no MongoDB found, nor any other removed technology'
fi
exit "${status}"
