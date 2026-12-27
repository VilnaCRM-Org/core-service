import importlib.util
import sys
import types
from enum import Enum
from pathlib import Path
from types import SimpleNamespace

import pytest

SCRIPT = Path(__file__).parents[1] / "schemathesis_hooks.py"
TYPES = "/api/customer_types"
STATUSES = "/api/customer_statuses"


class Place(Enum):
    BODY = 1
    HEADER = 2


@pytest.fixture
def hooks(monkeypatch):
    # Both libraries are only in the Schemathesis image.
    library = types.ModuleType("schemathesis")
    library.hook = lambda function: function
    monkeypatch.setitem(sys.modules, "schemathesis", library)
    coverage = types.ModuleType("tracecov")
    coverage.installed = []
    coverage.schemathesis = SimpleNamespace(install=lambda: coverage.installed.append(True))
    monkeypatch.setitem(sys.modules, "tracecov", coverage)
    spec = importlib.util.spec_from_file_location("schemathesis_hooks", SCRIPT)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def info(positive):
    return SimpleNamespace(mode=SimpleNamespace(is_positive=positive))


def send(hooks, path, body, positive=True, parts=None):
    components = {Place[name]: info(valid) for name, valid in (parts or {}).items()}
    meta = SimpleNamespace(generation=info(positive), components=components)
    case = SimpleNamespace(path=path, body=body, meta=meta)
    hooks.before_call(None, case)
    return case.body


def test_the_coverage_report_stays_installed(hooks):
    assert hooks.tracecov.installed == [True]


def test_only_a_repeated_value_is_changed(hooks):
    assert send(hooks, TYPES, {"value": "Prospect"}) == {"value": "Prospect"}
    assert send(hooks, f"{TYPES}/{{ulid}}", {"value": "Prospect", "id": None}) == {
        "value": "Prospect-2",
        "id": None,
    }
    assert send(hooks, TYPES, {"value": "Prospect"}) == {"value": "Prospect-3"}
    assert send(hooks, TYPES, {"value": "Prospect-2"}) == {"value": "Prospect-2-2"}


def test_types_and_statuses_do_not_share_values(hooks):
    send(hooks, TYPES, {"value": "Active"})
    assert send(hooks, STATUSES, {"value": "Active"}) == {"value": "Active"}


def test_a_repeated_longest_value_keeps_its_length(hooks):
    longest = "a" * hooks.MAX_LENGTH
    assert send(hooks, TYPES, {"value": longest}) == {"value": longest}
    repeated = send(hooks, TYPES, {"value": longest})["value"]
    assert repeated != longest
    assert len(repeated) == hooks.MAX_LENGTH


@pytest.mark.parametrize(
    ("path", "body", "positive"),
    [
        (TYPES, {"value": "Prospect"}, False),
        (TYPES, {"value": 1}, True),
        (TYPES, {}, True),
        (TYPES, ["Prospect"], True),
        ("/api/customers", {"value": "Prospect"}, True),
    ],
)
def test_other_requests_stay_as_generated(hooks, path, body, positive):
    send(hooks, TYPES, {"value": "Prospect"})
    assert send(hooks, path, body, positive) == body


def test_the_body_decides_when_another_part_is_invalid(hooks):
    body = {"value": "Prospect"}
    send(hooks, TYPES, body)
    bad_header = send(hooks, TYPES, body, False, {"HEADER": False, "BODY": True})
    assert bad_header == {"value": "Prospect-2"}
    assert send(hooks, TYPES, body, False, {"HEADER": True, "BODY": False}) == body
