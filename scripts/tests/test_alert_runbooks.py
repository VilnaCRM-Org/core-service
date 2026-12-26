"""Every alert has an owner, a severity and a runbook section that exists."""
import re
from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parents[2]
BASE = "https://github.com/VilnaCRM-Org/core-service/blob/main/docs/operational.md#"


FILES = ROOT / "deploy/chart/files"
# For information only: nobody has to act at once, and the metrics are those of the database.
SCALE_OUT = "alerts-scale-out.yaml"


def rules(*names):
    documents = [yaml.safe_load((FILES / name).read_text(encoding="utf-8")) for name in names]
    return [rule for document in documents for group in document["groups"] for rule in group["rules"]]


def service_rules():
    return rules(*(path.name for path in sorted(FILES.glob("alerts*.yaml")) if path.name != SCALE_OUT))


def test_each_alert_names_its_owner_severity_and_runbook():
    document = (ROOT / "docs/operational.md").read_text(encoding="utf-8")
    anchors = {heading.strip().lower().replace(" ", "-") for heading in re.findall(r"^#+ (.+)$", document, re.M)}
    assert service_rules() and rules(SCALE_OUT)
    for rule in service_rules():
        assert rule["labels"]["severity"] in {"warning", "critical"}
    for rule in rules(SCALE_OUT):
        assert rule["labels"]["severity"] == "info"
    for rule in service_rules() + rules(SCALE_OUT):
        assert rule["labels"]["owner"] == "core-service"
        link = rule["annotations"]["runbook_url"]
        assert link.startswith(BASE)
        assert link.removeprefix(BASE) in anchors, f"{rule['alert']} has no section in docs/operational.md"
        assert link.removeprefix(BASE) == rule["alert"].lower()


def test_each_alert_keeps_the_namespace_that_the_template_replaces():
    for rule in service_rules():
        assert 'namespace="core-service"' in rule["expr"], rule["alert"]
    for rule in rules(SCALE_OUT):
        assert 'namespace="databases"' in rule["expr"] and "core-db-" in rule["expr"], rule["alert"]
