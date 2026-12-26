#!/usr/bin/env bash
# The two decisions of .github/workflows/nightly.yml.
#   nightly.sh changes            prints run=false if the last attempt on this very commit was green, else run=true
#   nightly.sh report NAME=RESULT ...  opens or updates one issue for a failed run, closes it after a green one
set -euo pipefail

title='The nightly run failed'
repo="repos/${GITHUB_REPOSITORY:?}"

changes() {
  local last
  # A run by hand always runs.
  if [ "${GITHUB_EVENT_NAME:?}" = schedule ]; then
    # The attempt that started last on this commit: a new attempt of an old run counts, whatever was skipped since.
    # Without an answer the tests run.
    last=$(gh api "$repo/actions/workflows/nightly.yml/runs?branch=${GITHUB_REF_NAME:?}&head_sha=${GITHUB_SHA:?}&status=completed&per_page=100" \
      --jq '.workflow_runs | sort_by(.run_started_at) | last | "\(.conclusion) \(.head_sha)"') || last=''
    if [ "$last" = "success ${GITHUB_SHA:?}" ]; then
      echo 'run=false'
      return
    fi
  fi
  echo 'run=true'
}

report() {
  local head issue result failed='' url="${GITHUB_SERVER_URL:?}/$GITHUB_REPOSITORY/actions/runs/${GITHUB_RUN_ID:?}"
  # A new attempt of an old run says nothing about `main` of today.
  if [ "${GITHUB_RUN_ATTEMPT:?}" -gt 1 ]; then
    head=$(gh api "$repo/commits/${GITHUB_REF_NAME:?}" --jq .sha)
    if [ "$head" != "${GITHUB_SHA:?}" ]; then
      echo 'nightly: an old commit, the issue stays as it is'
      return
    fi
  fi

  # Only an issue that this workflow opened itself.
  issue=$(gh api "$repo/issues?state=open&creator=github-actions%5Bbot%5D&per_page=100" \
    --jq "[.[] | select(.title == \"$title\" and .pull_request == null) | .number][0] // empty")

  for result in "$@"; do
    [ "${result#*=}" = success ] || failed+="- ${result%%=*}: ${result#*=}"$'\n'
  done

  if [ -n "$failed" ] && [ -n "$issue" ]; then
    gh api "$repo/issues/$issue/comments" -f body="$url"$'\n\n'"$failed" --silent
    echo "nightly: updated issue $issue"
  elif [ -n "$failed" ]; then
    gh api "$repo/issues" -f title="$title" -f body="$url"$'\n\n'"$failed"$'\n''The next green run closes this issue.' --silent
    echo 'nightly: opened an issue'
  elif [ -n "$issue" ]; then
    gh api "$repo/issues/$issue/comments" -f body="Green again: $url" --silent
    gh api -X PATCH "$repo/issues/$issue" -f state=closed --silent
    echo "nightly: closed issue $issue"
  else
    echo 'nightly: green'
  fi
}

case "${1:-}" in
  changes) changes ;;
  report)
    shift
    [ $# -gt 0 ] || { echo 'nightly: no results' >&2; exit 2; }
    report "$@"
    ;;
  *)
    echo 'usage: nightly.sh changes | report NAME=RESULT ...' >&2
    exit 2
    ;;
esac
