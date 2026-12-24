#!/usr/bin/env bash
# Check a production image: `make image-check IMAGE=<reference>` (S15.2).
#
#   1. it holds no .env value, credential file, git, Composer or test;
#   2. it answers /ping with the restrictions of the pod: no capability, a read-only file system, an
#      unprivileged user, no network, and only /tmp to write to.
set -euo pipefail
image="${1:?usage: scripts/check-image.sh <image>}"

restricted=(--read-only --tmpfs '/tmp:size=64m,mode=1777' --cap-drop ALL
  --security-opt no-new-privileges --memory 384m --network none)

docker run --rm "${restricted[@]}" --entrypoint sh "${image}" -euc '
  fail() { echo "check-image: $*" >&2; exit 1; }
  [ "$(id -u)" -ne 0 ] || fail "the image runs as root"
  found="$(find /srv/app -path /srv/app/vendor -prune -o \( -name ".env*" ! -name .env.local.php \
    -o -name auth.json -o -name "*.pem" -o -name "*.key" -o -name .git -o -name tests \) -print)"
  [ -z "$found" ] || fail "the image holds $found"
  names="$(php -r "echo implode(\",\", array_keys(require \"/srv/app/.env.local.php\"));")"
  [ "$names" = APP_ENV ] || fail "the image holds settings: $names"
  for tool in git composer; do
    ! command -v "$tool" >/dev/null 2>&1 || fail "the image holds $tool"
  done
'

container="$(docker run --detach "${restricted[@]}" -e BUILD_DIGEST=sha256:check \
  -e APP_SECRET=check -e 'DATABASE_URL=postgresql://db.invalid/core?serverVersion=19' -e REDIS_URL=redis://cache.invalid \
  -e TRUSTED_PROXIES=127.0.0.1 -e MESSAGE_BROKER_ADDRESS= -e MESSENGER_RETRY_DELAY_MS=1 \
  -e CORE_TENANCY_MODE=single -e CORE_DEFAULT_TENANT_ID=01JKX8XGHV0000000000000000 \
  -e DOMAIN_EVENTS_TRANSPORT_DSN=sync:// -e FAILED_DOMAIN_EVENTS_TRANSPORT_DSN=sync:// \
  -e DEAD_DOMAIN_EVENTS_TRANSPORT_DSN=sync:// -e CACHE_REFRESH_TRANSPORT_DSN=sync:// \
  -e FAILED_CACHE_REFRESH_TRANSPORT_DSN=sync:// "${image}")"
trap 'docker rm --force "${container}" >/dev/null' EXIT
for _ in $(seq 30); do
  if docker exec "${container}" /usr/local/bin/frankenphp-healthcheck; then
    echo "check-image: ${image} is valid"
    exit 0
  fi
  sleep 1
done
docker logs "${container}" >&2
echo 'check-image: /ping does not answer' >&2
exit 1
