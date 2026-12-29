# Deployment

The Kubernetes clusters of VilnaCRM have their own page: [platform.md](platform.md). This guide covers the deployment concerns that are specific to Core Service. It assumes the target platform already provides container orchestration, TLS termination, secret management, and observability.

## Runtime Components

Core Service runs as a PHP/Symfony application with these required dependencies:

- PHP application container
- An HTTP edge that ends TLS: the container serves plain HTTP on port 8080
- PostgreSQL 19 for customers, customer types, and customer statuses. A transaction-mode connection pooler in front of it is possible; the clusters connect directly
- Valkey (or Redis) for cache storage
- Kafka for asynchronous work; without it `sync://` handles every message inside the request
- Structurizr workspace service for architecture diagrams when enabled

The local Docker Compose stack is the reference environment for wiring these services together.

## Configuration Inputs

Deployment configuration is supplied through environment variables. Keep production values in the platform secret store rather than committed `.env` files.

Required production values include:

- `APP_ENV=prod`
- `APP_SECRET`
- `DATABASE_URL`
- `CORE_TENANCY_MODE`
- `CORE_DEFAULT_TENANT_ID`
- `REDIS_URL`
- `TRUSTED_PROXIES`, the networks whose `X-Forwarded-*` headers count
- `JWT_ISSUER`, `JWT_AUDIENCE` and `JWT_PUBLIC_KEYSET`, the tokens that the service accepts
- `MESSAGE_BROKER_ADDRESS`, empty without a broker
- `DOMAIN_EVENTS_TRANSPORT_DSN`
- `FAILED_DOMAIN_EVENTS_TRANSPORT_DSN`
- `DEAD_DOMAIN_EVENTS_TRANSPORT_DSN`
- `CACHE_REFRESH_TRANSPORT_DSN`
- `FAILED_CACHE_REFRESH_TRANSPORT_DSN`
- `CUSTOMER_CACHE_DETAIL_TTL`, `CUSTOMER_CACHE_LOOKUP_TTL`, `CUSTOMER_CACHE_COLLECTION_TTL`, `CUSTOMER_CACHE_REFERENCE_TTL` and `CUSTOMER_CACHE_NEGATIVE_LOOKUP_TTL`

The service has no default for any of them: a missing one fails the first request that needs it. For the chart, the image sets `APP_ENV`, a Secret holds `APP_SECRET` and the two passwords, from which the chart builds `DATABASE_URL` and `REDIS_URL` ([platform.md](platform.md#credentials)), and `deploy/chart/values.yaml` sets the others. The `KAFKA_*` variables are needed only with a `kafka://` address. The service refuses a `KAFKA_SASL_PASSWORD` unless `KAFKA_SECURITY_PROTOCOL` is `sasl_ssl`, so the password never leaves it without encryption.

The production image holds none of these values. It runs as an unprivileged user with a read-only file system and writes only to `/tmp`. `make image-check IMAGE=<reference>` proves both.

See [advanced-configuration.md](advanced-configuration.md) for the complete environment-variable catalogue.

## Build and Release Flow

1. Build the application image from the repository Dockerfile.
2. Install Composer dependencies from the committed `composer.lock`.
3. Run CI quality gates before promotion:
   - `make validate-configuration`
   - `make docs-check`
   - `make psalm`
   - `make deptrac`
   - `make unit-tests`
   - `make behat`
4. Publish the immutable image to the registry used by the deployment platform.
5. Roll out the image with the approved production environment variables.
6. Run smoke checks against `/api/health`, `/api/docs`, and check that `/api/customers` answers 401 without a token and 200 with one.

## Database and Queue Preparation

Core Service needs a PostgreSQL 19 database. The deployment platform must provide it before the app starts.

For new environments:

```bash
make start
```

In production, run the migrations once per release, before the new version starts:

```bash
DATABASE_URL="$DIRECT_DATABASE_URL" php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
```

`DIRECT_DATABASE_URL` stands for the URL of the primary, which the chart builds for its migration Job from `migration.host` and the password in a Secret of its own ([platform.md](platform.md#database-migrations)). The application can use a pooler, which migrations must not; see [database.md](database.md#connection-pooling). When the application has a login of its own, give it its rights after the migrations, with the same URL:

```bash
DATABASE_URL="$DIRECT_DATABASE_URL" php bin/console app:database:grant-runtime-rights core-service
```

Do not run destructive schema-drop commands against production databases.

With Kafka, the topics of `deploy/kafka/topics.yaml` must exist before the first message; the service never creates one. The login needs the rights that [platform.md](platform.md#messages) lists.

## Health and Smoke Checks

Use `/ping` for liveness and the health endpoint for readiness ([operational.md](operational.md#health-monitoring)):

```bash
curl --include http://localhost/api/health
```

The answer 204 confirms that the application reaches its database. For deeper release validation, also confirm that API documentation loads and an API flow can create, read, update, and delete a test customer in a non-production environment.

## Rollback

Rollback should deploy the previously known-good image and preserve database data. Migrations only add, so the previous image also works with the new schema. There are no `down` migrations. A migration that breaks this rule must include a dedicated rollback note in the same PR.

## Related Documents

- [database.md](database.md)
- [operational.md](operational.md)
- [security.md](security.md)
- [testing.md](testing.md)
