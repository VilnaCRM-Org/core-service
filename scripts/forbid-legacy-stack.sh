#!/usr/bin/env bash
# Fail when a part of the stack that was removed for Kubernetes comes back: `make forbid-legacy-stack`.
# Planning documents and the changelog may name it, and so may this script and its test.
set -euo pipefail
cd "${1:-$(dirname "${BASH_SOURCE[0]}")/..}"

status=0
forbid() {
  if git grep -nIE "$1" -- src config public templates translations frankenphp deploy Dockerfile 'docker-compose*.yml' \
    .env .env.test composer.json workspace.dsl ':!config/reference.php'; then
    echo "forbid-legacy-stack: $2" >&2
    status=1
  fi
}

forbid '[Mm]ercure|MERCURE' 'the Mercure hub is gone (S15.2)'
forbid 'Emf[A-Z]|[a-z]Emf|\bEMF\b|CloudWatch|cloudWatch|awsEmf' 'metrics are Prometheus series, not EMF records (S15.4)'
forbid 'Aws\\|SqsClient' 'nothing calls AWS directly; the local queue goes through Messenger (S15.4)'
forbid 'auto_https (on|disable)|^[[:space:]]*tls ' 'TLS ends at the edge of the platform (S15.2)'
exit "${status}"
