#!/usr/bin/env bash
# Run every release check: `make ci-release` (docs/testing.md, "CI Lanes and Their Release Equivalents").
#
# Usage: release.sh <make target>...
#
# A failed target does not stop the next one. A target that rewrites a tracked file fails the run too,
# because the release would not be the commit that was checked.
# Exit status: 0 every target passed and no tracked file changed; 1 otherwise.
set -uo pipefail

[[ $# -gt 0 ]] || { echo 'ci-release: no target given' >&2; exit 1; }
tracked_changes() {
  git diff HEAD | sha256sum
}

before="$(tracked_changes)" || exit 1
failed=()
for target in "$@"; do
  echo "ci-release: make ${target}"
  # The Makefile declares every goal as phony, so `make` accepts a target that does not exist.
  if ! grep -q -- "^${target}:" Makefile; then
    failed+=("${target} (not in the Makefile)")
  elif ! "${MAKE:-make}" "${target}"; then
    failed+=("${target}")
  fi
done
if [[ "$(tracked_changes)" != "${before}" ]]; then
  git --no-pager diff --stat HEAD
  failed+=('a check rewrote a tracked file')
fi

if [[ ${#failed[@]} -gt 0 ]]; then
  echo '❌ CI release checks failed:' >&2
  printf '  - %s\n' "${failed[@]}" >&2
  exit 1
fi
echo '✅ CI release checks successfully passed'
