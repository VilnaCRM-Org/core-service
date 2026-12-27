"""Tests of scripts/chart/platform_check.py and scripts/chart/readiness.py."""
import copy

import pytest

from chart import platform_check, readiness

SEALED = "AD005 SealedSecret/core-service: bitnami.com/v1alpha1 SealedSecret is not an admitted kind"


OWNED = {"app.kubernetes.io/part-of": "vilnacrm", "vilna.io/cost-center": "core-service", "vilna.io/owner": "platform"}


def pod(priority="vilna-test", cpu="100m", memory="192Mi", labels=None, limit="384Mi"):
    resources = {"requests": {"cpu": cpu, "memory": memory}, "limits": {"memory": limit}}
    return {"metadata": {"labels": {**OWNED, **(labels or {})}},
            "spec": {"priorityClassName": priority, "containers": [{"resources": resources}]}}


def rollout(**options):
    return {"apiVersion": "v1", "kind": "Rollout", "metadata": {"name": "core-service", "labels": OWNED},
            "spec": {"replicas": 1, "strategy": {"canary": {"maxSurge": 1}}, "template": pod(**options)}}


def test_a_deploy_within_the_limits_is_accepted():
    job = {"apiVersion": "v1", "kind": "Job", "metadata": {"name": "gate", "labels": OWNED}, "spec": {"template": pod()}}
    assert platform_check.check([rollout(labels={"vilna.io/egress-valkey": "true"}), job], "test", [SEALED]) == []


def worker(strategy="Recreate", **options):
    return {"apiVersion": "v1", "kind": "Deployment", "metadata": {"name": "worker", "labels": OWNED},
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
            "migration": {"encryptedPassword": "Ag" + "A" * 700},
            "vilna-service": {"config": {"JWT_PUBLIC_KEYSET": keyset}}}


def test_only_the_output_of_kubeseal_is_ready():
    sealed = "Ag" + "A" * 700
    values = ready({"DATABASE_URL": sealed, "APP_SECRET": "AgPlaceholder"})
    assert readiness.findings(values) == ["sealedSecret.encryptedData.APP_SECRET is no output of kubeseal --raw"]
    complete = copy.deepcopy(values)
    complete["sealedSecret"]["encryptedData"].pop("APP_SECRET")
    assert readiness.findings(complete) == []
    assert "sealedSecret.encryptedData is empty" in readiness.findings({})


@pytest.mark.parametrize("migration", [{}, {"encryptedPassword": "AgPlaceholder"}])
def test_the_password_of_the_migration_job_must_be_sealed_too(migration):
    values = {**ready(), "migration": migration}
    assert readiness.findings(values) == ["migration.encryptedPassword is no output of kubeseal --raw"]


@pytest.mark.parametrize("keyset", [
    None, "", "no json", "[]", '{"keys": []}', '{"keys": [{"kty": "oct", "k": "AQAB"}]}',
    '{"keys": [{"kty": "RSA", "n": "AQAB", "e": "AQAB", "d": "AQAB"}]}',
])
def test_a_keyset_without_a_public_key_is_not_ready(keyset):
    assert readiness.findings(ready(keyset=keyset)) == [
        "vilna-service.config.JWT_PUBLIC_KEYSET holds no public RSA key"]


def thing(kind, api="v1", **more):
    return {"apiVersion": api, "kind": kind, "metadata": {"name": "planted"}, **more}


def role(**rule):
    return thing("Role", rules=[{"apiGroups": [""], "resources": ["configmaps"], "verbs": ["get"], **rule}])


def binding(kind):
    return thing("RoleBinding", roleRef={"kind": kind, "name": "planted"})


def planted(*items):
    return platform_check.check([rollout(), *items], "test", [])


def test_two_small_roles_are_accepted():
    assert planted(role(), role(resources=["pods/log"]), binding("Role")) == []


@pytest.mark.parametrize(("item", "problem"), [
    (role(verbs=["*"]), "the verb * is not allowed"),
    (role(resources=["*"]), "a wildcard"),
    (role(apiGroups=["*"]), "a wildcard"),
    (role(resources=["secrets"]), "it reaches Secrets"),
    (role(verbs=["get", "escalate"]), "the verb escalate"),
    (role(verbs=["bind"]), "the verb bind"),
    (role(verbs=["impersonate"]), "the verb impersonate"),
    (binding("ClusterRole"), "must refer to a Role"),
])
def test_wide_rights_are_refused(item, problem):
    assert len(planted(item)) == 1 and problem in planted(item)[0]


def test_a_third_role_is_refused():
    assert planted(role(), role(), role()) == ["3 Roles, at most 2 are allowed"]


@pytest.mark.parametrize("kind", [
    "ClusterRole", "ClusterRoleBinding", "Cluster", "CronJob", "CustomResourceDefinition", "DaemonSet", "List",
    "Namespace", "PersistentVolume", "PersistentVolumeClaim", "Pod", "StatefulSet",
])
def test_a_kind_that_the_chart_must_not_have_is_refused(kind):
    assert planted(thing(kind)) == [f"{kind}/planted: the chart must not have this kind"]


def test_an_object_of_another_namespace_is_refused():
    item = thing("SealedSecret")
    item["metadata"]["namespace"] = "databases"
    assert planted(item) == ["SealedSecret/planted: it belongs to another namespace"]


@pytest.mark.parametrize("scope", ["cluster-wide", "namespace-wide"])
def test_a_secret_with_a_wide_seal_is_refused(scope):
    item = thing("SealedSecret")
    item["metadata"]["annotations"] = {f"sealedsecrets.bitnami.com/{scope}": "true"}
    assert planted(item) == ["SealedSecret/planted: seal it for one name and namespace"]


@pytest.mark.parametrize("source", ["ephemeral", "hostPath", "persistentVolumeClaim"])
def test_a_volume_that_keeps_data_is_refused(source):
    item = rollout()
    item["spec"]["template"]["spec"]["volumes"] = [{"name": "tmp", "emptyDir": {}}, {"name": "data", source: {}}]
    assert platform_check.check([item], "test", []) == [
        "Rollout/core-service: the volume data is not temporary or read-only"]


@pytest.mark.parametrize("label", sorted(OWNED))
def test_a_workload_without_its_owner_is_refused(label):
    item = copy.deepcopy(rollout())
    del item["metadata"]["labels"][label]
    del item["spec"]["template"]["metadata"]["labels"][label]
    assert platform_check.check([item], "test", []) == [
        f"Rollout/core-service: no label on the object: {label}", f"Rollout/core-service: no label on the pods: {label}"]
