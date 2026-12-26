#syntax=docker/dockerfile:1-labs

FROM dunglas/frankenphp:1-php8.4-bookworm AS frankenphp_upstream

FROM frankenphp_upstream AS frankenphp_base

SHELL ["/bin/bash", "-euxo", "pipefail", "-c"]

ARG STABILITY="stable"
ARG SYMFONY_VERSION=""

ENV STABILITY=${STABILITY}
ENV SYMFONY_VERSION=${SYMFONY_VERSION}
ENV COMPOSER_ALLOW_SUPERUSER=1
ENV PHP_INI_SCAN_DIR=":$PHP_INI_DIR/app.conf.d"

WORKDIR /srv/app

RUN <<-EOF
	apt-get update
	apt-get install -y --no-install-recommends \
		file \
		git
	install-php-extensions \
		@composer \
		apcu \
		intl \
		opcache \
		pcntl \
		pdo_pgsql \
		rdkafka-6.0.5 \
		redis-6.4.0 \
		xsl \
		zip
	rm -rf /var/lib/apt/lists/*
EOF

# PHP unloads its extensions before it ends. A thread of the Kafka client that still runs then has no
# code any more, and the process ends with a segmentation fault after its work is done.
ENV ZEND_DONT_UNLOAD_MODULES=1

COPY --link frankenphp/conf.d/10-app.ini $PHP_INI_DIR/app.conf.d/
COPY --link --chmod=755 frankenphp/docker-entrypoint.sh /usr/local/bin/docker-entrypoint
COPY --link --chmod=755 frankenphp/healthcheck.php /usr/local/bin/frankenphp-healthcheck
COPY --link --chmod=755 frankenphp/worker-healthcheck.sh /usr/local/bin/worker-healthcheck
COPY --link frankenphp/Caddyfile /etc/frankenphp/Caddyfile
COPY --link frankenphp/worker-metrics.Caddyfile /etc/frankenphp/worker-metrics.Caddyfile

ENTRYPOINT ["docker-entrypoint"]
HEALTHCHECK --start-period=60s CMD ["/usr/local/bin/frankenphp-healthcheck"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]

FROM frankenphp_base AS frankenphp_dev

ENV APP_ENV=dev
ENV FRANKENPHP_ENABLE_WATCH=1
ENV XDEBUG_MODE=off
ENV FRANKENPHP_WORKER_CONFIG=watch

RUN <<-EOF
	mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
	apt-get update
	apt-get install -y --no-install-recommends \
		bash \
		curl \
		make
	install-php-extensions xdebug
	rm -rf /var/lib/apt/lists/*
	git config --system --add safe.directory /srv/app
EOF

COPY --link frankenphp/conf.d/20-app.dev.ini $PHP_INI_DIR/app.conf.d/

RUN rm -f .env.local.php

CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]

FROM frankenphp_base AS frankenphp_prod_builder

ENV APP_ENV=prod
# The compiled container holds these paths, so they are the ones of the final stage.
ENV APP_BUILD_DIR=/srv/app/var/cache
ENV APP_CACHE_DIR=/tmp/app/cache
ENV APP_SHARE_DIR=/tmp/app/share
ENV APP_LOG_DIR=/tmp/app/log

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY --link frankenphp/conf.d/20-app.prod.ini $PHP_INI_DIR/app.conf.d/
COPY --link composer.* symfony.* ./

RUN composer install --no-cache --prefer-dist --no-dev --no-autoloader --no-scripts --no-progress

COPY --link --exclude=frankenphp/ . ./

RUN <<-EOF
	mkdir -p var/cache var/log var/share
	composer dump-autoload --classmap-authoritative --no-dev
	# --empty: the image holds no value of an .env file, only APP_ENV. Every setting comes
	# from the environment of the container.
	composer dump-env prod --empty
	# The cache warm-up reads these four but opens no connection; they are not kept.
	TRUSTED_PROXIES=private_ranges DATABASE_URL="postgresql://build.invalid/core?serverVersion=19" \
		CORE_TENANCY_MODE=single CORE_DEFAULT_TENANT_ID=01JKX8XGHV0000000000000000 composer run-script --no-dev post-install-cmd
	chmod +x bin/console
	sync
EOF

RUN <<-'EOF'
	apt-get update
	apt-get install -y --no-install-recommends libtree
	mkdir -p /tmp/libs
	BINARIES=(frankenphp php file)
	for target in $(printf '%s\n' "${BINARIES[@]}" | xargs -I{} which {}) \
		$(find "$(php -r 'echo ini_get("extension_dir");')" -maxdepth 2 -name "*.so"); do
		libtree -pv "$target" 2>/dev/null | grep -oP '(?:── )\K/\S+(?= \[)' | while IFS= read -r lib; do
			[ -f "$lib" ] && cp -n "$lib" /tmp/libs/
		done
	done
	if [ -z "$(find /tmp/libs -type f -print -quit)" ]; then
		echo "ERROR: libtree did not capture any runtime libraries." >&2
		exit 1
	fi
	# A copy loses the file capability CAP_NET_BIND_SERVICE. With it the kernel refuses to start
	# the binary in a container that drops all capabilities, and the ports are above 1024.
	cp /usr/local/bin/frankenphp /tmp/frankenphp
	mv /tmp/frankenphp /usr/local/bin/frankenphp
	sed -i 's/opcache.preload_user = root/opcache.preload_user = www-data/' "$PHP_INI_DIR/app.conf.d/20-app.prod.ini"
	rm -rf /var/lib/apt/lists/*
EOF

FROM debian:13-slim AS frankenphp_prod

SHELL ["/bin/bash", "-euxo", "pipefail", "-c"]

ENV APP_ENV=prod
# As in the base image, which this stage does not inherit.
ENV ZEND_DONT_UNLOAD_MODULES=1
ENV PHP_INI_SCAN_DIR=":/usr/local/etc/php/app.conf.d"
ENV XDG_CONFIG_HOME=/tmp/caddy/config
ENV XDG_DATA_HOME=/tmp/caddy/data

COPY --from=frankenphp_prod_builder /usr/local/bin/frankenphp /usr/local/bin/frankenphp
COPY --from=frankenphp_prod_builder /usr/local/bin/php /usr/local/bin/php
COPY --from=frankenphp_prod_builder /usr/local/bin/docker-php-entrypoint /usr/local/bin/docker-php-entrypoint
COPY --from=frankenphp_prod_builder /usr/local/lib/php/extensions /usr/local/lib/php/extensions
COPY --from=frankenphp_prod_builder /tmp/libs /usr/lib
COPY --from=frankenphp_prod_builder /usr/local/etc/php/conf.d /usr/local/etc/php/conf.d
COPY --from=frankenphp_prod_builder /usr/local/etc/php/php.ini /usr/local/etc/php/php.ini
COPY --from=frankenphp_prod_builder /usr/local/etc/php/app.conf.d /usr/local/etc/php/app.conf.d
COPY --from=frankenphp_prod_builder /etc/frankenphp /etc/frankenphp
COPY --from=frankenphp_prod_builder /etc/ssl/certs/ca-certificates.crt /etc/ssl/certs/ca-certificates.crt
COPY --from=frankenphp_prod_builder /usr/bin/file /usr/bin/file
COPY --from=frankenphp_prod_builder /usr/lib/file/magic.mgc /usr/lib/file/magic.mgc

RUN <<-EOF
	find / -perm /6000 -type f -exec chmod a-s {} + 2>/dev/null || true
EOF

COPY --link --exclude=var --from=frankenphp_prod_builder /srv/app /srv/app
COPY --link --chown=33:33 --from=frankenphp_prod_builder /srv/app/var /srv/app/var
COPY --link --chmod=755 frankenphp/docker-entrypoint.sh /usr/local/bin/docker-entrypoint
COPY --link --chmod=755 frankenphp/healthcheck.php /usr/local/bin/frankenphp-healthcheck
COPY --link --chmod=755 frankenphp/worker-healthcheck.sh /usr/local/bin/worker-healthcheck

# The container runs with a read-only root file system: the warmed cache stays in the image
# (APP_BUILD_DIR), everything written at run time goes to /tmp. The numeric user (www-data)
# lets Kubernetes check runAsNonRoot.
ENV APP_BUILD_DIR=/srv/app/var/cache
ENV APP_CACHE_DIR=/tmp/app/cache
ENV APP_SHARE_DIR=/tmp/app/share
ENV APP_LOG_DIR=/tmp/app/log

USER 33:33
WORKDIR /srv/app

EXPOSE 8080 9090

ENTRYPOINT ["docker-entrypoint"]
HEALTHCHECK --start-period=60s CMD ["/usr/local/bin/frankenphp-healthcheck"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
