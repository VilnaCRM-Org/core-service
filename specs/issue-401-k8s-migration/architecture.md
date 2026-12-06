# Architecture: core-service on the Kubernetes-Native Platform

Date: 2026-12-06. Inputs: `research.md`, `prd.md`, and the org ADRs ADR-2, ADR-4, ADR-7, ADR-9, ADR-10, ADR-14, ADR-17, ADR-18, ADR-23, ADR-24 in `specs/issue-307-k8s-native-platform/architecture.md` (VilnaCRM-Org/bootstrap-infrastructure#311).

## 1. Current State

```mermaid
flowchart LR
  client[Client] -->|HTTPS 443, HTTP/3| caddy[FrankenPHP + Caddy + Mercure hub]
  caddy --> app[Symfony 7 + API Platform 4]
  app -->|Doctrine ODM| mongo[(MongoDB 6)]
  app -->|Symfony Cache, tags| redis[(Redis 8)]
  app -->|SQS Messenger| sqs[(SQS, Floci locally)]
  app -->|EMF log lines| cw[CloudWatch]
  sqs -.no consumer.-> none[ ]
```

- One `php` container serves HTTP, TLS and Mercure. Nothing consumes the five SQS queues.
- Layers: `src/Core/Customer/{Domain,Application,Infrastructure}`, `src/Shared/*`, `src/Internal/HealthCheck`. Deptrac enforces hexagonal boundaries; the Domain is framework-free and annotation-free.
- CQRS flow: API Platform processor, command bus, handler, repository (`CachedCustomerRepository` over `MongoCustomerRepository`), domain event bus (`ResilientAsyncEventBus` to SQS), `DomainEventMessageHandler` runs subscribers (cache invalidation, metrics).
- Cache flow: `CacheInvalidationDoctrineEventListener` (ODM `onFlush`/`postFlush`) and domain-event subscribers send `CacheInvalidationCommand` and `CacheRefreshCommand`; `CacheRefreshCommandHandler` is the single consumer of `cache-refresh`.

## 2. Target State

```mermaid
flowchart LR
  gw[Gateway: authn, authz, rate limit] -->|HTTP :8080, tenant context| api[api Rollout: FrankenPHP, no TLS, no Mercure]
  api -->|Doctrine ORM via Pooler, tx mode| pooler[CNPG Pooler PgBouncer]
  pooler --> pg[(PostgreSQL 19, database core)]
  api -->|cs: prefix| valkey[(Valkey standalone)]
  api -->|Messenger Kafka transport| kafka[(Kafka, topics core.*)]
  kafka --> wde[worker: domain-events]
  kafka --> wcr[worker: cache-refresh]
  wde --> pooler
  wcr --> pooler
  wcr --> valkey
  api -->|/metrics| vm[VictoriaMetrics]
  api -->|OFREP| flags[GO Feature Flag relay]
  job[PreSync Job: doctrine:migrations:migrate, expand only] --> pooler
```

### 2.1 Workloads from the `vilna-service` library chart

| Workload               | Command                                                                                        | Replicas       | Notes                                                                                             |
| ---------------------- | ---------------------------------------------------------------------------------------------- | -------------- | ------------------------------------------------------------------------------------------------- |
| `api` Rollout          | `frankenphp run` on :8080                                                                      | 1 test, 2 prod | Canary, `maxUnavailable: 0`, `/ping` startup and liveness, `/api/health` readiness, preStop sleep |
| `worker-domain-events` | `bin/console messenger:consume domain-events failed-domain-events --time-limit --memory-limit` | fixed, CPU HPA | One consumer per pod; consumer group `core-service.domain-events`; retry and DLQ topics           |
| `worker-cache-refresh` | `bin/console messenger:consume cache-refresh failed-cache-refresh ...`                         | fixed, CPU HPA | Same shape; handler is `CacheRefreshCommandHandler`                                               |
| PreSync Job            | `bin/console doctrine:migrations:migrate --no-interaction`                                     | 1 per release  | Expand-only migrations; fails the sync before the Rollout changes                                 |
| `kafka-provision` Job  | chart values: topics, SCRAM user `core-service`, ACLs                                          | 1 per release  | Topic prefix ACL `core.`; consumer-group prefix ACL `core-service.`                               |

Memory: strategy 10.2 budgets 0.50 GB for all of core-service, api and workers together. S15.3 measures worker usage with `--memory-limit` and condition C2 is resolved in S15.6 before chart sizing; FrankenPHP worker mode keeps `FRANKENPHP_LOOP_MAX=500` (see `docs/frankenphp-worker-mode-comparison.md`).

### 2.2 Component changes (code level)

| Concern            | Today                                                                                                                                                                         | Target                                                                                                                                                                                                                                                                                               | Story                                                      |
| ------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------- |
| Edge               | `Caddyfile`: TLS 443, HTTP/3, Mercure, vulcain                                                                                                                                | Site `:8080`, `auto_https off`, no `mercure`, no `vulcain`; security headers kept                                                                                                                                                                                                                    | S15.2                                                      |
| Image              | `frankenphp_prod` with `.env`, `ext-mongodb` (no git or composer)                                                                                                             | Prod stage with `.dockerignore`d env files, still no git or composer, `pdo_pgsql`, `rdkafka`, `redis`, `intl`, `opcache`; digest-pinned bases; multi-arch                                                                                                                                            | S15.2, S15.6                                               |
| Health             | `/api/health`, 204, SQS `createQueue`, Mongo `listDatabases`                                                                                                                  | `/ping` (route in `config/routes.yaml` or a Caddy `respond`), `/api/health` readiness with ORM `SELECT 1`; Valkey ping and Kafka metadata are checked but non-fatal (degradation goes to a log line and the `messaging_broker_up` gauge, the 204 contract is unchanged, never fail readiness, CS-12) | S15.2 (`/ping`), S15.4                                     |
| Messaging          | SQS DSNs, `auto_setup: true`, `Aws\Sqs\SqsClient`                                                                                                                             | Kafka DSN from env, `auto_setup: false`, consumer group, retry and DLQ topics, no AWS SDK                                                                                                                                                                                                            | S15.3                                                      |
| Event ids          | `prefix . bin2hex(random_bytes(16))`                                                                                                                                          | UUID v7 (`Symfony\Component\Uid\UuidV7`) produced by an injected factory, never a static call                                                                                                                                                                                                        | S15.3                                                      |
| Idempotency        | `CacheRefreshCommandHandler` only: a 60 s dedupe marker in the Redis-backed `cache.customer` pool (Valkey after the migration) keyed by `dedupeKey()`; none for domain events | Per-subscriber atomic claim called inside `DomainEventMessageHandler` and `CacheRefreshCommandHandler` (not bus middleware) on a tenant-keyed `processed_messages` table (CS-8), behind the shared package's store interface, per E13                                                                | S15.3                                                      |
| Metrics            | `AwsEmfBusinessMetricsEmitter` and 31 more `Emf*` files under `src/`                                                                                                          | `PrometheusBusinessMetricsEmitter` implementing `BusinessMetricsEmitterInterface`; `/metrics` controller; metric-to-name mapping table                                                                                                                                                               | S15.4                                                      |
| Cache              | Redis adapter on `REDIS_URL`                                                                                                                                                  | Same adapter, `REDIS_URL` points at Valkey with ACL user `cs`; namespace prefix `cs:`                                                                                                                                                                                                                | S15.5                                                      |
| Flags              | none                                                                                                                                                                          | OpenFeature client behind an Application port, GO Feature Flag provider (E28)                                                                                                                                                                                                                        | S15.5                                                      |
| Persistence        | ODM documents, XML `*.mongodb.xml`, `Mongo*Repository`                                                                                                                        | ORM entities, XML `*.orm.xml`, `Orm*Repository` (Infrastructure), `doctrine/migrations` under `migrations/`                                                                                                                                                                                          | S32.2, S32.3                                               |
| ULID type          | `UlidType` (Mongo BSON binary)                                                                                                                                                | DBAL `UlidDbalType` (type name `ulid`) mapping `App\Shared\Domain\ValueObject\Ulid` to PostgreSQL `uuid`; ODM `UlidType` removed in S32.4                                                                                                                                                            | S32.2                                                      |
| Range filter       | `UlidRangeFilter` on ODM `Builder` (aggregation)                                                                                                                              | ORM `AbstractFilter` using `QueryBuilder` and a bound `uuid` parameter                                                                                                                                                                                                                               | S32.3                                                      |
| Cache invalidation | ODM `onFlush`/`postFlush` listener with `UnitOfWork` accessors                                                                                                                | ORM `onFlush`/`postFlush` listener (`Doctrine\ORM\Event\OnFlushEventArgs`), same commands                                                                                                                                                                                                            | S32.3                                                      |
| Tenant             | none                                                                                                                                                                          | `TenantContext` port (Application), `TenantFilter` (Doctrine SQL filter, `Infrastructure/Filter`), API Platform extension (`Infrastructure/Filter`)                                                                                                                                                  | S34.2                                                      |
| Test DB            | `doctrine:mongodb:schema:*`; `DatabaseCleaner` drops collections before Schemathesis seeding                                                                                  | `doctrine:migrations:migrate` in `setup-test-db` and `reset-db`; tests keep cleaning up through the repositories (`BaseApiCase`, Behat `TestDataCleaner`); `DatabaseCleaner` (Schemathesis seeding only) uses `TRUNCATE ... RESTART IDENTITY CASCADE` (T32.4.2)                                      | S34.2 (migrate step, T34.2.0), S32.4 (Mongo steps removed) |

## 3. Data Model (target)

All ids are ULIDs stored as `uuid` (byte order of PostgreSQL `uuid` equals the Crockford-base32 lexicographic order of a ULID, which keeps `ORDER BY id` identical to today's cursor order; S21.4 proves it).

```sql
-- reference tables (no tenant_id): Citus create_reference_table
CREATE TABLE customer_statuses (id uuid PRIMARY KEY, value varchar(255) NOT NULL);
CREATE UNIQUE INDEX uniq_customer_statuses_value ON customer_statuses (value);
CREATE TABLE customer_types (id uuid PRIMARY KEY, value varchar(255) NOT NULL);
CREATE UNIQUE INDEX uniq_customer_types_value ON customer_types (value);

-- tenant table: Citus create_distributed_table('customers', 'tenant_id')
CREATE TABLE customers (
  tenant_id   uuid        NOT NULL,
  id          uuid        NOT NULL,
  initials    varchar(255) NOT NULL,
  email       varchar(255) NOT NULL,
  phone       varchar(255) NOT NULL,
  lead_source varchar(255) NOT NULL,
  confirmed   boolean,
  status_id   uuid        NOT NULL REFERENCES customer_statuses (id),
  type_id     uuid        NOT NULL REFERENCES customer_types (id),
  created_at  timestamptz NOT NULL,
  updated_at  timestamptz NOT NULL,
  PRIMARY KEY (tenant_id, id),
  UNIQUE (tenant_id, email)
);
CREATE INDEX idx_customers_initials    ON customers (tenant_id, initials,    id);
CREATE INDEX idx_customers_phone       ON customers (tenant_id, phone,       id);
CREATE INDEX idx_customers_lead_source ON customers (tenant_id, lead_source, id);
CREATE INDEX idx_customers_created_at  ON customers (tenant_id, created_at,  id);
CREATE INDEX idx_customers_updated_at  ON customers (tenant_id, updated_at,  id);
CREATE INDEX idx_customers_confirmed   ON customers (tenant_id, confirmed,   id);
CREATE INDEX idx_customers_status      ON customers (tenant_id, status_id,   id);
CREATE INDEX idx_customers_type        ON customers (tenant_id, type_id,     id);
```

- The index list mirrors `Customer.mongodb.xml` (each compound `(field, ulid)` becomes `(tenant_id, field, id)`), so the Mongo index strategy carries over one to one. The unique index on `email` becomes `(tenant_id, email)`.
- Foreign keys from a distributed table to a reference table are allowed by Citus. No foreign key from a reference table to a distributed table. No foreign key between tenants.
- Reference-table deletes are blocked by the foreign key (`ON DELETE RESTRICT`), which closes #334 (dangling references) and is mapped to a 409 problem response.
- Column names are snake_case; the Domain property names do not change (XML mapping carries the translation).
- E35 adds `customers.attributes jsonb`, `field_definitions`, `customer_sort_keys` later (section 7).

### 3.1 Mapping from ODM to ORM

| ODM construct                                        | ORM construct                                                                                                                                                                                                    |
| ---------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `<id field-name="ulid" type="ulid" strategy="NONE">` | `<id name="ulid" type="ulid" column="id">` with `<generator strategy="NONE"/>`, composite with `tenant` field (`tenantId`); the API Platform identifier stays `ulid` only, so IRIs and GraphQL ids do not change |
| `reference-one ... store-as="id"`                    | `many-to-one` with `join-column` to the reference table                                                                                                                                                          |
| `date_immutable`, `date`                             | `datetimetz_immutable`, `datetimetz`                                                                                                                                                                             |
| `dm->persist()` then `flush()`                       | `EntityManager::persist()` then `flush()` (same `BaseRepository::save`)                                                                                                                                          |
| `DocumentManager::merge()` in `delete()`             | `EntityManager::find` or `getReference`; `merge()` is removed in ORM 3                                                                                                                                           |
| `findAllIterable()` Mongo cursor                     | `Query::toIterable()` with `fetch-size`, no server-side cursor (Pooler safe: batches of `LIMIT/keyset`)                                                                                                          |
| `UnitOfWork::getScheduledDocument*`                  | `UnitOfWork::getScheduledEntity*` and `getEntityChangeSet`                                                                                                                                                       |
| Unique index violation                               | `UniqueConstraintViolationException` mapped to the existing 422 validation response                                                                                                                              |

## 4. Messaging Design (E15 S15.3)

| Topic (proposed)             | Producer                       | Key                      | Retry / DLQ                                                                               | Consumer group               |
| ---------------------------- | ------------------------------ | ------------------------ | ----------------------------------------------------------------------------------------- | ---------------------------- |
| `core.customers.v1`          | `ResilientAsyncEventBus`       | customer id              | `core.domain-events.v1.retry`, `core.domain-events.v1.dlq` (shared by both domain topics) | `core-service.domain-events` |
| `core.customer-reference.v1` | same, reference-data events    | status or type id        | same shared topics                                                                        | `core-service.domain-events` |
| `core.cache-refresh.v1`      | `CacheRefreshCommand` dispatch | cache family + target id | `core.cache-refresh.v1.retry` only (no `.dlq`)                                            | `core-service.cache-refresh` |

- Mapping of the current five transports: `domain-events` publishes to `core.customers.v1` or `core.customer-reference.v1`, chosen per message by a topic stamp that `ResilientAsyncEventDispatcher` adds next to the key stamp (T15.3.7); `cache-refresh` publishes to `core.cache-refresh.v1`; `failed-domain-events` is the shared `core.domain-events.v1.retry` topic and `dead-domain-events` the shared `core.domain-events.v1.dlq` topic for both domain topics; `failed-cache-refresh` is `core.cache-refresh.v1.retry`, and cache-refresh has no `.dlq` (as today, a command that fails its last retry is dropped and logged, covered by stale-while-revalidate and the TTL bound, CS-12). The `.retry` stage of domain events is bounded (CS-11): 5 attempts with exponential backoff from 1 s to 5 min, then `.dlq`. `InfiniteRetryStrategy` is retired from the domain-event path, because at HEAD it retries every non-permanent failure forever, and it is not kept for `cache-refresh` either (that pair already uses bounded Messenger strategies). Retries re-publish to `.retry` with backoff and never block a partition.
- Envelope: `contracts/event-envelope/` schema of the platform (FR-32): `event_id` UUID v7, `event_name`, `occurred_on`, `aggregate_id`, `tenant_id`, `payload`. `tenant_id` and the actor fields requested by #397 are in the envelope from the first release (additive changes only afterwards).
- `DomainEventMessageHandler` today catches every subscriber `Throwable`, logs it, emits the failure metric and returns normally, so Messenger acknowledges the message and the retry strategy, the `.retry` topic and the `.dlq` topic are never reached for a subscriber failure (only an exception outside the subscriber loop, for example in `DomainEventFactory::fromEnvelope`, propagates). The target handler surfaces subscriber failures (CS-11) and claims each subscriber invocation through the atomic claim protocol of CS-8, keyed by `(tenant_id, event_id, subscriber class)`, so an at-least-once replay or a concurrent duplicate delivery does not double-emit metrics or double-refresh the cache.
- Events that never reach Kafka (broker down at publish time) are recovered by the reconciliation of CS-12, not by an outbox.

## 5. Observability Design (S15.4)

- Port stays `BusinessMetricsEmitterInterface` (`emit`, `emitCollection`). New adapter `PrometheusBusinessMetricsEmitter` writes counters and gauges to a process-local registry (APCu, already installed) and a `/metrics` controller renders the Prometheus text format; worker processes expose the same endpoint on a separate port (9464) for the `ServiceMonitor`.
- The EMF dimension model (`MetricDimensions`, `MetricDimension`) maps to Prometheus labels with an allow-list of label names and a fixed value set per label (`operation`, `resource`, `outcome`, `cache_family`, `source`), so a raw request path can never become a label (#336).
- Mapping table (name, type): `customers_created_total` (counter), `customers_updated_total`, `customers_deleted_total`, `endpoint_invocations_total{operation,outcome}`, `cache_hits_total`, `cache_misses_total`, `cache_refresh_scheduled_total`, `cache_refresh_succeeded_total`, `cache_refresh_failed_total`, `cache_refresh_stale_served_total`, `retry_attempts_total`, `dlq_routed_total`, `event_subscriber_failures_total`, `messaging_dispatch_failures_total` (replaces `SqsDispatchFailureMetric`), `messaging_broker_up` (gauge), `cache_reconcile_runs_total`, `cache_reconcile_invalidations_total`.
- Standard HTTP RED metrics come from the platform (gateway and `ServiceMonitor` on Caddy metrics); the app adds business metrics only.
- Logs: Monolog JSON formatter with `trace_id` extracted from `traceparent`; Caddy access log format keeps the `authorization` redaction and drops query strings for PII routes (#340).

## 6. Delivery Mechanics (strategy 4.2)

```text
deploy/
  chart/{Chart.yaml,values.yaml,values.schema.json,values-local.yaml,values-test.yaml,values-prod.yaml,
         release.yaml,templates/,sealed/{test,prod}/,tests/}
  routes/core-service.json
  flags/{test.yaml,prod.yaml}
  Tiltfile
.github/workflows/{ci.yml,publish.yml,promote.yml}   # call the org reusable workflows
```

- `values.yaml` keys: image (digest from `release.yaml`), `env` (non-secret), `secrets` (names only; values are SealedSecrets `core-db` with the `core` login URL through the Pooler, `app-secret`, `kafka-scram`, `valkey-acl`), `workers[]`, `migrations.enabled`, `kafka.topics[]`, `probes`, `resources`, `hpa`, `networkPolicy` (egress to Pooler, Kafka, Valkey, relay, DNS only).
- `release.yaml` is written only by the org GitHub App; the `service-ci.yml` required workflow and the branch ruleset protect it (strategy 4.3; core-service has no CODEOWNERS file today, so nothing relies on one). Existing `autorelease.yml` and `tempate-sync-pat.yml` interplay is reviewed in S15.6 (template-sync must not overwrite `deploy/`).
- Test environment deploys `main`; prod deploys `deploy/prod`, promoted only after canary analysis and soak in test (ADR-9).
- Local: `deploy/Tiltfile` fragment builds the image, installs the chart with `values-local.yaml` (one replica, dev secret, `*.localhost`), port-forwards 8080.
- Compose stays the fast developer and CI stack: services `php` (dev target), `database` (`postgres:19`), `redis` (kept for local cache, or Valkey), a Kafka single-broker service (`apache/kafka-native`), and no `aws-emulator`, `mongo` or Mercure. Kafka replaces `aws-emulator` in `ensure-test-services`.
- Makefile: new targets `forbid-legacy-stack` (grep gate), `migrations-migrate`, `migrations-diff-check`, `citus-guard`, `chart-lint`, `chart-unittest`, `flags-lint`, `worker-smoke`; removed or rewritten targets `setup-test-db`, `reset-db`, `load-fixtures`, `aws-emulator-smoke`, `aws-load-tests*`. Every new target is documented in `make help` (the `## ` comment convention) and in `docs/developer-guide.md`.

## 7. E35 Roadmap Design (not migration work)

```text
customers(tenant_id, id, ..., attributes jsonb)
field_definitions(tenant_id, path, type, filterable, sortable, PRIMARY KEY (tenant_id, path))
customer_sort_keys(tenant_id, customer_id, path, num numeric, text text, ts timestamptz,
                   PRIMARY KEY (tenant_id, customer_id, path))
GIN  customers USING gin (attributes jsonb_path_ops)            -- per tenant partition via tenant_id filter
BTREE customer_sort_keys (tenant_id, path, num), (tenant_id, path, text), (tenant_id, path, ts)
```

Writes validate `attributes` against a JSON Schema compiled from `field_definitions` and write sort keys in the same transaction. `AttributeFilter` and `AttributeOrderFilter` are API Platform filters (REST and GraphQL); `attributes @> :json` for equality; undefined path gives a 400. Citus: `customer_sort_keys` is co-located with `customers` on `tenant_id`; the Citus guard covers both tables. Optional later: ParadeDB `pg_search`.

## 8. Architecture Decision Records (repository level)

### CS-1 Tenant source and default tenant

- Status: Proposed (needs OQ-1 answer from api-gateway-service; assumption recorded).
- Context: no tenant concept exists; the shard-ready rules and the single filter need one from the first migration.
- Decision: `TenantContext` (Application port) returns a ULID. Production implementation reads the identity context forwarded by the gateway after authentication (header or claim name fixed by the gateway contract, trusted only from the gateway through NetworkPolicy and a signature). Until that contract exists the implementation returns `CORE_DEFAULT_TENANT_ID` from configuration (single-tenant mode). The filter, keys and Citus guard behave identically in both modes.
- Consequences: no schema change when real tenants arrive; a request without tenant context in multi-tenant mode is rejected with 401 before the repository is reached.
- Rejected: deriving tenant from a request body field (client-controlled); adding `tenant_id` later (violates rule 1 and costs 1 to 2 months at the Citus step).

### CS-2 ULID stored as native `uuid`

- Status: Accepted (confirmed by S21.4).
- Decision: custom DBAL type `ulid` mapping the Domain `Ulid` to PostgreSQL `uuid`; ids stay application-assigned; ordering equals today's string order.
- Consequences: compact keys, native btree order, no `varchar(26)` comparisons; the DBAL type replaces the Mongo `UlidType` and keeps the existing transformer.
- Rejected: `char(26)` (larger indexes, collation risk), `bigserial` (single-server sequence, breaks rule 3).

### CS-3 Annotation-free XML mapping

- Status: Accepted.
- Decision: `config/doctrine/*.orm.xml`, `doctrine_orm` in `config/packages/doctrine.yaml`; no attributes in Domain entities; Deptrac unchanged.
- Rejected: PHP attributes on Domain classes (violates the domain-purity rule in `AGENTS.md`).

### CS-4 Migrations: expand only in the PreSync Job

- Status: Accepted (strategy 5.7).
- Decision: `doctrine/migrations`, one migration class per change, `up()` only additive (new table, nullable column, index created normally on a small table, `CONCURRENTLY` marked for later large tables); destructive changes ship one release later and need a human approval label.
- Consequences: the previous Rollout revision always works against the new schema; a rollback never needs a down migration.

### CS-5 Pooler-safe ORM usage

- Status: Accepted (ADR-4, FR-14).
- Decision: no `SET` statements, advisory locks, `LISTEN`, temp tables or server-side cursors; long transactions avoided; the `doctrine.dbal` connection uses `driver: pdo_pgsql` with emulated prepares disabled only if the S21.5 slice shows protocol-level prepared statements work through the Pooler; otherwise `PDO::ATTR_EMULATE_PREPARES` is enabled and documented. Native prepares through PgBouncer transaction mode need PgBouncer 1.21 or later with `max_prepared_statements` above 0 on the CNPG Pooler (org S25.3 setting, checked in S21.5). doctrine/migrations and Doctrine ORM take no advisory locks; the PreSync Job connection (Pooler or the CNPG `-rw` service) is decided in S21.5, because non-transactional DDL such as `CREATE INDEX CONCURRENTLY` and long statements may hit Pooler timeouts. A CI check runs the integration suite through a PgBouncer container in transaction mode.
- Rejected: session pooling for core-service (wastes server connections; gateway alone uses session mode).

### CS-6 Deliberate contract delta: malformed cursor is a 4xx

- Status: Proposed (OQ-3).
- Context: today `UlidFilterProcessor` ignores a malformed ULID or an unknown operator and the request succeeds with an unfiltered result, which silently returns the wrong page. The org acceptance criteria require a 4xx problem response.
- Decision: pin today's behaviour in S32.1 as a characterization test marked `@group behaviour-delta`, change it in S32.3 with a Behat scenario that expects 400 `application/problem+json`, document the change in `docs/api-endpoints.md` and `CHANGELOG.md`, and regenerate the OpenAPI snapshot (the filter description gains a 400 response).
- Rejected: keeping silent ignore (data-correctness hazard once clients paginate through large tenants).

### CS-7 Cache semantics survive the ORM move unchanged

- Status: Accepted.
- Decision: keys, tags, TTLs, SWR and refresh policy classes (`CustomerCachePolicyCollection`, `CustomerCacheTagResolver`, `CacheKeyBuilder`) do not change; only the change-set source changes (CS listener port). Tags and keys gain no tenant segment in single-tenant mode; the tenant segment is added in S34.2 behind `TenantContext` so a multi-tenant deployment never shares cache entries.
- Consequence: a one-time cache flush at cut-over is acceptable (Valkey starts empty by plan).

### CS-8 Idempotency store

- Status: Proposed (depends on the E13 shared package, S13.3).
- Decision: use the shared package's idempotency store interface (not its bus middleware); the store is a PostgreSQL table in database `core`, `processed_messages(tenant_id uuid, message_id uuid, handler text, status text NOT NULL, claim_token uuid NOT NULL, claimed_at timestamptz NOT NULL, processed_at timestamptz NULL, PRIMARY KEY (tenant_id, message_id, handler))`, a distributed table in the Citus guard, with a retention job that deletes only `done` rows older than `CORE_IDEMPOTENCY_RETENTION_DAYS` (default 14). Replay horizon: the bundle and the org plan give no retention for the core topics, so this plan sets `retention.ms` of every consumed topic (the three primary topics and the `.retry` topics) to 7 days (`kafka.topics[].retentionDays: 7`), and `CORE_IDEMPOTENCY_RETENTION_DAYS` must exceed the largest topic retention, with a margin (default 14), so the purge never removes a claim for a message that is still replayable. A startup check of the worker fails when `CORE_IDEMPOTENCY_RETENTION_DAYS` is not greater than `CORE_KAFKA_TOPIC_RETENTION_DAYS` (the largest consumed-topic retention; both variables get defaults in `.env` with T15.3.8 and are set by the chart values in T15.6.2), and the chart values schema fails the same way (T15.6.2). A consumer-group offset reset beyond the horizon is an operator action whose replay semantics (effects repeated once) are accepted. It is not Valkey, so dedupe survives a cache flush. The `handler` column holds the subscriber class for domain events (CS-11) and the handler class for `cache-refresh` commands; for `CacheRefreshCommand`, the message id is a UUID v7 stamp added at its single dispatch site, `CacheInvalidationCommandHandler::dispatchRefreshCommand` (T15.3.7; the command class is unchanged) and the message id and the tenant are passed to the handler by the worker-side middleware of T34.2.2 (the configured default tenant when no stamp is present; domain events keep the `event_id` of the envelope as their message id). Claim protocol (an atomic claim, never check-then-act): (1) `INSERT ... ON CONFLICT DO NOTHING` of an `in_progress` row with `claimed_at = now()`; one affected row means this delivery owns the claim and runs the handler. Each claim and takeover writes a fresh `claim_token` (UUID v7) that the caller keeps. (2) No row inserted and the existing row is `done`: skip, the effect already happened. (3) The existing row is `in_progress` and `claimed_at` is older than the lease (`CORE_IDEMPOTENCY_LEASE_SECONDS`, default 120): takeover with `UPDATE ... SET claimed_at = now(), claim_token = :new WHERE <primary key> AND status = 'in_progress' AND claimed_at < now() - lease`, and exactly one concurrent taker sees one affected row. A taker that sees zero affected rows (another taker won, or the row became `done` or was released) treats the result as `InProgress`, so the delivery is retried. (4) The existing row is `in_progress` within the lease: a concurrent duplicate delivery, which does not run the handler and counts as a retryable failure, so Messenger redelivers it after the backoff and by then the row is `done` (skip) or stale (takeover). (4a) No row inserted and no row found (released in between): treated as `InProgress`, so the delivery is retried. (5) On success `UPDATE ... SET status = 'done', processed_at = now() WHERE <primary key> AND claim_token = :token`. On failure `DELETE ... WHERE <primary key> AND claim_token = :token AND status = 'in_progress'`. Zero affected rows means the claim was lost to a takeover; this is logged and counted, never overwritten. Each store call commits on its own (autocommit, no `doctrine_transaction` middleware on the consumer buses). The lease must exceed the longest subscriber run (worker time limit); a lease that expires under a live owner can repeat the effect once, which the current subscribers tolerate. The store API is `claim(tenantId, messageId, handler): ClaimResult` (`Acquired` with the `claim_token`, `AlreadyDone`, `InProgress`), `markDone(tenantId, messageId, handler, token)` and `release(tenantId, messageId, handler, token)`, called per subscriber invocation by the consumer handlers (CS-11), not by bus middleware, because only the handler knows which subscriber succeeded. Phasing: PostgreSQL does not exist before the ORM wave (S34.2), so the store, the guard and the rethrow of CS-11 all land together in the ORM wave (T15.3.8, then T15.3.12); until then the handler is unchanged (it swallows subscriber failures), so there are no retries and no replays of a failed subscriber, and the effects of the current subscribers (cache tag invalidation, metric counters) tolerate a duplicate delivery. A crash after the effect but before `markDone` can repeat the effect once after the lease expires, which these subscribers tolerate; the guarantee is effectively once for concurrent duplicates and at-least-once for crashes. If the shared package from E13 ships a store without a tenant key, this repository keeps its own store behind the package's interface (risk CR-11).
- Rejected: Valkey keys with TTL (a flush or outage would re-run side effects).

### CS-9 Reference data is global, writes are admin-only

- Status: Proposed (OQ-2).
- Decision: keep `customer_types` and `customer_statuses` as Citus reference tables as the strategy states; the gateway route file marks POST, PUT, PATCH and DELETE on those resources admin-only (extends #332); the app keeps its own authorization check so the service does not rely on the gateway alone.
- Consequence: if product later wants per-tenant statuses, add a nullable `tenant_id` table variant in a new migration; the Citus guard already enforces the rule on whichever shape lands.

### CS-10 Citus guard on PostgreSQL 18 until Citus supports 19

- Status: Accepted (strategy 3.1).
- Decision: the guard job uses `citusdata/citus` (PostgreSQL 18 tag, pinned by digest) with the same migrations; it checks every table: either a distribution column `tenant_id` with `create_distributed_table`, or a listed reference table with `create_reference_table`. The classification of every table (distributed by `tenant_id`, reference, or coordinator-local such as `doctrine_migration_versions`) lives in `tests/Citus/tables.json` (created in S34.1, filled in S32.2). A negative fixture migration (a table without `tenant_id`) must fail the job.
- Consequence: a Citus-incompatible construct (for example a unique key without the distribution column, a cross-tenant foreign key) fails the job before it reaches `main`.

### CS-11 Subscriber failures reach the retry and DLQ path

- Status: Proposed.
- Context: `DomainEventMessageHandler::executeSubscriber` catches every `Throwable` and `handleSubscriberFailure` only logs and emits a metric (its docblock: "no retry to avoid loops"). Messenger therefore acknowledges the message, and the retry strategy (`max_retries: 3`, 60 s, multiplier 2), `failed-domain-events` (`InfiniteRetryStrategy`) and `dead-domain-events` never run for a subscriber failure. Mapping those transports to Kafka `.retry` and `.dlq` topics would be dead configuration.
- Decision: the handler still runs every matching subscriber, so one failing subscriber never blocks the others, and keeps the log (no payload, no PII) and the metric. After the loop it throws one `DomainEventSubscribersFailedException` (message holds subscriber class names only, no payload) that chains as `previous` the first non-permanent subscriber exception when one exists (otherwise the first permanent one) and carries its own permanent flag, set only when every failed subscriber failed with a permanent failure (an `InProgress` outcome is never permanent), when at least one subscriber failed. Messenger then applies the `domain-events` retry strategy (3 retries, 60 s, multiplier 2, unchanged) and moves the message to the `.retry` topic (`failed-domain-events`), which gets a bounded, delayed strategy: N = 5 attempts with exponential backoff from 1 s to 5 min (`delay: 1000`, `multiplier: 5`, `max_delay: 300000`). After the fifth failed attempt the message goes to the `.dlq` topic (`dead-domain-events`). `retry_attempts_total` and `dlq_routed_total` count each stage. A redelivery re-runs only the failed subscribers, because the claim of a failed subscriber is released while the claim of a successful one stays `done` (CS-8, keyed by `(tenant_id, event_id, subscriber class)`); two concurrent deliveries of one event run each subscriber once, because only the delivery that wins the atomic claim runs it.
- `InfiniteRetryStrategy` decision: at HEAD its `isRetryable` returns false only for `PERMANENT_FAILURES` (for example `DomainException`) and true for everything else, so a wrapped transient error would retry forever and never reach the DLQ. It is retired from `failed-domain-events` and replaced by a bounded strategy in the same `RetryStrategy` directory that keeps its permanent-failure classification for other exceptions but classifies a `DomainEventSubscribersFailedException` by its own permanent flag only, without walking its `previous` chain (an aggregate exception whose failed subscribers all failed permanently is not retried on the `.retry` stage and goes to `.dlq` after the primary-stage retries). It is not kept for `cache-refresh`, which already uses bounded Messenger retries (`failed-cache-refresh`: 3 retries). The class, its tests and `src/Shared/Infrastructure/RetryStrategy/README.md` are updated in T15.3.12.
- Consequences: the per-subscriber guard (T15.3.8) lands before the rethrow (T15.3.12), in the same ORM wave, because without it a rethrow would replay the subscribers that already succeeded. The handler docblock is updated. A permanently failing subscriber ends in the DLQ after a bounded, delayed series of attempts, with an alert on `dlq_routed_total`, never in a hot loop or an endless retry.
- Rejected: keeping the swallow (a transient database or Valkey fault would lose a cache invalidation for good); keeping an infinite `.retry` stage (never reaches the DLQ); retrying inside the handler (blocks the partition).

### CS-12 Kafka outage: readiness stays up and lost events are reconciled

- Status: Proposed.
- Context: `ResilientAsyncEventDispatcher::dispatchSingle` catches every `Throwable` from the bus, logs, emits a metric and returns `false`, so that the request never fails. With Kafka down the event never reaches a topic, the retry topic included, and nothing replays it. The consumers of core-service events hold only derived state (cache invalidation and refresh, metrics); PostgreSQL stays the system of record.
- Decision on readiness: `/api/health` checks the database and treats Valkey and the Kafka metadata call as non-fatal. A Kafka failure is reported as `degraded` in a log line and in the `messaging_broker_up` gauge only (the `/api/health` contract, 204 without a body and 500 on failure, is unchanged, as pinned by the OpenAPI snapshot and `tests/Integration/HealthCheckTest.php`; T15.4.5 adds a Behat scenario for it) and never turns readiness red, so API pods stay in service while Kafka is down (CS-NFR-10).
- Decision on recovery: no outbox for core-service topics now (revisit with #397 notification consumers, OQ-5). Instead three layers, each with a test; the listener is the primary path, the sweep and the TTLs are the safety net. (1) Synchronous listener: cache tags are already invalidated in the request by the Doctrine flush listener (`CacheInvalidationDoctrineEventListener::postFlush` through `CacheInvalidationCommandHandler`, ported to the ORM under CS-7 and CR-2), independent of Kafka; it covers creates, updates and deletes. When the dispatch fails the dispatcher only counts `messaging_dispatch_failures_total` and never throws; it has no event-to-tags mapping and adds none. The proactive refresh commands that the handler sends over `cache-refresh` (also Kafka) are best effort and are covered by stale-while-revalidate on the next read. (2) Sweep: `bin/console app:cache:reconcile`, run by a chart CronJob every 5 minutes, invalidates the tags of customers whose `updated_at` falls inside the last 15 minutes (three runs of overlap) and all reference-data tags (it never sees deleted rows; deletes rely on the synchronous listener and the TTL bound), per tenant through `TenantContext`, and counts `cache_reconcile_runs_total` and `cache_reconcile_invalidations_total`. (3) Bound: every cache entry expires by TTL (`CUSTOMER_CACHE_*`: detail 600 s, lookup and collection 300 s, reference 1800 s), so staleness never exceeds the longest TTL even when Valkey was unreachable during layers 1 and 2.
- Consequences: a lost event costs at most one sweep period of stale cache while Valkey is up and at most 1800 s otherwise; a lost metrics event costs one counter increment. A lost `cache-refresh` command is covered by the next read (stale-while-revalidate recomputes) and by the same TTLs.
- Rejected: a transactional outbox now (a new write table, a relay worker and a Citus-guarded schema for consumers that hold no authoritative state); Kafka producer retries alone (bounded by the request, which must not block); failing readiness on broker loss (removes every API pod from service for a derived-state outage).

## 9. Risks and Mitigations (repository view)

| Id    | Risk                                                                                        | Likelihood / Impact | Mitigation                                                                                                                   |
| ----- | ------------------------------------------------------------------------------------------- | ------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| CR-1  | Cursor order differs between Mongo binary and PostgreSQL `uuid` for some ULIDs              | Low / High          | S21.4 test with 1000 generated and 100 boundary ULIDs (same millisecond, max and min values)                                 |
| CR-2  | ORM change-set listener misses a write path (bulk update, `NormalizeCustomerEmailsCommand`) | Medium / Medium     | Port the repository-fallback classification of issue 176; Behat plus integration test per path                               |
| CR-3  | 100 percent coverage and MSI gates slow or block the ORM rewrite                            | Medium / Medium     | Pinning tests first; split pull requests by story; never lower thresholds                                                    |
| CR-4  | Pooler transaction mode breaks prepared statements or the paginator                         | Medium / High       | S21.5 slice first; CI job through PgBouncer                                                                                  |
| CR-5  | Kafka transport package (E13) late or incompatible                                          | Medium / High       | S15.3 depends on S13.6; interface-level contract test in this repo; fall back to staying on in-memory transport in test only |
| CR-6  | Tenant source unavailable when exposure starts                                              | Medium / Medium     | Default-tenant mode is complete and safe for a single-tenant launch; CS-1                                                    |
| CR-7  | Reference tables writable by every tenant                                                   | Medium / High       | CS-9 admin-only; app-level check; test                                                                                       |
| CR-8  | A blocker issue (#330 etc.) is closed incorrectly                                           | Low / High          | S15.1 guard reads issue state and requires the fixing PR to be merged and tests present                                      |
| CR-9  | Worker pods leak memory in FrankenPHP/consumer mode                                         | Medium / Medium     | `--memory-limit` and `--time-limit`; `worker-smoke`; existing `memory-tests` pattern extended                                |
| CR-10 | `check-architecture.php` and Deptrac need new directories (migrations, Citus guard)         | Medium / Low        | Request maintainer approval under the approval label; do not edit protected config                                           |
| CR-11 | The shared idempotency store (E13) has no tenant key and fails the Citus guard              | Medium / Low        | Keep a local tenant-keyed store behind the same interface (CS-8)                                                             |

## 10. Quality Gate Impact

- No threshold changes. New classes ship with unit tests at 100 percent line coverage and mutation tests at 100 percent MSI. Deptrac layers stay: ORM and DBAL types live in Infrastructure; `TenantContext` interface in Application; entities in Domain without Doctrine imports.
- Gates added (not lowered): `forbid-legacy-stack`, `shard-rules`, `citus-guard`, `chart-unittest`, `flags-lint`, `security-blockers-guard`. The `ci` target in `Makefile` gains `forbid-legacy-stack` (T15.2.6) and `shard-rules` (T34.1.4); `security-blockers-guard` stays out of `make ci` (T15.1.3); `citus-guard`, `chart-unittest` and `flags-lint` run as their own workflow jobs. Each is a Makefile or workflow change reviewed in the story pull request.
- Contract gates: `openapi-diff.yml` and `graphql-diff.yml` stay as they are and must show only the documented deltas: CS-6 (malformed cursor 400) and the 409 on deleting a referenced type or status (T32.2.4, #334). Deltas introduced by the security fixes (#330, #332, #335, #344) are documented in their own pull requests.
