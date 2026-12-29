"""The gateway routes match the API, are never anonymous and leave out what needs a role (CS-9)."""
import json
from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parents[2]
REFERENCE_DATA = ("/api/customer_types", "/api/customer_statuses")
METHODS = {"get", "post", "put", "patch", "delete"}


def expected():
    spec = yaml.safe_load((ROOT / ".github/openapi-spec/spec.yaml").read_text(encoding="utf-8"))
    pairs = {(path, method.upper()) for path, item in spec["paths"].items() for method in item if method in METHODS}
    return {(path, method) for path, method in pairs
            if path != "/api/health" and (method == "GET" or not path.startswith(REFERENCE_DATA))}


def test_the_routes_are_the_api_without_health_and_reference_data_writes():
    routes = json.loads((ROOT / "deploy/routes/core-service.json").read_text(encoding="utf-8"))["routes"]
    assert {(route["pathPattern"], method) for route in routes for method in route["methods"]} == expected()
    for route in routes:
        assert route["anonymous"] is False
        assert route["enforcement"] == "enforce"
        assert route["service"] == "core-service"
        assert route["cors"]["methods"] == route["methods"]


def test_the_chart_registers_the_same_routes():
    copy = ROOT / "deploy/chart/files/routes.json"
    assert copy.read_bytes() == (ROOT / "deploy/routes/core-service.json").read_bytes()
