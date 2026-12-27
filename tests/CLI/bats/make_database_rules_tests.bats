#!/usr/bin/env bats

load 'bats-support/load'
load 'bats-assert/load'

@test "make shard-rules accepts the repository" {
  run make shard-rules
  assert_success
  assert_output --partial 'follow the shard-ready rules'
}

@test "make forbid-legacy-stack accepts the repository" {
  run make forbid-legacy-stack
  assert_success
  assert_output --partial 'no MongoDB found'
}

@test "forbid-legacy-stack rejects a removed dependency" {
  printf '%s\n' '{"require": {"ext-mongodb": "*"}}' > "$BATS_TEST_TMPDIR/composer.json"
  run ./scripts/forbid-legacy-stack.sh "$BATS_TEST_TMPDIR"
  assert_failure
  assert_output --partial 'ext-mongodb'
}

@test "forbid-legacy-stack rejects a topic that the service creates, SQS and EMF" {
  mkdir -p "$BATS_TEST_TMPDIR/config"
  while read -r line; do
    printf '%s\n' "$line" > "$BATS_TEST_TMPDIR/config/planted.yaml"
    run ./scripts/forbid-legacy-stack.sh "$BATS_TEST_TMPDIR"
    assert_failure
    assert_output --partial "$line"
  done <<'LINES'
auto_setup: true
"auto_setup": "true"
auto_setup:   yes
auto_setup: '%env(bool:TOPICS)%'
kafka://core.events.v1?auto_setup=1
sqs://localhost/queue
EmfPayload: 1
LINES

  printf '%s\n' 'auto_setup: false' > "$BATS_TEST_TMPDIR/config/planted.yaml"
  run ./scripts/forbid-legacy-stack.sh "$BATS_TEST_TMPDIR"
  assert_success
}

@test "the pooler check accepts statements without session state" {
  run bash -c "echo 'LOG:  execute pdo_1: SELECT id FROM customers' | python3 scripts/check_pooler_statements.py"
  assert_success
}

@test "the pooler check rejects session state and an empty log" {
  run bash -c "printf '%s\n' 'LOG:  statement: SELECT id FROM customers' 'LOG:  statement: SET search_path TO other' | python3 scripts/check_pooler_statements.py"
  assert_failure
  assert_output --partial 'keeps session state: SET search_path TO other'

  run bash -c "python3 scripts/check_pooler_statements.py < /dev/null"
  assert_failure
  assert_output --partial 'proves nothing'
}

@test "make ci runs the shard-ready rules and the legacy stack check" {
  run sed -n '/^ci:/,/^pr-comments:/p' Makefile
  assert_success
  assert_output --partial 'make shard-rules'
  assert_output --partial 'make forbid-legacy-stack'
}
