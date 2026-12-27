#!/usr/bin/env bash
# Render deploy/chart for one environment as Argo CD does: `make chart-render ENV=test|prod`.
#
# The file goes to build/chart-render/<env>.yaml, which git ignores. Two renders of one commit are
# identical, so a diff between two commits shows only what changed. The digest comes from release.yaml;
# before the first release it is the zeros of the values file.
set -euo pipefail

env="${1:-}"
case "${env}" in
  test) namespace=core-service-test ;;
  prod) namespace=core-service ;;
  *) echo 'chart-render: name the environment, ENV=test or ENV=prod' >&2; exit 2 ;;
esac
cd "$(dirname "${BASH_SOURCE[0]}")/../.."
# shellcheck source=scripts/chart/tools.sh
source scripts/chart/tools.sh

values=(--values "values-${env}.yaml")
digest="$(sed -n '/^image:/,/^[a-z]/s/^  digest: *//p' deploy/chart/release.yaml)"
if [[ -n "${digest}" ]]; then
  [[ "${digest}" =~ ^sha256:[0-9a-f]{64}$ ]] || { echo 'chart-render: release.yaml holds no valid image digest' >&2; exit 1; }
  values+=(--set-string "vilna-service.image.digest=${digest}")
fi
read -r -a extra <<< "${CHART_TEST_DOCKER_ARGS:-}"
output="build/chart-render/${env}.yaml"
mkdir -p "${output%/*}"
trap 'rm -f "${output}.new"' EXIT
docker run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp "${extra[@]}" -v "${PWD}/deploy/chart:/chart:ro" -w /chart \
  --entrypoint helm "${UNITTEST_IMAGE}" template core-service . --namespace "${namespace}" "${values[@]}" > "${output}.new"
mv -- "${output}.new" "${output}"
echo "chart-render: ${output}"
