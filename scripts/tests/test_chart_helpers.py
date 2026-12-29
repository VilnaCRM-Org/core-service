"""Tests of scripts/chart/platform_check.py and scripts/chart/readiness.py."""
import copy

import pytest

from chart import platform_check, readiness

OWNED = {"app.kubernetes.io/part-of": "vilnacrm", "vilna.io/cost-center": "core-service", "vilna.io/owner": "platform"}


def pod(priority="vilna-test", cpu="100m", memory="192Mi", labels=None, limit="384Mi"):
    resources = {"requests": {"cpu": cpu, "memory": memory}, "limits": {"cpu": "1", "memory": limit}}
    return {"metadata": {"labels": {**OWNED, **(labels or {})}},
            "spec": {"priorityClassName": priority, "containers": [{"resources": resources}]}}


def rollout(**options):
    return {"apiVersion": "v1", "kind": "Rollout", "metadata": {"name": "core-service", "labels": OWNED},
            "spec": {"replicas": 1, "strategy": {"canary": {"maxSurge": 1}}, "template": pod(**options)}}


def test_a_deploy_within_the_limits_is_accepted():
    job = {"apiVersion": "v1", "kind": "Job", "metadata": {"name": "gate-0123456789", "labels": OWNED}, "spec": {"template": pod()}}
    assert platform_check.check([rollout(labels={"vilna.io/egress-valkey": "true"}), job], "test", []) == []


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
                "spec": {"metrics": [{"name": "k6", "provider": {"job": {"spec": {"template": pod(cpu="1m", memory="1Mi", limit="1Mi")}}}}]}}
    problems = platform_check.check([policy, analysis, rollout()], "test", ["AD001 Rollout/core-service: bad"])
    assert len(problems) == 3


def route_job(image=platform_check.ROUTE_IMAGE, command=("/app/service", "route-register"), memory="64Mi"):
    template = pod(cpu="50m", memory=memory, limit="128Mi")
    template["spec"]["containers"][0].update(image=image, command=list(command))
    return {"kind": "AnalysisTemplate", "metadata": {"name": "route-register"},
            "spec": {"metrics": [{"name": "routes", "provider": {"job": {"spec": {"template": template}}}}]}}


def test_the_job_that_registers_the_routes_is_admitted_and_counts_beside_the_canary():
    assert platform_check.check([rollout(), route_job()], "test", []) == []
    assert platform_check.check([rollout(), route_job(memory="129Mi")], "test", []) == [
        "memory request (Mi): a deploy needs 513, the quota is 512"]


@pytest.mark.parametrize("change", [{"image": "ghcr.io/vilnacrm-org/other@sha256:" + "0" * 64}, {"command": ["sh"]}])
def test_another_job_of_the_canary_is_refused(change):
    assert platform_check.check([rollout(), route_job(**change)], "test", []) == [
        "AnalysisTemplate/route-register: the metric routes creates a Job, which the platform refuses"]



def test_the_job_of_the_routes_has_no_other_container():
    job = route_job()
    for _, _, pod_template in platform_check.job_templates([job]):
        pod_template["spec"]["initContainers"] = pod()["spec"]["containers"]
    assert any("creates a Job" in line for line in platform_check.check([rollout(), job], "test", []))

@pytest.mark.parametrize("place", ["containers", "initContainers"])
@pytest.mark.parametrize("kind", ["cpu", "memory"])
def test_a_container_without_a_limit_is_refused(place, kind):
    item = rollout()
    extra = copy.deepcopy(pod(cpu="1m", memory="1Mi", limit="1Mi")["spec"]["containers"][0])
    del extra["resources"]["limits"][kind]
    item["spec"]["template"]["spec"].setdefault(place, []).append({"name": "extra", **extra})
    assert platform_check.check([item], "test", []) == [
        f"Rollout/core-service: the container extra has no limit of {kind}"]


def test_an_init_container_counts_only_above_the_others():
    item = rollout()
    item["spec"]["template"]["spec"]["initContainers"] = pod(memory="192Mi")["spec"]["containers"]
    assert platform_check.check([item], "test", []) == []
    item["spec"]["template"]["spec"]["initContainers"] = pod(memory="300Mi")["spec"]["containers"]
    assert platform_check.check([item], "test", []) == ["memory request (Mi): a deploy needs 600, the quota is 512"]


@pytest.mark.parametrize("endpoint", [{}, {"followRedirects": True}])
def test_a_scraper_that_follows_redirects_is_refused(endpoint):
    item = thing("ServiceMonitor", spec={"endpoints": [{"path": "/metrics", **endpoint}]})
    assert planted(item) == ["ServiceMonitor/planted: /metrics follows redirects"]


def test_a_hook_job_with_a_fixed_name_is_refused():
    job = {"kind": "Job", "metadata": {"name": "core-service-migrate", "labels": OWNED}, "spec": {"template": pod()}}
    assert planted(job) == ["Job/core-service-migrate: the name must end in the hash of the release"]


def ready(sealed=None, keyset='{"keys": [{"kty": "RSA", "n": "AQAB", "e": "AQAB"}]}'):
    return {"sealedSecret": {"encryptedData": sealed or {"APP_SECRET": "Ag" + "A" * 700}},
            "migration": {"encryptedPassword": "Ag" + "A" * 700},
            "vilna-service": {"config": {"JWT_PUBLIC_KEYSET": keyset}}}


def test_only_the_output_of_kubeseal_is_ready():
    sealed = "Ag" + "A" * 700
    values = ready({"DATABASE_PASSWORD": sealed, "APP_SECRET": "AgPlaceholder"})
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
