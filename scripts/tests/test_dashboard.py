"""Every query of the dashboard names a metric that exists, and one namespace."""
import re
from pathlib import Path

import pytest

from chart import dashboard_rules

ROOT = Path(__file__).resolve().parents[2]
# Of Caddy and FrankenPHP.
SERVER_METRICS = {"caddy_http_request_duration_seconds_count", "caddy_http_request_duration_seconds_bucket",
                  "frankenphp_busy_threads", "frankenphp_total_threads"}
METRIC = re.compile(r"([a-z_]+)\{")


def service_metrics():
    """`CustomersCreated` is served as `customers_created_total`, or without the end if it is a gauge."""
    names = set()
    for path in (ROOT / "src").rglob("*Metric.php"):
        for name in re.findall(r"return '([A-Z][A-Za-z]+)';", path.read_text(encoding="utf-8")):
            snake = re.sub(r"(?<!^)(?=[A-Z])", "_", name).lower()
            names |= {snake, f"{snake}_total"}
    return names


@pytest.mark.parametrize("title, query", dashboard_rules.queries())
def test_each_query_reads_metrics_that_exist(title, query):
    metrics = METRIC.findall(query)
    assert metrics, title
    assert set(metrics) <= SERVER_METRICS | service_metrics(), title
    assert query.count('namespace="$namespace"') == len(metrics), title
