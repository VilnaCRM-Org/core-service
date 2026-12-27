#!/usr/bin/env bats

load 'bats-support/load'
load 'bats-assert/load'

@test "make chart-render writes the same bytes twice" {
  for env in test prod; do
    run make chart-render ENV="$env"
    assert_success
    cp "build/chart-render/$env.yaml" "$BATS_TEST_TMPDIR/first.yaml"
    run make chart-render ENV="$env"
    assert_success
    run cmp "$BATS_TEST_TMPDIR/first.yaml" "build/chart-render/$env.yaml"
    assert_success
    run grep -c '^kind: Rollout$' "build/chart-render/$env.yaml"
    assert_output 1
  done
}

@test "make chart-render writes no file that git sees" {
  run git check-ignore build/chart-render/test.yaml
  assert_success
}

@test "make chart-render needs an environment" {
  run make chart-render ENV=stage
  assert_failure
  assert_output --partial 'ENV=test or ENV=prod'
}
