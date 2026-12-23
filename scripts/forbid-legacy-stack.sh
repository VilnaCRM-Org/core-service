#!/usr/bin/env bash
# Fails when a removed technology comes back. PostgreSQL replaced MongoDB (#398).
set -euo pipefail

ROOT_DIR="${1:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
cd "${ROOT_DIR}"

PATTERN='mongo|doctrine[-_/]odm|ODM\\\\'
PATHS=(
  composer.json composer.lock symfony.lock Dockerfile Makefile
  config src migrations frankenphp .github/workflows
  .env .env.test docker-compose*.yml
)

existing=()
for path in "${PATHS[@]}"; do
  if [ -e "${path}" ]; then
    existing+=("${path}")
  fi
done

if [ "${#existing[@]}" -eq 0 ]; then
  echo "forbid-legacy-stack: nothing to check in ${ROOT_DIR}" >&2
  exit 1
fi

# API Platform generates config/reference.php, and packages may list MongoDB as
# an optional or a conflicting package in composer.lock.
matches="$(grep -rniE "${PATTERN}" "${existing[@]}" --exclude=reference.php --exclude=composer.lock || true)"
if [ -e composer.lock ]; then
  matches+="$(grep -nE '^ {12}"name": "(mongodb/|doctrine/mongodb)' composer.lock || true)"
fi

if [ -n "${matches}" ]; then
  echo "forbid-legacy-stack: MongoDB is no longer part of this service:" >&2
  echo "${matches}" >&2
  exit 1
fi

echo "forbid-legacy-stack: no MongoDB found"
