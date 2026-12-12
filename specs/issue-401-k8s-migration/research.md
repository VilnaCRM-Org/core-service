# Research: core-service on the Kubernetes-Native Platform

Date: 2026-12-06. Method: read the approved organisation plan (`specs/issue-307-k8s-native-platform/` in VilnaCRM-Org/bootstrap-infrastructure#311) and the real core-service code on `main` at commit `8304100`. Every claim below names the file or issue it comes from.

## 1. What the Organisation Plan Asks of core-service

| Source (org plan)           | Requirement for core-service                                                                                                                                                        |
| --------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Strategy 5.7, FR-59, E15    | Clear #330, #332, #335, #343, #344 before any public route; remove Mercure (#355); plain HTTP :8080; no secrets in the image; SQS to Kafka (#396); Prometheus instead of EMF; chart |
| Strategy 5.7, FR-67, E32    | Customer, CustomerStatus, CustomerType move from Doctrine ODM to ORM on PostgreSQL; `UlidRangeFilter` rewritten; cursor pagination stays on `ulid`                                  |
| Strategy 3.13, FR-18, E34   | `tenant_id` in every key, one tenant filter, ULID ids, no cross-tenant joins on request paths, Citus CI guard on a `citusdata/citus` container                                      |
| Strategy 3.13, FR-68, E35   | Roadmap only: JSONB `attributes`, `field_definitions`, `customer_sort_keys`, `AttributeFilter`, `AttributeOrderFilter`                                                              |
| E21 (S21.1, S21.4, S21.5)   | P0 spike slice on PostgreSQL 19: compose and CI, `UlidRangeFilter` plus cursor pagination, ORM paginator behind the Pooler                                                          |
| E28 (S28.2)                 | PHP OpenFeature provider result; core-service consumes it in S15.5                                                                                                                  |
| Strategy 5.7, FR-75, NFR-21 | Caller-side flag ladder (QA to 100), dark promotion, p95 budget                                                                                                                     |

## 2. Current State in Code (verified)

### 2.1 Runtime and image

- `Dockerfile`: FrankenPHP `dunglas/frankenphp:1-php8.4-bookworm`. The base stage installs `git` and `composer` (the dev and builder stages inherit them) and the PHP extensions `apcu intl mongodb-2.3.0 opcache redis xsl zip`. The `frankenphp_prod` final stage is `debian:13-slim` and copies neither `git` nor `composer`: it takes only selected runtime paths from the builder (`frankenphp`, `php`, the PHP extensions and ini files, the Caddyfile, CA certificates, `file` and its magic database, the libraries gathered by `libtree`) and `/srv/app`, then runs as `www-data` and already strips setuid bits. `/srv/app` still carries `composer.json` and `composer.lock` as source files, but no build tool binary. It has no `pdo_pgsql` and no `rdkafka`, and the production builder copies the whole tree with `COPY --link --exclude=frankenphp/ . ./`, so the committed `.env` (with `APP_SECRET`, `DB_PASSWORD=secret`, `CADDY_MERCURE_JWT_SECRET`) ends up in the image; `.env.test` is excluded by `.dockerignore`. `composer dump-env prod` writes `.env.local.php` into the image. This is the secrets-in-image problem of the strategy (the org text cites #327; the issue is titled "Producibility: signed, multi-arch, reproducible image published to GHCR", which covers the signing half).
- `frankenphp/Caddyfile`: site address `{$SERVER_NAME:localhost}` (TLS and HTTP/3 on 443), a `mercure { ... anonymous subscriptions }` block (issue #355), `vulcain`, strict security headers, worker mode on `./public/index.php` with `FRANKENPHP_LOOP_MAX` 500.
- `frankenphp/healthcheck.php`: calls `https://localhost/api/health`, falls back to http, ignores TLS verification. The Docker `HEALTHCHECK` runs it. There is no `/ping` route.
- `docker-compose.yml`: `php` (target `frankenphp_prod`), `database` (`mongo:6.0` with `mongosh` ping), `redis` (`redis:8.0.0-alpine`). `docker-compose.override.yml` adds `structurizr` and `aws-emulator` (`floci/floci:1.5.13-compat`). Mercure env vars are set in `docker-compose.yml`, `docker-compose.prod.yml` and `docker-compose.load_test.override.yml`. No compose service runs `messenger:consume`: the repository has no worker process (`grep messenger:consume` over Makefile, compose and docs finds nothing). This is "the missing worker" of FR-59.

### 2.2 Persistence (Doctrine ODM)

- Documents: `Customer`, `CustomerStatus`, `CustomerType` in `src/Core/Customer/Domain/Entity/`, annotation-free, mapped by `config/doctrine/*.mongodb.xml` (collections `customers`, `customer_statuses`, `customer_types`, database `app`). Ids are ULIDs (`strategy="NONE"`), stored as BSON binary through `src/Shared/Infrastructure/DoctrineType/UlidType.php`.
- `Customer` fields: `initials`, `email` (lower-cased in the constructor and setter, issue fix #232), `phone`, `leadSource`, `createdAt` (`date_immutable`), `updatedAt` (`date`), `confirmed` (nullable bool), references `status` and `type` (`store-as="id"`). No `tenant` or owner field exists anywhere (`grep -ri tenant src config tests features` finds nothing).
- Indexes in `Customer.mongodb.xml`: unique `email`; compound `(initials|phone|leadSource|createdAt|updatedAt|confirmed|status|type, ulid)`. The status and type reference filters traverse `type.value` and `status.value`; issue #343 describes the COLLSCAN this causes.
- Repositories: `MongoCustomerRepository`, `MongoStatusRepository`, `MongoTypeRepository` extend `BaseRepository` (`ServiceDocumentRepository`, `persist` plus `flush`). `findAllIterable()` streams a Mongo cursor for the email backfill command. `findFresh()` and `find($id, $lockMode, $lockVersion)` carry lock parameters but no compare-and-swap exists: `grep updateOne|findAndModify|lock(` over `src/` finds nothing. The strategy lists a core-service compare-and-swap among the E21 cases; in this repository that case is empty and the plan records it as such (S21 slice and S32.2).
- `CachedCustomerRepository` decorates the Mongo repository with `cache.customer` (Redis, tags, SWR). `CacheInvalidationDoctrineEventListener` is registered with the tags `doctrine_mongodb.odm.event_listener` for `onFlush` and `postFlush` and reads `UnitOfWork::getScheduledDocumentInsertions/Upserts/Updates/Deletions`. This listener (issue 176 foundation) is ODM-specific and must be ported.
- `DatabaseCleaner` (`src/Shared/Infrastructure/Database/DatabaseCleaner.php`) drops Mongo collections before Schemathesis seeding (its only caller is `SeedSchemathesisDataCommand`). `DBCheckSubscriber` lists Mongo databases for the health check. `UniqueEmailValidator` reads through `CustomerRepositoryInterface::findByEmail` (a check-then-write race, issue #352, that a unique key plus a deterministic 422 mapping removes, T32.2.5).
- Makefile targets tied to Mongo: `setup-test-db`, `reset-db`, `load-fixtures` (`doctrine:mongodb:schema:*`), `ensure-test-services` (creates `var/cache/dev/doctrine/odm/mongodb/Proxies`, starts `database redis php aws-emulator`).

### 2.3 Filters and pagination

- `config/api_platform/resources/customer.yaml`: `paginationViaCursor: [{field: ulid, direction: DESC}]`; REST `GetCollection` filters `customer.mongodb.search`, `.order`, `.date`, `.boolean`, `mongodb.range`; GraphQL `QueryCollection` uses `paginationType: cursor`.
- `config/services.yaml` defines the filters as children of `api_platform.doctrine_mongodb.odm.*` services. `app.customer.mongodb.range_filter` uses class `UlidRangeFilter` with `{ulid: ~}`.
- `UlidRangeFilter` (`src/Shared/Infrastructure/Filter/UlidRangeFilter.php`) extends the ODM `AbstractFilter` and delegates to `UlidFilterProcessor` and the operator strategies `Lt`, `Lte`, `Gt`, `Gte`, `Between` (all take a Mongo aggregation `Builder`). The processor (allow-list, issue #222) **silently ignores** a malformed ULID or an unknown operator: the filter is skipped and the request succeeds. The org acceptance criterion for S21.4 and S32.3 is a 4xx problem response for a malformed cursor, so the move changes behaviour. The plan pins the current behaviour first (S32.1), then makes the change an explicit, documented decision (ADR CS-6).
- Behat features that pin cursor behaviour: `features/customers_collection.feature` (`ulid[lt]` with `order[ulid]=desc`, `view.next` and `view.previous` links), `customers_collection_date_filters.feature` (`ulid[lt|lte|gt|gte|between]`), `customer_types_positive.feature`, `customer_statuses_positive.feature`.
- Issue #335 (unbounded `itemsPerPage`, no `maximumItemsPerPage`): `config/packages/api_platform.yaml` sets only `paginationClientItemsPerPage: true`.

### 2.4 Messaging

- `config/packages/messenger.yaml` defines five SQS transports (`domain-events`, `failed-domain-events`, `dead-domain-events`, `cache-refresh`, `failed-cache-refresh`) with `auto_setup: true` on the two primary ones, routing `DomainEventEnvelope` to `domain-events` and `CacheRefreshCommand` to `cache-refresh`. `when@test` swaps all five for `in-memory://`.
- `.env` holds the SQS DSNs (`sqs://aws-emulator:4566/...`, key `fake`). `config/services.yaml` registers `Aws\Sqs\SqsClient`. `composer.json` requires `aws/aws-sdk-php` and `symfony/amazon-sqs-messenger`.
- `DomainEvent::generateEventId($prefix)` returns `$prefix . bin2hex(random_bytes(16))` (a CSPRNG id since #228, not UUID v7). `DomainEventMessageHandler` invokes every matching subscriber and acknowledges the message when subscriber failures are caught (it logs them and emits a metric), so a subscriber failure never reaches the Messenger retry strategy; exceptions outside subscriber execution, for example in `DomainEventFactory`, still follow the transport retry strategy. It carries no idempotency key (the cache-refresh handler has only a 60 s dedupe marker in the Redis-backed `cache.customer` pool (Valkey after the migration) keyed by `dedupeKey()`; domain events have none). `ResilientAsyncEventDispatcher` swallows every dispatch error, so an event published while the broker is down is lost (ADR CS-11 and CS-12).
- `InfiniteRetryStrategy` (`src/Shared/Infrastructure/RetryStrategy/`) backs `failed-domain-events`; its `isRetryable` returns false only for a list of permanent failures (for example `DomainException`), so every other failure is retried forever. `CacheInvalidationDoctrineEventListener::postFlush` already invalidates cache tags synchronously in the request, independent of the queue.
- `BrokerCheckSubscriber` (health check) calls `SqsClient::createQueue('health-check-queue')` on every probe (the "SQS `createQueue` probe" of the strategy).
- Open issue #397 asks for customer notification events with an owner and actor for notification-service; it shares the Kafka topic design of S15.3.

### 2.5 Metrics and logs

- `src/Shared/Infrastructure/Observability/` holds the EMF stack: `AwsEmfBusinessMetricsEmitter`, `EmfPayloadFactory`, `EmfAwsMetadataFactory`, `EmfLogFormatter`, `Emf*Collection`, `Emf*Exception`, plus validators `EmfKey`, `EmfNamespace`, `EmfValue` in `Application/Validator`. `BusinessMetricsEmitterInterface` (Application) is the seam: callers (`CustomerCreatedMetricsSubscriber`, `CacheRefreshMetricFactory`, `RetryStrategyMetricFactory`, `EndpointInvocationsMetric`, `SqsDispatchFailureMetric`, `EventSubscriberFailureMetric`, `DlqRoutingMetric`) depend only on it. `AWS_EMF_NAMESPACE=CCore/BusinessMetrics` is set in `.env`. There is no `/metrics` endpoint.
- Issue #336 (metric-label injection through the raw request path) is a cardinality hazard the Prometheus adapter must not reintroduce.

### 2.6 Cache

- `config/packages/cache.yaml`: `cache.adapter.redis` on `REDIS_URL` (`redis://redis:6379/0`), pools `app` (24 h) and `cache.customer` (600 s, tags). TTLs are env-driven (`CUSTOMER_CACHE_*`: detail 600 s, lookup and collection 300 s, reference 1800 s). The standalone Valkey needs an explicit application namespace such as `cs:` (S15.5); its ACL user restricts permitted keys but does not prepend a prefix. `CachedCustomerRepository` already tolerates cache errors with a database fallback (class docblock), which matches the Valkey outage rule.

### 2.7 Quality gates that the migration must keep

- `AGENTS.md`: `make ci` must print the success line; PHPInsights 100/93/100/100 (src; 95 tests), Deptrac 0, Psalm 0 (also `forbid-static-methods` and `architecture-guard`), 100 % line coverage and 100 % Infection MSI. `scripts/validate-configuration.sh` locks `phpinsights*.php`, `psalm.xml`, `deptrac.yaml`, `infection.json5`, `phpmd*.xml`, `.php-cs-fixer.dist.php`.
- `scripts/check-architecture.php` suppresses native-array checks per directory; new directories (for example ORM mapping or migrations) need that list reviewed by a maintainer, because the guard is protected steering.
- Repository counts: 1363 tracked files, 337 files under `tests/Unit`, 21 Behat feature files, 20 repository skills (plus 3 guide files) in the repository skills directory.
- Delivery baseline (added 2026-12-07 for the parity check): 20 workflow files, 17 of them pull request lanes (`E2Etests`, `bats-tests`, `cache-performance-tests`, `code-lint-and-prettify`, `deptrac`, `documentation`, `graphql-diff`, `infection`, `load-tests`, `memory-tests`, `openapi-diff`, `openapi-validator`, `phpinsights`, `psalm`, `schemathesis`, `symfony`, `tests`), plus `autorelease.yml` and two template-sync workflows. There is no deployment workflow and no test against a deployed service. `make ci` excludes Bats, the load tests, Schemathesis, the cache performance tests, `docs-check` and the contract snapshot diffs, so a publish gate that ran only `make ci` would be weaker than the pull request gate (ADR CS-14).

## 3. Findings That Change the Plan

1. **No tenant concept exists.** Shard-ready rule 1 needs a tenant source. The plan adds an explicit decision and an open question (ADR CS-1, OQ-1): the tenant id comes from the identity context supplied by the gateway after #330 is closed; until then a configured default tenant makes the filter, keys and Citus guard real from the first migration.
2. **No compare-and-swap in core-service today.** The org case list (3.2) is satisfied vacuously for core-service. Optimistic locking is a new, optional design question and is not planned as migration work.
3. **Malformed-ULID behaviour differs** between today (ignored) and the org acceptance criterion (4xx). Decided on 2026-12-06 (OQ-3): a 400 response; the pinning test and its flip stay as planned.
4. **Reference tables are global.** Strategy 3.13 puts the types and statuses in Citus reference tables (no `tenant_id`). Today any client can create, patch and delete them through the public API (#332, #334). With reference data shared across tenants, write access must be admin-only at the gateway (OQ-2).
5. **The worker does not exist.** The single `php` container handles HTTP only. The Kafka move and the `cache-refresh` queue are dead without a consumer Deployment.
6. **Image carries secrets.** `.env` and the generated `.env.local.php` (which dumps the committed `.env` values) are in the production image; the target allows a `.env.local.php` only without secret values. `git` and `composer` are not: the final `frankenphp_prod` stage copies only selected runtime paths and `/srv/app` from the builder (they exist only in the base, dev and builder stages), so the plan keeps that property and guards it with a test (T15.2.4).
7. **Health route mismatch.** The org probe contract is `/ping` (startup, liveness) and `/api/health` (readiness). core-service has only `/api/health` returning 204 and it performs a write-like SQS call.
8. **The cache needs no code change** for the standalone Valkey except an explicit application namespace `cs:` (T15.5.1): the ACL user restricts permitted keys but does not prepend a prefix, and Symfony derives pool namespaces from a seed, not `cs:`. Needs a test that a Valkey outage does not fail requests.
9. **Overlapping open issues** that the plan reuses instead of duplicating: #330, #332, #335, #343, #344, #355 (blockers or removal), #336 (metric labels), #334 (dangling references, solved by foreign keys), #352 (unique-email race, solved by a unique key), #339 (anonymous-write throttling, belongs to the gateway), #347 (digest pinning), #350 (compose hardening), #363 and #365 (container scan and workflow lint, reused by the chart story), #396 (SQS to Kafka, the Kafka story), #397 (notification events).

## 4. External Facts Relied On (from the org plan, not re-verified here)

- PostgreSQL 19 was released on 19 November 2026; Citus does not support it yet, so the Citus guard job runs on PostgreSQL 18 until it does (strategy 3.1 local/CI row).
- CNPG Pooler (PgBouncer) in transaction mode serves core-service: no session state, no advisory locks, prepared statements must work (ADR-4, FR-14).
- Doctrine ORM and API Platform ORM filters, the paginator and `doctrine/migrations` are the standard toolset; exact versions are pinned at implementation time against `composer.lock` (the org rule is that no dependency younger than 14 days is adopted, NFR-28).

- Hosting (org plan v1.3, decision of 2026-12-12): one HA k3s cluster of three Contabo Cloud VPS 8 nodes in the EU with a rehearsal node in a second region; Cloudflare Tunnel is the only public entry; test and prod are namespaces (`core-service-test`, `core-service`).
- Data tier of the same decision: CloudNativePG backs up with pgBackRest to R2; prod Kafka has 3 brokers (factor 3, 2 in-sync replicas) and test 1; Valkey has Sentinel in prod and one instance in test.
- The org row for core-service lists no AWS service beyond the legacy SQS and EMF (strategy 5.1); the AWS footprint that remains org-wide (SES, the state bucket and its key, Budgets, EventBridge, CloudTrail, Access Analyzer) is not used by core-service at runtime.
  The AWS k6 harness `tests/Load/aws-*` (EC2 and S3) is the one AWS-dependent development tool and is an open follow-up under strategy 10.6 (replace by in-cluster k6 or retire) and stays until that change lands (org epic E30).

## 5. Open Questions Carried Forward

See `prd.md` section 7 (OQ-1 to OQ-7). None blocks planning; OQ-1 (tenant source) and OQ-2 (reference-data writers) must be answered before S34.2 and S32.2 start.
