"""Tests of scripts/check_workflow_pins.py."""
import pytest

import check_workflow_pins as pins

SHA = "036cfaf8e260906fcd76efee54c4fb06645e1bb3"
OURS = "VilnaCRM-Org/bootstrap-infrastructure/.github/workflows/service-ci.yml"


@pytest.mark.parametrize("line", [
    f"    uses: {OURS}@{SHA} # v0.83.0",
    f"    uses: '{OURS}@{SHA}' # v0.83.0",
    "    uses: ./.github/workflows/bats-tests.yml",
    "      - uses: actions/checkout@v4",
    f"    # uses: {OURS}@main",
])
def test_accepted(line):
    assert pins.problem(line) is None


@pytest.mark.parametrize("line", [
    f"    uses: {OURS}@main",
    f"    uses: {OURS}@v0.83.0",
    f"    uses: {OURS}@{SHA}",
    f"    uses: {OURS}@{SHA} # main",
    f"    uses: {OURS}@{SHA[:12]} # v0.83.0",
    f"    uses: {OURS.lower()}@main",
    f'    "uses": "{OURS}@main"',
    f"  release: {{ uses: {OURS}@main }}",
    "    uses: >-",
    '    uses: "VilnaCRM-\\u004frg/bootstrap-infrastructure/.github/workflows/service-ci.yml@main"',
    "    uses: &caller x",
])
def test_refused(line):
    assert pins.problem(line)


def test_the_place_is_named_and_an_empty_tree_is_no_success(tmp_path):
    assert "nothing was checked" in pins.check(tmp_path)[0]
    folder = tmp_path / ".github/workflows"
    folder.mkdir(parents=True)
    (folder / "caller.yaml").write_text(f"jobs:\n  a:\n    uses: {OURS}@main\n", encoding="utf-8")
    assert pins.check(tmp_path)[0].startswith(".github/workflows/caller.yaml:3: pin it")
