#!/usr/bin/env python3
"""Check a render of deploy/chart against the limits of the platform, a step of `make chart-test`.

Usage: helm template ... | platform_check.py --env test|prod --findings FILE

FILE is the output of the offline admission checker of bootstrap-infrastructure for the same render.
It does not know SealedSecret, although services get their secrets as such, so this one finding is
accepted. The rest is what the checker does not look at: kinds that the platform owns, objects that
keep data, rights in the cluster, Jobs of the Rollouts controller, priority classes, egress classes,
the labels of the owner and the quota at the peak of a deploy.

Exit status: 0 clean, 1 findings.
"""
import argparse
import re
import sys

import yaml

# platform/tenancy/values.yaml of bootstrap-infrastructure, size `small`: millicores, MiB, MiB, pods.
QUOTA = {"test": (500, 512, 1024, 10), "prod": (1000, 1024, 2048, 20)}
PRIORITY = {"test": {"vilna-test"}, "prod": {"vilna-prod", "vilna-batch"}}
OWNED_BY_PLATFORM = {"NetworkPolicy", "ResourceQuota", "LimitRange", "Namespace"}
# The chart has no data of its own: PostgreSQL, Valkey and Kafka are add-ons of the platform.
STATEFUL = {"CustomResourceDefinition", "PersistentVolume", "PersistentVolumeClaim", "StatefulSet"}
CLUSTER_WIDE = {"ClusterRole", "ClusterRoleBinding"}
MOST_ROLES = 2
FORBIDDEN_VERBS = {"*", "bind", "escalate", "impersonate"}
WORKLOADS = {"CronJob", "Deployment", "Job", "Rollout"}
OWNER_LABELS = ("app.kubernetes.io/part-of", "vilna.io/cost-center", "vilna.io/owner")
EGRESS_CLASSES = {"databases", "valkey", "kafka", "flags"}
ACCEPTED = re.compile(r"^AD005 SealedSecret/\S+: bitnami\.com/v1alpha1 SealedSecret is not an admitted kind$")


def cpu(value):
    text = str(value or 0)
    return float(text[:-1]) if text.endswith("m") else float(text) * 1000


def memory(value):
    text = str(value or "0Mi")
    units = {"Ki": 1 / 1024, "Mi": 1, "Gi": 1024}
    return float(text[:-2]) * units[text[-2:]]


def size(template):
    """CPU request, memory request and memory limit of a pod, and the pod itself."""
    total = [0.0, 0.0, 0.0, 1]
    for container in template["spec"]["containers"]:
        requests, limits = container["resources"]["requests"], container["resources"]["limits"]
        total[0] += cpu(requests.get("cpu"))
        total[1] += memory(requests.get("memory"))
        total[2] += memory(limits.get("memory"))
    return total


def peak(items):
    """The steady pods, one more pod of each Deployment that rolls, and the canary pods or the Job: the
    Job starts when the canary has ended."""
    steady, surge, extra = [0, 0, 0, 0], [0, 0, 0, 0], [[0, 0, 0, 0]]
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
            extra.append([item["spec"]["strategy"]["canary"]["maxSurge"] * value for value in pod])
    return [have + more + max(values) for have, more, values in zip(steady, surge, zip(*extra))]


def pod_template(item):
    spec = item["spec"]
    return (spec["jobTemplate"]["spec"] if item["kind"] == "CronJob" else spec)["template"]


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
        if item["kind"] in CLUSTER_WIDE:
            yield f"{name}: rights in the whole cluster are not allowed"
        if item["kind"] == "Role":
            yield from role_problems(name, item)
        if item["kind"] == "RoleBinding" and item["roleRef"]["kind"] != "Role":
            yield f"{name}: it must refer to a Role of the chart"


def state(items):
    for item in items:
        name = f"{item['kind']}/{item['metadata']['name']}"
        if item["kind"] in STATEFUL or item.get("apiVersion", "").startswith("postgresql.cnpg.io/"):
            yield f"{name}: the chart must hold no data"
        if item["kind"] in WORKLOADS:
            for volume in pod_template(item)["spec"].get("volumes") or []:
                if {"ephemeral", "persistentVolumeClaim"} & set(volume):
                    yield f"{name}: the volume {volume['name']} keeps data, and the chart must hold none"


def unowned(items):
    for item in items:
        if item["kind"] in WORKLOADS:
            for place, metadata in (("object", item["metadata"]), ("pods", pod_template(item)["metadata"])):
                missing = [label for label in OWNER_LABELS if not (metadata.get("labels") or {}).get(label)]
                if missing:
                    yield f"{item['kind']}/{item['metadata']['name']}: no label on the {place}: {', '.join(missing)}"


def check(items, env, findings):
    problems = [line for line in findings if line.strip() and not ACCEPTED.match(line.strip())]
    problems += [*rights(items), *state(items), *unowned(items)]
    for item in items:
        name = f"{item['kind']}/{item['metadata']['name']}"
        if item["kind"] in OWNED_BY_PLATFORM:
            problems.append(f"{name}: the platform owns this kind")
        if item["kind"] == "AnalysisTemplate":
            problems += [f"{name}: the metric {metric['name']} creates a Job, which the platform refuses"
                         for metric in item["spec"]["metrics"] if "job" in metric["provider"]]
        if item["kind"] not in {"Deployment", "Job", "Rollout"}:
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
