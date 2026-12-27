#!/usr/bin/env bash
# Fail when a committed API specification is not what the code generates: `make contract-snapshot-check`.
# It leaves the new files in place, so they only need a commit.
set -euo pipefail

make generate-openapi-spec generate-graphql-spec
# Without the bind mount of the development stack the files exist only in the container.
for file in openapi-spec/spec.yaml graphql-spec/spec; do
  docker compose cp "php:/srv/app/.github/${file}" ".github/${file}"
done
changed="$(git status --porcelain --untracked-files=all -- .github/openapi-spec .github/graphql-spec)"
if [[ -n "${changed}" ]]; then
  git --no-pager diff HEAD -- .github/openapi-spec .github/graphql-spec | head -n 200 || true
  printf 'contract-snapshot-check: commit the regenerated files:\n%s\n' "${changed}" >&2
  exit 1
fi
echo 'contract-snapshot-check: both specifications match the code'
