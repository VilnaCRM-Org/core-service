#!/usr/bin/env bats

load 'bats-support/load'
load 'bats-assert/load'

@test "release and template-sync jobs read the App key from the org-deploy-app environment" {
  run grep -c 'environment: org-deploy-app' .github/workflows/autorelease.yml .github/workflows/template-sync-app.yml
  assert_success
  assert_line '.github/workflows/autorelease.yml:1'
  assert_line '.github/workflows/template-sync-app.yml:1'
}

@test "pull-request lint workflow uses the default token and does not commit" {
  run cat .github/workflows/code-lint-and-prettify.yml
  assert_success
  refute_output --partial 'VILNACRM_APP'
  refute_output --partial 'create-github-app-token'
  refute_output --partial 'git-auto-commit-action'
  refute_output --partial 'GPG'
  assert_output --partial 'persist-credentials: false'
  assert_output --partial 'git status --porcelain'
  assert_output --partial 'GITHUB_TOKEN: ${{ github.token }}'
}

@test "no pull-request workflow reads the App key" {
  run grep -l 'pull_request' .github/workflows/*.yml
  assert_success
  for f in $output; do
    run grep -q 'VILNACRM_APP' "$f"
    assert_failure
  done
}

@test "the pull-request job for the OpenAPI specification fails instead of committing" {
  run cat .github/workflows/openapi-diff.yml
  assert_success
  refute_output --partial 'add-and-commit'
  refute_output --partial 'persist-credentials: true'
  assert_output --partial 'git status --porcelain'
}

@test "the jobs with the App key pin their actions and get no default token" {
  for f in autorelease.yml template-sync-app.yml; do
    run grep -E '^permissions: \{\}$' ".github/workflows/$f"
    assert_success
  done
  run grep -hE '^ +(- )?uses: ' .github/workflows/autorelease.yml .github/workflows/template-sync-app.yml
  assert_success
  for line in "${lines[@]}"; do
    [[ "$line" =~ @[0-9a-f]{40} ]] || fail "not pinned by commit: $line"
  done
}
