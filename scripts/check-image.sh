#!/usr/bin/env bash
# Check a production image: `make image-check IMAGE=<reference>` (S15.2).
#
#   1. it holds no .env value, credential file, git, Composer or test, and PHP keeps its extensions loaded;
#   2. it answers /ping with the restrictions of the pod: no capability, a read-only file system, an
#      unprivileged user, no network, and only /tmp to write to;
#   3. its logs hold no query string, address in a path, header or token, and all lines of a request have its id;
#   4. it migrates an empty database like the Job of the chart: the same restrictions, without
#      APP_SECRET and REDIS_URL. Then the login of the service can read and write rows, and only that.
set -euo pipefail
image="${1:?usage: scripts/check-image.sh <image>}"

restricted=(--read-only --tmpfs '/tmp:size=64m,mode=1777' --cap-drop ALL
  --security-opt no-new-privileges --memory 384m)

docker run --rm "${restricted[@]}" --network none --entrypoint sh "${image}" -euc '
  fail() { echo "check-image: $*" >&2; exit 1; }
  [ "$(id -u)" -ne 0 ] || fail "the image runs as root"
  found="$(find /srv/app -path /srv/app/vendor -prune -o \( -name ".env*" ! -name .env.local.php \
    -o -name auth.json -o -name "*.pem" -o -name "*.key" -o -name .git -o -name tests \) -print)"
  [ -z "$found" ] || fail "the image holds $found"
  [ -z "$(find / -xdev -perm /6000 -type f 2>/dev/null)" ] || fail "the image holds SUID files"
  names="$(php -r "echo implode(\",\", array_keys(require \"/srv/app/.env.local.php\"));")"
  [ "$names" = APP_ENV ] || fail "the image holds settings: $names"
  [ "${ZEND_DONT_UNLOAD_MODULES:-}" = 1 ] || fail "PHP unloads the Kafka client while its threads run"
  for tool in git composer; do
    ! command -v "$tool" >/dev/null 2>&1 || fail "the image holds $tool"
  done
'

# A redirect needs a signed-in user, so the image gets the local public key.
root="$(cd "$(dirname "$0")/.." && pwd)"
TOKEN="$("${root}/scripts/dev_token.py")"
export TOKEN
settings=(-e BUILD_DIGEST=sha256:check \
  -e TRUSTED_PROXIES=127.0.0.1 -e MESSAGE_BROKER_ADDRESS= \
  -e CUSTOMER_CACHE_COLLECTION_TTL=60 -e CUSTOMER_CACHE_DETAIL_TTL=60 -e CUSTOMER_CACHE_LOOKUP_TTL=60 \
  -e CUSTOMER_CACHE_NEGATIVE_LOOKUP_TTL=60 -e CUSTOMER_CACHE_REFERENCE_TTL=60 \
  -e CORE_TENANCY_MODE=single -e CORE_DEFAULT_TENANT_ID=01JKX8XGHV0000000000000000 \
  -e JWT_ISSUER=vilnacrm-user-service -e JWT_AUDIENCE=vilnacrm-api -e "JWT_PUBLIC_KEYSET=$(cat "${root}/.jwt/keyset.json")" \
  -e DOMAIN_EVENTS_TRANSPORT_DSN=sync:// -e FAILED_DOMAIN_EVENTS_TRANSPORT_DSN=sync:// \
  -e DEAD_DOMAIN_EVENTS_TRANSPORT_DSN=sync:// -e CACHE_REFRESH_TRANSPORT_DSN=sync:// \
  -e FAILED_CACHE_REFRESH_TRANSPORT_DSN=sync://)
container="$(docker run --detach "${restricted[@]}" --network none "${settings[@]}" -e APP_SECRET=check \
  -e 'DATABASE_URL=postgresql://db.invalid/core?serverVersion=19' \
  -e REDIS_URL=redis://cache.invalid "${image}")"
network="check-image-$$"
cleanup() {
  docker rm --force --volumes "${container}" "${network}" >/dev/null 2>&1 || true
  docker network rm "${network}" >/dev/null 2>&1 || true
}
trap cleanup EXIT
for _ in $(seq 30); do
  if docker exec "${container}" /usr/local/bin/frankenphp-healthcheck; then
    healthy=yes
    break
  fi
  sleep 1
done
if [ -z "${healthy:-}" ]; then
  docker logs "${container}" >&2
  echo 'check-image: /ping does not answer' >&2
  exit 1
fi

location="$(docker exec -e TOKEN "${container}" php -r '
  $options = ["http" => ["follow_location" => 0, "ignore_errors" => true,
    "header" => ["X-Forwarded-Uri: /?phone=leak-check", "X-Original-Uri: /?phone=leak-check",
      "Referer: https://crm.test/leak-check", "Cookie: a=leak-check", "User-Agent: leak-check",
      "X-Request-Id: 019b5f0e-7c1a-7d3e-9f4a-000000000001",
      "Authorization: Bearer " . getenv("TOKEN")]]];
  file_get_contents("http://127.0.0.1:8080/api/customers/?phone=leak-check", false,
    stream_context_create($options));
  echo implode("\n", preg_grep("/^location:/i", $http_response_header));
  $options["http"]["header"] = ["Authorization: Bearer leak-check.leak-check.leak-check",
    "X-Request-Id: 019b5f0e-7c1a-7d3e-9f4a-000000000002"];
  file_get_contents("http://127.0.0.1:8080/api/customers", false, stream_context_create($options));
  foreach (["leak-check@x.io", "leak-check%40x.io", "0501234567-leak-check"] as $path) {
    file_get_contents("http://127.0.0.1:8080/api/customers/" . $path, false, stream_context_create($options));
  }')"
if [[ "${location}" != *leak-check* ]]; then
  echo "check-image: no redirect of a trailing slash, so the log check proves nothing" >&2
  exit 1
fi
logs="$(docker logs "${container}" 2>&1)"
if [[ "${logs}" != *'/api/customers/?REDACTED'* || "${logs}" == *leak-check* || "${logs}" == *"${TOKEN}"* ]]; then
  echo 'check-image: the logs hold a query string, an address in a path, a header or a token' >&2
  exit 1
fi
if [[ "${logs}" == *'_ip":"127.0.0.1"'* ]]; then
  echo 'check-image: the access log holds a full IP address' >&2
  exit 1
fi
# Four refused requests, each with one line of PHP with the reason of the 401 and one of the access log.
if [ "$(grep '"request_id":"019b5f0e-7c1a-7d3e-9f4a-000000000002"' <<<"${logs}" |
  grep -cE '"level":"error"|"message":"handled request"')" != 8 ]; then
  echo 'check-image: the lines of a refused request do not share its id' >&2
  exit 1
fi

# An internal network: the Job reaches the database and nothing else.
docker network create --internal "${network}" >/dev/null
docker run --detach --name "${network}" --network "${network}" --network-alias database \
  -e POSTGRES_USER=core -e POSTGRES_PASSWORD=check \
  postgres:19@sha256:a3b48114862b375a73475637947e96ac529f8833eb805f85e9b3c7257e5f03e8 >/dev/null
for _ in $(seq 30); do
  # Over TCP: the socket already answers while the image still initialises.
  if docker exec "${network}" pg_isready -q -h 127.0.0.1 -U core; then
    ready=yes
    break
  fi
  sleep 1
done
if [ -z "${ready:-}" ]; then
  docker logs "${network}" >&2
  echo 'check-image: the test database does not start' >&2
  exit 1
fi
migration=(--rm "${restricted[@]}" --network "${network}" "${settings[@]}"
  -e 'DATABASE_URL=postgresql://core:check@database:5432/core?serverVersion=19&charset=utf8' "${image}")
docker run "${migration[@]}" php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
docker exec "${network}" psql -q -U core -c 'CREATE ROLE "core-runtime" LOGIN'
docker run "${migration[@]}" php bin/console app:database:grant-runtime-rights core-runtime
rights="$(docker exec "${network}" psql -U core -Atc "SELECT string_agg(privilege_type, ',' ORDER BY privilege_type)
  FROM information_schema.role_table_grants WHERE grantee = 'core-runtime' AND table_name = 'customers'")"
if [ "${rights}" != DELETE,INSERT,SELECT,UPDATE ]; then
  echo "check-image: the login of the service has the rights '${rights}'" >&2
  exit 1
fi
echo "check-image: ${image} is valid"
