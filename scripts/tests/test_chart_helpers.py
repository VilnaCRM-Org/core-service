"""Tests of scripts/chart/platform_check.py and scripts/chart/readiness.py."""

import pytest

from chart import platform_check, readiness

SEALED = "AD005 SealedSecret/core-service: bitnami.com/v1alpha1 SealedSecret is not an admitted kind"


def pod(priority="vilna-test", cpu="100m", memory="192Mi", labels=None):
    resources = {"requests": {"cpu": cpu, "memory": memory}, "limits": {"memory": "384Mi"}}
    return {"metadata": {"labels": labels or {}},
            "spec": {"priorityClassName": priority, "containers": [{"resources": resources}]}}


def rollout(**options):
    return {"kind": "Rollout", "metadata": {"name": "core-service"},
            "spec": {"replicas": 1, "strategy": {"canary": {"maxSurge": 1}}, "template": pod(**options)}}


def test_a_deploy_within_the_limits_is_accepted():
    job = {"kind": "Job", "metadata": {"name": "gate"}, "spec": {"template": pod()}}
    assert platform_check.check([rollout(labels={"vilna.io/egress-valkey": "true"}), job], "test", [SEALED]) == []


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
    return {"sealedSecret": {"encryptedData": sealed or {"DB_URL": "Ag" + "A" * 700}},
            "vilna-service": {"config": {"JWT_PUBLIC_KEYSET": keyset}}}


def test_only_the_output_of_kubeseal_is_ready():
    assert readiness.findings(ready()) == []
    assert readiness.findings(ready({"DB_URL": "Ag" + "A" * 700, "APP_SECRET": "AgPlaceholder"})) == [
        "sealedSecret.encryptedData.APP_SECRET is no output of kubeseal --raw"]
    assert "sealedSecret.encryptedData is empty" in readiness.findings({})


@pytest.mark.parametrize("keyset", [
    None, "", "no json", "[]", '{"keys": []}', '{"keys": [{"kty": "oct", "k": "AQAB"}]}',
    '{"keys": [{"kty": "RSA", "n": "AQAB", "e": "AQAB", "d": "AQAB"}]}',
])
def test_a_keyset_without_a_public_key_is_not_ready(keyset):
    assert readiness.findings(ready(keyset=keyset)) == [
        "vilna-service.config.JWT_PUBLIC_KEYSET holds no public RSA key"]
