"""Every alert has an owner, a severity and a runbook section that exists."""
import re
from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parents[2]
BASE = "https://github.com/VilnaCRM-Org/core-service/blob/main/docs/operational.md#"


def rules():
    groups = yaml.safe_load((ROOT / "deploy/chart/files/alerts.yaml").read_text(encoding="utf-8"))["groups"]
    return [rule for group in groups for rule in group["rules"]]


def test_each_alert_names_its_owner_severity_and_runbook():
    document = (ROOT / "docs/operational.md").read_text(encoding="utf-8")
    anchors = {heading.strip().lower().replace(" ", "-") for heading in re.findall(r"^#+ (.+)$", document, re.M)}
    assert rules()
    for rule in rules():
        assert rule["labels"]["owner"] == "core-service"
        assert rule["labels"]["severity"] in {"warning", "critical"}
        link = rule["annotations"]["runbook_url"]
        assert link.startswith(BASE)
        assert link.removeprefix(BASE) in anchors, f"{rule['alert']} has no section in docs/operational.md"
        assert link.removeprefix(BASE) == rule["alert"].lower()


def test_each_alert_keeps_the_namespace_that_the_template_replaces():
    for rule in rules():
        assert 'namespace="core-service"' in rule["expr"], rule["alert"]
