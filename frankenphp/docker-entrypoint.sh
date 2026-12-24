#!/bin/sh
set -e

has_argument() {
	for arg in "$@"; do
		if [ "$arg" = '--watch' ]; then
			return 0
		fi
	done

	return 1
}

watch_enabled() {
	case "${FRANKENPHP_ENABLE_WATCH:-0}" in
		1|true|TRUE|yes|YES|on|ON)
			return 0
			;;
		*)
			return 1
			;;
	esac
}

# One setting for both readers: Symfony separates CIDRs with commas, Caddy with spaces. An empty
# value means nobody, which Caddy can only say with an address that no peer has.
CADDY_TRUSTED_PROXIES="$(printf '%s' "${TRUSTED_PROXIES-private_ranges}" | tr ',' ' ')"
: "${CADDY_TRUSTED_PROXIES:=255.255.255.255/32}"
export CADDY_TRUSTED_PROXIES

if [ "$1" = 'frankenphp' ] && [ "${2:-}" = 'run' ] && watch_enabled; then
	if ! has_argument "$@"; then
		set -- "$@" '--watch'
	fi
fi

if [ "$1" = 'frankenphp' ] || [ "$1" = 'php' ] || [ "$1" = 'bin/console' ]; then
	if [ ! -f composer.json ]; then
		echo 'composer.json not found in /srv/app; cannot bootstrap the container.' >&2
		exit 1
	fi

	if [ -z "$(ls -A 'vendor/' 2>/dev/null)" ]; then
		if ! command -v composer >/dev/null 2>&1; then
			echo 'vendor/ is empty and composer is unavailable in this image; rebuild the image with dependencies or mount vendor/ before boot.' >&2
			exit 1
		fi

		composer_flags='--prefer-dist --no-progress --no-interaction'

		if [ "${APP_ENV:-dev}" = 'prod' ]; then
			composer_flags="$composer_flags --no-dev"
		fi

		# shellcheck disable=SC2086 # composer expects flags as separate arguments
		composer install $composer_flags
	fi

	php bin/console -V
	echo 'PHP app ready!'
fi

exec docker-php-entrypoint "$@"
