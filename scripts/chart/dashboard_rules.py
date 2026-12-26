#!/usr/bin/env python3
"""Print the queries of the dashboard as recording rules, so that `promtool check rules` parses them."""
import json
import sys
from pathlib import Path

DASHBOARD = Path(__file__).resolve().parents[2] / "deploy/chart/files/dashboards/core-service-overview.json"


def queries():
    panels = json.loads(DASHBOARD.read_text(encoding="utf-8"))["panels"]
    return [(panel["title"], target["expr"]) for panel in panels for target in panel["targets"]]


def rules():
    expressions = [query.replace("$__rate_interval", "5m").replace("$namespace", "core-service")
                   for _, query in queries()]
    return {"groups": [{"name": "dashboard", "rules": [
        {"record": f"dashboard:query{number}", "expr": query} for number, query in enumerate(expressions)]}]}


if __name__ == "__main__":
    json.dump(rules(), sys.stdout)
