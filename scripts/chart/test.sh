#!/usr/bin/env bash
# Check deploy/chart, with every tool in a container: `make chart-test`.
#
#   1. helm lint and helm-unittest;
#   2. a render without a digest fails;
#   3. kubeconform on the render of each environment;
#   4. the offline admission checker and the limits of the platform (platform_check.py).
# CHART_TEST_DOCKER_ARGS: more `docker run` arguments, for a host behind a proxy.
# Exit status: 0 the chart is valid; 1 a check failed.
set -euo pipefail

UNITTEST_IMAGE=helmunittest/helm-unittest:4.3.2-1.3.0@sha256:417b0cd795f7448a0489d4434997b032074a8c89268abc35f37a334621dd224e
KUBECONFORM_IMAGE=ghcr.io/yannh/kubeconform:v0.8.0@sha256:faffaf43f95aa6425306e1ab8d6fcad72acb9049158f38e574c085ea1ec0f64e
KUBERNETES_VERSION=1.32.0
CRD_SCHEMAS='https://raw.githubusercontent.com/datreeio/CRDs-catalog/949aa8790a8382b195262b7b0655f7c91989fb62/{{.Group}}/{{.ResourceKind}}_{{.ResourceAPIVersion}}.json'
# The admission checker of bootstrap-infrastructure. Raise both values together.
CHECKER_COMMIT=caf8b9e9f6796e8dcf684f681eb6f73360b67bdc
CHECKER_SHA256=59fcbc0a9343501ab35fa8edddcdf98c26cfd0b305230a62021fa41a4fb1b107

cd "$(dirname "${BASH_SOURCE[0]}")/../.."
work="$(mktemp -d)"
trap 'rm -rf "${work}"' EXIT
# A copy, because helm-unittest writes next to the tests.
cp -R deploy/chart "${work}/chart"
read -r -a extra <<< "${CHART_TEST_DOCKER_ARGS:-}"
run=(docker run --rm -i --user "$(id -u):$(id -g)" -e HOME=/tmp "${extra[@]}" -v "${work}/chart:/chart" -w /chart)
helm=("${run[@]}" --entrypoint helm "${UNITTEST_IMAGE}")

status=0
fail() {
  echo "chart-test: $*" >&2
  status=1
}

for env in local test prod; do
  "${helm[@]}" lint . --strict --values "values-${env}.yaml" || fail "helm lint, ${env}"
done
"${run[@]}" "${UNITTEST_IMAGE}" --strict . || fail 'helm-unittest'
if "${helm[@]}" template core-service . > /dev/null 2>&1; then
  fail 'the chart rendered without an image digest'
fi

checker="${work}/platform_chart_admission.py"
curl --fail --silent --show-error --location --proto '=https' --retry 3 --max-time 60 --output "${checker}" \
  "https://raw.githubusercontent.com/VilnaCRM-Org/bootstrap-infrastructure/${CHECKER_COMMIT}/scripts/platform_chart_admission.py"
sha256sum --check --strict --status <<< "${CHECKER_SHA256}  ${checker}"

# With and without Kafka, the dashboard and the other parts that are off today.
for target in test:core-service-test prod:core-service test:core-service-test:kafka prod:core-service:kafka; do
  IFS=: read -r env namespace variant <<< "${target}"
  rendered="${work}/${env}.yaml"
  values=(--values "values-${env}.yaml")
  [[ -z "${variant}" ]] || values+=(--values "tests/values-${variant}.yaml")
  "${helm[@]}" template core-service . --namespace "${namespace}" "${values[@]}" > "${rendered}"
  "${run[@]}" "${KUBECONFORM_IMAGE}" -strict -summary -kubernetes-version "${KUBERNETES_VERSION}" \
    -schema-location default -schema-location "${CRD_SCHEMAS}" < "${rendered}" || fail "kubeconform, ${target}"
  # The checker exits 1 on its accepted finding, so platform_check.py judges the output.
  python3 -I "${checker}" check - --namespace "${namespace}" < "${rendered}" > "${work}/findings" 2>&1 || true
  python3 scripts/chart/platform_check.py --env "${env}" --findings "${work}/findings" < "${rendered}" \
    || fail "the platform refuses the render, ${target}"
done

[[ "${status}" -eq 0 ]] && echo 'chart-test: the chart is valid'
exit "${status}"
