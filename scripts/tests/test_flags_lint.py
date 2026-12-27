"""Every flag is off, both environments hold every flag that the code uses, and nothing else passes."""
from pathlib import Path

import flags_lint
import pytest

ROOT = Path(__file__).resolve().parents[2]
VALID = """
core-service.new-search:
  codeDefault: false
  variations: { "on": true, "off": false }
  defaultRule: { variation: "off" }
"""


def repository(folder, test=VALID, prod=VALID, code=""):
    (folder / "deploy/flags").mkdir(parents=True)
    (folder / "src/Core").mkdir(parents=True)
    (folder / "deploy/flags/test.yaml").write_text(test, encoding="utf-8")
    (folder / "deploy/flags/prod.yaml").write_text(prod, encoding="utf-8")
    (folder / "src/Core/Search.php").write_text(code, encoding="utf-8")
    return folder


def test_the_flags_of_this_repository_are_valid():
    assert list(flags_lint.problems(ROOT)) == []


def test_a_flag_that_the_code_uses_is_accepted(tmp_path):
    root = repository(tmp_path, test=VALID + "  disable: true\n", code="$flags->isEnabled('core-service.new-search', $id)")
    assert list(flags_lint.problems(root)) == []


@pytest.mark.parametrize("environment", ["test", "prod"])
def test_a_flag_that_is_removed_while_the_code_uses_it_is_refused(tmp_path, environment):
    root = repository(tmp_path, **{environment: "{}"}, code='const FLAG = "core-service.new-search";')
    assert list(flags_lint.problems(root)) == [
        f"deploy/flags/{environment}.yaml: core-service.new-search is missing, but src/Core/Search.php uses it"
    ]


@pytest.mark.parametrize("name", ["core-service.New", "core-service.a_b"])
def test_a_name_in_the_code_that_no_flag_can_have_is_refused(tmp_path, name):
    found = list(flags_lint.problems(repository(tmp_path, code=f"'{name}'")))
    assert [name in line for line in found] == [True, True]


def test_a_file_that_is_no_text_is_refused(tmp_path):
    root = repository(tmp_path)
    (root / "deploy/flags/test.yaml").write_bytes(b"\xff")
    assert [line.split(":")[0] for line in flags_lint.problems(root)] == ["deploy/flags/test.yaml"]


@pytest.mark.parametrize(("old", "new", "problem"), [
    ("core-service.new-search", "website.new-search", "the name is not"),
    ("core-service.new-search", "core-service.New_Search", "the name is not"),
    ("codeDefault: false", "codeDefault: true", "codeDefault must be False"),
    ("codeDefault: false", "codeDefault: 0", "codeDefault must be False"),
    ('  defaultRule: { variation: "off" }\n', "", "defaultRule must be"),
    ('variation: "off"', 'variation: "on"', "defaultRule must be"),
    ('variation: "off"', 'percentage: { "on": 1, "off": 99 }', "defaultRule must be"),
    ('"off": false', '"off": true', "variations must be"),
    ('"off": false', '"off": false, other: true', "variations must be"),
    ("codeDefault: false", "codeDefault: false\n  targeting: []", "targeting is not allowed"),
    ("codeDefault: false", "codeDefault: false\n  scheduledRollout: []", "scheduledRollout is not allowed"),
    ("codeDefault: false", "codeDefault: false\n  disable: 1", "disable must be true or false"),
    ("codeDefault: false", "codeDefault: false\n  codeDefault: false", "repeated keys: codeDefault"),
    (VALID, "core-service.new-search: false", "is not a mapping"),
    (VALID, "[]", "is not a mapping of flags"),
    (VALID, "", "is not a mapping of flags"),
    (VALID, "a: [", "expected"),
    ("codeDefault: false", "codeDefault: 2020-99-99", "month must be"),
])
def test_anything_else_is_refused(tmp_path, old, new, problem):
    found = list(flags_lint.problems(repository(tmp_path, prod=VALID.replace(old, new))))
    assert found and all(line.startswith("deploy/flags/prod.yaml: ") for line in found)
    assert any(problem in line for line in found)


def test_a_missing_file_is_refused(tmp_path):
    root = repository(tmp_path)
    (root / "deploy/flags/prod.yaml").unlink()
    assert len(list(flags_lint.problems(root))) == 1


@pytest.mark.parametrize(("prod", "status", "output"), [
    (VALID, 0, "The feature flags are valid."),
    ("[]", 1, "deploy/flags/prod.yaml: is not a mapping of flags"),
])
def test_the_exit_status_tells_the_result(tmp_path, monkeypatch, capsys, prod, status, output):
    monkeypatch.setattr("sys.argv", ["flags_lint.py", "--root", str(repository(tmp_path, prod=prod))])
    assert flags_lint.main() == status
    assert capsys.readouterr().out.strip() == output
