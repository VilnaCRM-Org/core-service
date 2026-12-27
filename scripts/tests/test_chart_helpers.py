"""Tests of scripts/chart/platform_check.py and scripts/chart/readiness.py."""
import copy

import pytest

from chart import platform_check, readiness

SEALED = "AD005 SealedSecret/core-service: bitnami.com/v1alpha1 SealedSecret is not an admitted kind"


def pod(priority="vilna-test", cpu="100m", memory="192Mi", labels=None, limit="384Mi"):
    resources = {"requests": {"cpu": cpu, "memory": memory}, "limits": {"memory": limit}}
    return {"metadata": {"labels": labels or {}},
            "spec": {"priorityClassName": priority, "containers": [{"resources": resources}]}}


def rollout(**options):
    return {"kind": "Rollout", "metadata": {"name": "core-service"},
            "spec": {"replicas": 1, "strategy": {"canary": {"maxSurge": 1}}, "template": pod(**options)}}


def test_a_deploy_within_the_limits_is_accepted():
    job = {"kind": "Job", "metadata": {"name": "gate"}, "spec": {"template": pod()}}
    assert platform_check.check([rollout(labels={"vilna.io/egress-valkey": "true"}), job], "test", [SEALED]) == []


def worker(strategy="Recreate", **options):
    return {"kind": "Deployment", "metadata": {"name": "worker"},
            "spec": {"replicas": 1, "strategy": {"type": strategy}, "template": pod(limit="256Mi", **options)}}


def test_a_worker_counts_for_the_quota():
    assert platform_check.check([rollout(), worker(memory="128Mi")], "test", []) == []
    problems = platform_check.check([rollout(), worker(memory="129Mi")], "test", [])
    assert problems == ["memory request (Mi): a deploy needs 513, the quota is 512"]


def test_a_worker_that_is_replaced_while_it_runs_counts_twice():
    problems = platform_check.check([rollout(), worker("RollingUpdate", memory="128Mi")], "test", [])
    assert any("memory request (Mi): a deploy needs 640" in problem for problem in problems)


def test_a_worker_needs_a_priority_class():
    problems = platform_check.check([worker(priority=None)], "test", [])
    assert problems == ["Deployment/worker: wrong priority class None"]


@pytest.mark.parametrize("options, message", [
    ({"priority": "vilna-prod"}, "wrong priority class vilna-prod"),
    ({"labels": {"vilna.io/egress-mail": "true"}}, "unknown egress class mail"),
    ({"memory": "300Mi"}, "memory request (Mi): a deploy needs 600, the quota is 512"),
    ({"cpu": "1"}, "CPU request (m): a deploy needs 2000, the quota is 500"),
])
def test_a_deploy_over_a_limit_is_refused(options, message):
    problems = platform_check.check([rollout(**options)], "test", [])
    assert len(problems) == 1 and message in problems[0]


def test_what_the_platform_owns_or_refuses_is_reported():
    policy = {"kind": "NetworkPolicy", "metadata": {"name": "own"}}
    analysis = {"kind": "AnalysisTemplate", "metadata": {"name": "smoke"},
                "spec": {"metrics": [{"name": "k6", "provider": {"job": {}}}]}}
    problems = platform_check.check([policy, analysis, rollout()], "test", ["AD001 Rollout/core-service: bad"])
    assert len(problems) == 3


def ready(sealed=None, keyset='{"keys": [{"kty": "RSA", "n": "AQAB", "e": "AQAB"}]}'):
    return {"sealedSecret": {"encryptedData": sealed or {"APP_SECRET": "Ag" + "A" * 700}},
            "migration": {"encryptedDatabaseUrl": "Ag" + "A" * 700},
            "vilna-service": {"config": {"JWT_PUBLIC_KEYSET": keyset}}}


def test_only_the_output_of_kubeseal_is_ready():
    sealed = "Ag" + "A" * 700
    values = ready({"DATABASE_URL": sealed, "APP_SECRET": "AgPlaceholder"})
    assert readiness.findings(values) == ["sealedSecret.encryptedData.APP_SECRET is no output of kubeseal --raw"]
    complete = copy.deepcopy(values)
    complete["sealedSecret"]["encryptedData"].pop("APP_SECRET")
    assert readiness.findings(complete) == []
    assert "sealedSecret.encryptedData is empty" in readiness.findings({})


@pytest.mark.parametrize("migration", [{}, {"encryptedDatabaseUrl": "AgPlaceholder"}])
def test_the_url_of_the_migration_job_must_be_sealed_too(migration):
    values = {**ready(), "migration": migration}
    assert readiness.findings(values) == ["migration.encryptedDatabaseUrl is no output of kubeseal --raw"]


@pytest.mark.parametrize("keyset", [
    None, "", "no json", "[]", '{"keys": []}', '{"keys": [{"kty": "oct", "k": "AQAB"}]}',
    '{"keys": [{"kty": "RSA", "n": "AQAB", "e": "AQAB", "d": "AQAB"}]}',
])
def test_a_keyset_without_a_public_key_is_not_ready(keyset):
    assert readiness.findings(ready(keyset=keyset)) == [
        "vilna-service.config.JWT_PUBLIC_KEYSET holds no public RSA key"]
