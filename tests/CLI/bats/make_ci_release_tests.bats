#!/usr/bin/env bats

load 'bats-support/load'
load 'bats-assert/load'

# A copy of what the check reads, for a planted mistake.
setup() {
  TREE="$BATS_TEST_TMPDIR/tree"
  mkdir -p "$TREE/.github" "$TREE/docs" "$TREE/tests/CLI/bats"
  cp -R .github/workflows "$TREE/.github/"
  cp Makefile "$TREE/"
  cp docs/testing.md "$TREE/docs/"
  cp -R tests/CLI/bats/fixtures "$TREE/tests/CLI/bats/"
  EXEMPT="$TREE/tests/CLI/bats/fixtures/ci-release-exempt-targets.txt"
}

assert_refused() {
  run python3 scripts/check_ci_lanes.py --root "$TREE"
  assert_failure 1
  assert_output --partial "$1"
}

plant_step() {
  printf 'jobs:\n  planted:\n    steps:\n      - run: %s\n' "$1" > "$TREE/.github/workflows/planted.yml"
}

@test "make ci-lanes-check accepts the repository" {
  run make ci-lanes-check
  assert_success
  assert_output --partial 'covers every target'
}

@test "a workflow must not run a target that the release gate does not know" {
  while read -r step; do
    plant_step "$step"
    assert_refused 'planted.yml: `make planted-check` is not in ci'
  done <<'STEPS'
make planted-check
make -s planted-check ARG=1
FOO=1 make docs-check planted-check
cd docs && make planted-check
if ! make planted-check; then exit 1; fi
"make planted-check"
'make planted-check' # A comment.
timeout 60 make -C docs planted-check 2>&1 | tee log
out="$(make planted-check)"
bash -c "make planted-check"
echo "result=$(make planted-check)" >> "$GITHUB_OUTPUT"
STEPS
}

@test "a workflow must name its target literally" {
  plant_step 'make ${{ matrix.target }}'
  assert_refused 'name the make target literally'
}

@test "a text about make and a redirection are no target" {
  for step in 'echo "Run make planted-check, or (make planted-check)"' 'make -j 4 docs-check > log 2>&1' \
    'make docs-check >> "$GITHUB_OUTPUT"' 'if false; then echo "Run make planted-check first"; fi' 'sudo apt-get install -y make jq'; do
    plant_step "$step"
    run python3 scripts/check_ci_lanes.py --root "$TREE"
    assert_success
  done
}

@test "an exemption needs a reason and a workflow" {
  sed -i 's/^start #.*/start/' "$EXEMPT"
  assert_refused 'start has no reason'
  echo 'sh # Opens a shell.' >> "$EXEMPT"
  assert_refused 'sh needs no exemption'
}

@test "ci-release loses no target" {
  sed -i '/^CI_RELEASE_TARGETS/s/ bats / /' "$TREE/Makefile"
  assert_refused 'ci-release lost `bats`'
}

@test "the lane table names only targets that exist" {
  sed -i 's/^behat:/behat-renamed:/' "$TREE/Makefile"
  assert_refused 'docs/testing.md: `make behat` does not exist'
}

@test "ci-release runs every target and names the ones that failed" {
  cat > "$BATS_TEST_TMPDIR/make" <<'SH'
#!/bin/sh
echo "ran $1"
[ "$1" != behat ]
SH
  chmod +x "$BATS_TEST_TMPDIR/make"
  MAKE="$BATS_TEST_TMPDIR/make" run bash scripts/ci/release.sh ci behat no-such-check docs-check
  assert_failure 1
  assert_output --partial 'ran docs-check'
  assert_line '  - behat'
  assert_line '  - no-such-check (not in the Makefile)'
  refute_line '  - ci'

  MAKE="$BATS_TEST_TMPDIR/make" run bash scripts/ci/release.sh ci docs-check
  assert_success
  assert_output --partial 'CI release checks successfully passed'
}

@test "ci-release fails when a check rewrites a tracked file" {
  git init -q "$BATS_TEST_TMPDIR/repository"
  script="$PWD/scripts/ci/release.sh"
  cd "$BATS_TEST_TMPDIR/repository"
  echo old > file
  echo 'formatter:' > Makefile
  git add file Makefile
  git -c user.name=test -c user.email=test@example.com commit -qm test
  printf '#!/bin/sh\necho new > file\n' > "$BATS_TEST_TMPDIR/make"
  chmod +x "$BATS_TEST_TMPDIR/make"
  MAKE="$BATS_TEST_TMPDIR/make" run bash "$script" formatter
  assert_failure 1
  assert_output --partial 'a check rewrote a tracked file'
}

@test "make pin-check accepts the repository" {
  run make pin-check
  assert_success
}

@test "the release counts from the highest tag and leaves composer.json alone" {
  run grep -c "git tag --list 'v\[0-9\]\*' --sort=-v:refname\|version-file: 'var/release-version.json'" .github/workflows/autorelease.yml
  assert_output 2
  run git check-ignore var/release-version.json
  assert_success
  run jq -e 'has("version") | not' composer.json
  assert_success
}

@test "a target in a folded command counts too" {
  printf '      - run: >-\n          make\n          planted-check\n' >> "$TREE/.github/workflows/planted.yml"
  assert_refused 'planted.yml: `make planted-check` is not in ci'
  printf '      - run: |\n          make \\\n            planted-check\n' > "$TREE/.github/workflows/planted.yml"
  assert_refused 'planted.yml: `make planted-check` is not in ci'
}

@test "a template sync leaves the chart and our workflows alone" {
  mapfile -t rules < <(grep -v '^#' .templatesyncignore)
  run git ls-files -- "${rules[@]}"
  assert_success
  for path in deploy/chart/Chart.yaml .github/workflows/{publish,service-ci,service-diff,service-rules,nightly}.yml; do
    assert_line "$path"
  done
  refute_line .github/workflows/tests.yml
  refute_line Makefile
}
