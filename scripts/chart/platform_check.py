#!/usr/bin/env python3
"""Check a render of deploy/chart against the limits of the platform, a step of `make chart-test`.

Usage: helm template ... | platform_check.py --env test|prod --findings FILE

FILE is the output of the offline admission checker of bootstrap-infrastructure for the same render; each
finding fails the check. The rest is what the checker does not look at: the kinds that the chart may have,
objects that keep data, rights in the cluster, Jobs of the Rollouts controller, priority classes, egress
classes, limits of each container, redirects of the metrics scraper, names of the hook Jobs, the labels of
the owner and the quota at the peak of a deploy.

Exit status: 0 clean, 1 findings.
"""
import argparse
import re
import sys

import yaml

# platform/tenancy/values.yaml of bootstrap-infrastructure, size `small`: millicores, MiB, MiB, pods.
QUOTA = {"test": (500, 512, 1024, 10), "prod": (1000, 1024, 2048, 20)}
PRIORITY = {"test": {"vilna-test"}, "prod": {"vilna-prod", "vilna-batch"}}
NAMESPACE = {"test": "core-service-test", "prod": "core-service"}
# Every other kind keeps data, reaches beyond the namespace, belongs to the platform or hides objects from
# this check, as a List does.
ALLOWED_KINDS = {
    "AnalysisTemplate", "ConfigMap", "Deployment", "Job", "PodDisruptionBudget", "PrometheusRule", "Role",
    "RoleBinding", "Rollout", "SealedSecret", "Service", "ServiceAccount", "ServiceMonitor",
}
# The chart has no data of its own: PostgreSQL, Valkey and Kafka are add-ons of the platform.
VOLUMES = {"configMap", "downwardAPI", "emptyDir", "projected", "secret"}
SEAL_SCOPES = {"sealedsecrets.bitnami.com/cluster-wide", "sealedsecrets.bitnami.com/namespace-wide"}
MOST_ROLES = 2
FORBIDDEN_VERBS = {"*", "bind", "escalate", "impersonate"}
WORKLOADS = {"Deployment", "Job", "Rollout"}
OWNER_LABELS = ("app.kubernetes.io/part-of", "vilna.io/cost-center", "vilna.io/owner")
EGRESS_CLASSES = {"databases", "valkey", "kafka", "flags"}
# The one Job of the Rollouts controller that the platform admits: `images.routes` in the values of its add-on
# admission-policies.
ROUTE_IMAGE = ("ghcr.io/vilnacrm-org/api-gateway-service"
               "@sha256:bbd2f9466441471d5e0f754017eacb1f5644f449fca1ffc55a1861924af1a3d3")
ROUTE_COMMAND = ["/app/service", "route-register"]
HOOK_NAME = re.compile(r"-[0-9a-f]{10}$")


def cpu(value):
    text = str(value or 0)
    return float(text[:-1]) if text.endswith("m") else float(text) * 1000


def memory(value):
    text = str(value or "0Mi")
    units = {"Ki": 1 / 1024, "Mi": 1, "Gi": 1024}
    return float(text[:-2]) * units[text[-2:]]


def size(template):
    """CPU request, memory request and memory limit of a pod, and the pod itself. An init container runs alone, so
    it counts only where it needs more than all others together."""
    def needs(container):
        requests, limits = container["resources"]["requests"], container["resources"]["limits"]
        return [cpu(requests.get("cpu")), memory(requests.get("memory")), memory(limits.get("memory"))]

    together = [sum(values) for values in zip(*map(needs, template["spec"]["containers"]))]
    alone = [needs(container) for container in template["spec"].get("initContainers") or []]
    return [*(max(values) for values in zip(together, *alone)), 1]


def job_templates(items):
    """The pods of the Jobs that an AnalysisTemplate creates, with the name of the template and of the metric."""
    for item in items:
        if item["kind"] == "AnalysisTemplate":
            for metric in item["spec"]["metrics"]:
                if "job" in metric["provider"]:
                    yield item["metadata"]["name"], metric["name"], metric["provider"]["job"]["spec"]["template"]


def peak(items):
    """The steady pods, one more pod of each Deployment that rolls, and the canary pods or the Job: the
    Job starts when the canary has ended. A Job of the canary itself runs beside its pods."""
    steady, surge, extra = [0, 0, 0, 0], [0, 0, 0, 0], [[0, 0, 0, 0]]
    beside = [max(values) for values in zip([0, 0, 0, 0], *(size(pod) for _, _, pod in job_templates(items)))]
    for item in items:
        if item["kind"] == "Job":
            extra.append(size(item["spec"]["template"]))
        if item["kind"] == "Deployment":
            pod = size(item["spec"]["template"])
            steady = [have + item["spec"]["replicas"] * more for have, more in zip(steady, pod)]
            if item["spec"]["strategy"]["type"] != "Recreate":
                surge = [have + more for have, more in zip(surge, pod)]
        if item["kind"] == "Rollout":
            pod = size(item["spec"]["template"])
            steady = [have + item["spec"]["replicas"] * more for have, more in zip(steady, pod)]
            surging = item["spec"]["strategy"]["canary"]["maxSurge"]
            extra.append([surging * value + more for value, more in zip(pod, beside)])
    return [have + more + max(values) for have, more, values in zip(steady, surge, zip(*extra))]


def role_problems(name, item):
    """What a Role grants beyond reading or changing named kinds of its own namespace."""
    for rule in item.get("rules") or []:
        if "*" in rule.get("apiGroups", []) + rule.get("resources", []):
            yield f"{name}: a wildcard grants rights that nobody reviewed"
        for verb in sorted(FORBIDDEN_VERBS & set(rule.get("verbs", []))):
            yield f"{name}: the verb {verb} is not allowed"
        if any(resource.split("/")[0] == "secrets" for resource in rule.get("resources", [])):
            yield f"{name}: it reaches Secrets"


def rights(items):
    roles = [item for item in items if item["kind"] == "Role"]
    if len(roles) > MOST_ROLES:
        yield f"{len(roles)} Roles, at most {MOST_ROLES} are allowed"
    for item in items:
        name = f"{item['kind']}/{item['metadata']['name']}"
        if item["kind"] == "Role":
            yield from role_problems(name, item)
        if item["kind"] == "RoleBinding" and item["roleRef"]["kind"] != "Role":
            yield f"{name}: it must refer to a Role of the chart"


def places(items, env):
    """What reaches beyond the namespace or keeps data."""
    for item in items:
        name, metadata = f"{item['kind']}/{item['metadata']['name']}", item["metadata"]
        if item["kind"] not in ALLOWED_KINDS:
            yield f"{name}: the chart must not have this kind"
        if metadata.get("namespace", NAMESPACE[env]) != NAMESPACE[env]:
            yield f"{name}: it belongs to another namespace"
        if item["kind"] == "SealedSecret" and SEAL_SCOPES & set(metadata.get("annotations") or {}):
            yield f"{name}: seal it for one name and namespace"
        if item["kind"] in WORKLOADS:
            for volume in item["spec"]["template"]["spec"].get("volumes") or []:
                if not set(volume) - {"name"} <= VOLUMES:
                    yield f"{name}: the volume {volume['name']} is not temporary or read-only"


def unowned(items):
    for item in items:
        if item["kind"] in WORKLOADS:
            for place, metadata in (("object", item["metadata"]), ("pods", item["spec"]["template"]["metadata"])):
                missing = [label for label in OWNER_LABELS if not (metadata.get("labels") or {}).get(label)]
                if missing:
                    yield f"{item['kind']}/{item['metadata']['name']}: no label on the {place}: {', '.join(missing)}"


def unlimited(items):
    """Containers without a limit of CPU or memory."""
    pods = [(f"{item['kind']}/{item['metadata']['name']}", item["spec"]["template"])
            for item in items if item["kind"] in WORKLOADS]
    pods += [(f"AnalysisTemplate/{name}", pod) for name, _, pod in job_templates(items)]
    for name, pod in pods:
        for container in [*(pod["spec"].get("initContainers") or []), *pod["spec"]["containers"]]:
            missing = [kind for kind in ("cpu", "memory") if not container["resources"]["limits"].get(kind)]
            if missing:
                yield f"{name}: the container {container.get('name')} has no limit of {' and '.join(missing)}"


def scraped(items):
    """The policy vilna-tenancy-metrics: a scraper that follows a redirect could reach any address."""
    for item in items:
        if item["kind"] == "ServiceMonitor":
            for endpoint in item["spec"]["endpoints"]:
                if endpoint.get("followRedirects") is not False:
                    yield f"ServiceMonitor/{item['metadata']['name']}: {endpoint.get('path')} follows redirects"


def hooks(items):
    """Argo CD can read the result of an earlier Job of the same name (bootstrap-infrastructure#923)."""
    for item in items:
        name = item["metadata"]["name"]
        if item["kind"] == "Job" and not HOOK_NAME.search(name):
            yield f"Job/{name}: the name must end in the hash of the release"


def canary_jobs(items):
    for name, metric, pod in job_templates(items):
        containers = pod["spec"].get("initContainers", []) + pod["spec"]["containers"]
        if [(one.get("image"), one.get("command")) for one in containers] != [(ROUTE_IMAGE, ROUTE_COMMAND)]:
            yield f"AnalysisTemplate/{name}: the metric {metric} creates a Job, which the platform refuses"


def check(items, env, findings):
    problems = [line for line in findings if line.strip()]
    problems += [*rights(items), *places(items, env), *unowned(items), *unlimited(items), *scraped(items)]
    problems += [*hooks(items), *canary_jobs(items)]
    for item in items:
        name = f"{item['kind']}/{item['metadata']['name']}"
        if item["kind"] not in WORKLOADS:
            continue
        template = item["spec"]["template"]
        priority = template["spec"].get("priorityClassName")
        if priority not in PRIORITY[env]:
            problems.append(f"{name}: wrong priority class {priority}")
        prefix = "vilna.io/egress-"
        classes = {label[len(prefix):] for label in template["metadata"]["labels"] if label.startswith(prefix)}
        problems += [f"{name}: unknown egress class {unknown}" for unknown in sorted(classes - EGRESS_CLASSES)]
    names = ("CPU request (m)", "memory request (Mi)", "memory limit (Mi)", "pods")
    for what, have, most in zip(names, peak(items), QUOTA[env]):
        print(f"platform-check: {env}: {what} {have:g} of {most}")
        if have > most:
            problems.append(f"{what}: a deploy needs {have:g}, the quota is {most}")
    return problems


def main():
    parser = argparse.ArgumentParser(description="Check a render against the limits of the platform.")
    parser.add_argument("--env", required=True, choices=sorted(QUOTA))
    parser.add_argument("--findings", required=True, type=argparse.FileType("r"))
    args = parser.parse_args()
    items = [item for item in yaml.safe_load_all(sys.stdin) if item]
    problems = check(items, args.env, args.findings.read().splitlines()) if items else ["the render is empty"]
    for problem in problems:
        print(f"platform-check: {problem}", file=sys.stderr)
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
