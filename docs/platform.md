# Core Service on the VilnaCRM platform

What the k3s platform of `VilnaCRM-Org/bootstrap-infrastructure` accepts, how `deploy/chart/` meets it, and what must exist before the first deploy (epic E15, [issue 401](https://github.com/VilnaCRM-Org/core-service/issues/401)). The comparison is with bootstrap-infrastructure at commit `caf8b9e9f6796e8dcf684f681eb6f73360b67bdc` and the library chart `vilna-service` 0.8.0.

**The chart cannot be deployed yet.** The service stores its data in PostgreSQL 19 now, as the platform wants it, but the [prerequisites](#prerequisites-before-the-first-deploy) below do not exist.

## Stories of epic E15

| Story                             | State                                                                                                                                                                                                                                                                                                                                                                                                                    |
| --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| S15.1 Security blockers           | List and guard are done, and all five fixes ([security-blockers.md](security-blockers.md))                                                                                                                                                                                                                                                                                                                               |
| S15.2 Mercure, plain HTTP, image  | Done                                                                                                                                                                                                                                                                                                                                                                                                                     |
| S15.3 Kafka, UUID v7, worker      | Done except for the [shared package and the topic names](#differences-from-the-texts-of-the-epic), so issue 396 stays open. Events use the [envelope of the platform](#events). Tests with Kafka prove one effect for two deliveries. Off in the cluster, see [Messages](#messages)                                                                                                                                      |
| S15.4 Metrics and probes          | Done, with the [audit log](security.md#audit-log), the metrics of the worker and the ban of SQS outside the load-test harness                                                                                                                                                                                                                                                                                            |
| S15.5 Valkey and flags            | Valkey is done ([advanced-configuration.md](advanced-configuration.md#valkey)). Flags are ready and off ([feature-flags.md](feature-flags.md)), because the platform has no running relay                                                                                                                                                                                                                                |
| S15.6 Chart, values, Tilt, routes | Done and checked by rendering, not in a cluster. `deploy/Tiltfile` was never run. It has the [migration Job](#database-migrations) and the message worker; the platform creates the topics                                                                                                                                                                                                                               |
| S15.7 Import of live data         | Not needed: the owner decided on 2026-12-12 that there is no production data and every database starts empty (ADR-47 of bootstrap-infrastructure)                                                                                                                                                                                                                                                                        |
| S15.8 Exposure in steps           | Waiting. The [runbook](operational.md#exposure-in-steps) is prepared. It needs a deployed service, the flag platform, closed issues of the blockers, and the token of a test user                                                                                                                                                                                                                                        |
| S15.9 Gate and runbooks           | Gate, alerts, [runbooks](operational.md#runbooks) and a dashboard are done and tested without a cluster. The dashboard is off (`observability.dashboards.enabled`), because the platform cannot load one yet. It has the format of Grafana; the plan names Perses, so it must be converted. Missing: `deployed-verify.yml` with the status `deploy/verify` (S37.3), which does not exist in bootstrap-infrastructure yet |

## Stories of epics E32 and E34

| Story                                        | State                                                                                                                                                                                                                                                           |
| -------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| S32.1 to S32.4 PostgreSQL instead of MongoDB | Done. The `value` of types and statuses is not unique, because the API accepts duplicates today                                                                                                                                                                 |
| S32.5, S32.6 Import of live data             | Not needed, see S15.7 and the [decisions of the owner](security-blockers.md#decisions-of-the-owner)                                                                                                                                                             |
| S34.1 Shard-ready rules                      | Done, `make shard-rules`                                                                                                                                                                                                                                        |
| S34.2 Tenant context and filter              | Done with one default tenant. Open: which claim or header names the tenant (OQ-1). Until then `CORE_TENANCY_MODE=multi` answers `401`                                                                                                                           |
| S34.3 Citus guard                            | Done on PostgreSQL 18, because Citus does not support 19 yet                                                                                                                                                                                                    |
| S34.4 Scale-out path                         | Done: the [document](performance.md#scale-out-path) and alerts for information for steps 1 to 3 (`observability.scaleOut.enabled`). They are off, because the platform does not have the metrics of the database cluster yet. Steps 4 and 5 stay a manual check |

## What the platform accepts and what the chart does

| Subject             | Platform                                                                            | Chart                                                                                                                                                                                                      |
| ------------------- | ----------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Library chart       | A service builds on `vilna-service` from GHCR                                       | `vilna-service.digest` pins the archive; `make chart-library` downloads and compares it                                                                                                                    |
| Image               | Only `ghcr.io/vilnacrm-org/<service>` by digest                                     | Argo CD sets the digest from `deploy/chart/release.yaml`. The zero digest of the values files only renders                                                                                                 |
| Names               | Release `core-service`, namespaces `core-service-test` and `core-service`           | The same                                                                                                                                                                                                   |
| Canary              | Argo Rollouts; a Job of the Rollouts controller is refused                          | Queries on the metrics of the new pods: scraped, share of 5xx, p95 latency, restarts. No data counts as a failure                                                                                          |
| Network policies    | Owned by the tenancy, chosen by labels `vilna.io/egress-<class>`                    | The pods carry `databases` and `valkey`, and with Kafka also `kafka`. The chart has no NetworkPolicy, because the platform refuses one                                                                     |
| Quota, size `small` | test: 500m CPU, 512Mi requested, 1Gi limit, 10 pods; prod: 1 CPU, 1Gi, 2Gi, 20 pods | Peak during a rollout: test 200m, 384Mi, 768Mi, 2 pods; prod 300m, 576Mi, 1152Mi, 3 pods. With Kafka: test 260m, 512Mi, 1024Mi, 3 pods, which is all the memory there is; prod 360m, 704Mi, 1408Mi, 4 pods |
| Metrics             | Scrape of allowed ports                                                             | One ServiceMonitor, port 9090, paths `/metrics` and `/metrics/app`. With Kafka a second one for the worker, port 9464                                                                                      |
| Admission           | Offline checker `platform_chart_admission.py`                                       | One accepted finding, `AD005` for the `SealedSecret`: the checker does not know this kind yet                                                                                                              |

`make chart-test` repeats the comparison: it renders both environments as Argo CD does, checks the schemas, runs the checker of the pinned commit and adds up the quota.

**The canary is weaker than a test of the endpoints.** While nobody calls the service, only the probes make requests. The canary then proves that the new pods start, reach the database and answer the health check. The gate Job after the sync checks the health, the release and that a request without a token is refused. It has no token, so it reads no data.

## Prerequisites before the first deploy

Nothing of this section exists today.

### Tenant

| Item            | Value                                                                                                                    |
| --------------- | ------------------------------------------------------------------------------------------------------------------------ |
| Tenant entry    | `platform/tenancy/tenants/core-service.yaml` with `size: small`. `kafka: true` is refused until the Kafka controls exist |
| Ingress         | From the API gateway and from pods of the same namespace (the gate Job) to port 8080, nothing else                       |
| Scrape port     | 9090, and 9464 of the message worker                                                                                     |
| Egress classes  | `databases` and `valkey`; `kafka` with `kafka.enabled`                                                                   |
| Deploy switch   | `deploy.test: true`; the platform refuses it today (TN016)                                                               |
| Sealed Secrets  | `core-service-test` and `core-service` in `additionalNamespaces` of the add-on, and their Role and RoleBinding           |
| Offline checker | `SealedSecret` as an admitted kind (`AD005`)                                                                             |
| Observability   | The namespace in `watch`, `watchNamespaces`, `targets` and `platform/rbac/observability.yaml`, and a receiver for alerts |
| Releases        | `release-pr.yml`, `promote.yml` and the release baselines do not know `core-service`                                     |
| Routes          | The gateway must read `deploy/routes/core-service.json`, after the issues of the blockers are closed                     |

### Who may call the service

The gateway and the service both check the access token of user-service ([security.md](security.md#authentication-and-authorization)). This needs:

| Who          | What                                                                                                                                                                                                      |
| ------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| API gateway  | The upstream of core-service with `forwardCredentials: true`. Without it the gateway removes the token, and every request gets 401                                                                        |
| user-service | Its public signing key as a JSON Web Key Set, one per environment. It goes into `vilna-service.config.JWT_PUBLIC_KEYSET` of the values file. It is no secret; `make chart-readiness` refuses an empty set |
| user-service | `ROLE_ADMIN` in the token of an administrator. Nobody gets it today                                                                                                                                       |
| Platform     | A test account for the gate, so that it can read data                                                                                                                                                     |

`deploy/routes/core-service.json` still leaves out GraphQL and the writes on types and statuses. Add them when an administrator can get a token.

### Data services

| Item       | Value                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| ---------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PostgreSQL | An empty database on PostgreSQL 19 and two logins. **`core-db-migrate`** owns the schema and connects to the primary; only the migration Job uses it. **`core-service`** may only `SELECT`, `INSERT`, `UPDATE` and `DELETE`, also on tables that a later migration creates (`ALTER DEFAULT PRIVILEGES FOR ROLE "core-db-migrate"`), but it may only read `doctrine_migration_versions`. It connects through the pooler (transaction mode, `max_prepared_statements` above 0) and has a `statement_timeout`, for example 5 s. A break-in into the service can then not change the schema |
| Valkey     | An add-on that does not exist yet, with an ACL user limited to the keys `cs:*`, reached over TLS in production                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |

### Credentials

| Secret            | Keys                                             | Read by                            | Place of the sealed text                                         |
| ----------------- | ------------------------------------------------ | ---------------------------------- | ---------------------------------------------------------------- |
| `core-service`    | `APP_SECRET`, `DATABASE_URL`, `REDIS_URL`        | The service                        | `sealedSecret.encryptedData`, one entry per key                  |
| `core-service`    | `KAFKA_SASL_PASSWORD`, only with `kafka.enabled` | The service and the message worker | `sealedSecret.encryptedData`, and its name in `credentials.keys` |
| `core-db-migrate` | `DATABASE_URL`                                   | The migration Job                  | `migration.encryptedDatabaseUrl`                                 |

Both URLs of the database end in `?serverVersion=19&charset=utf8`. The one of the service has the login `core-service` and names the pooler, the one of the migration Job has the login `core-db-migrate` and names the primary (the `-rw` service of CloudNativePG).

The owner seals each value for one cluster, one namespace and one Secret name, and puts only the sealed text into `values-test.yaml` or `values-prod.yaml`. For `core-db-migrate`, change `--name`:

```bash
kubeseal --raw --namespace core-service-test --name core-service --from-file=/dev/stdin
```

The command reads the value from the standard input, so it is in no file and no shell history. `make chart-readiness CHART_ENV=test` refuses a placeholder. A changed sealed value of `core-service` restarts the pods.

## Database migrations

The Job `core-service-migrate` runs `doctrine:migrations:migrate` with the new image in each sync, before the Rollout changes. If it fails, the sync stops and the old version keeps serving ([runbook](operational.md#failed-migration)).

- It connects to the primary and not to the pooler, because long statements and `CREATE INDEX CONCURRENTLY` do not work in transaction mode (decision C4). Its URL has a Secret of its own; the chart refuses to share it with the pods of the service.
- It is a Sync hook in wave -1 and not a PreSync hook, as the epic says. Argo CD creates a `SealedSecret` in the Sync phase, so a PreSync Job of the first deploy would wait for its Secret until it fails. The order that the epic wants is the same.
- The platform has one egress class for the whole namespace of the databases. It cannot yet let only this Job reach the primary, as the architecture asks.

## Messages

In the cluster every message is still handled inside the request (`sync://`), because the platform has no Kafka yet. This is a real limit: a failed event handler has no second attempt there. The request itself still succeeds, and the alert `CoreServiceEventFailures` reports the loss.

The service and the chart are ready for Kafka, and the local stack uses it:

1. **Transport.** An own small transport on the extension `rdkafka`, with SASL_SSL and the login of the service.
2. **Topics.** `deploy/kafka/topics.yaml`: `core.events.v1` with `.retry` and `.dlq`, and `core.cache-refresh.v1` with `.retry`. The platform creates them.
3. **Consumer.** It stores each event that a subscriber has finished, in `processed_messages`.
4. **Metrics of the worker.** The worker writes them to `WORKER_METRICS_FILE`, which a sidecar on port 9464 serves (decision C1 of the epic). A stopped sidecar raises `CoreServiceWorkerDown`.
5. **Periodic tasks.** The worker also runs two: `app:cache:reconcile` every 5 minutes removes the cache entries of customers that changed recently and those of all types and statuses, and `app:idempotency:purge` once a day removes the entries of `processed_messages` that are older than 14 days.

There is no outbox: an event is lost when the broker is down or the process dies right after a customer is saved. Each write clears the cache itself, so such a loss costs a cache refresh and a count in the metrics.

**One worker is enough (decision C2).** Measured on 2026-12-26 with the production image and the limits of the pod:

| Container | At rest | While it handles 12,000 waiting messages | Requested | Limit |
| --------- | ------- | ---------------------------------------- | --------- | ----- |
| `worker`  | 30 MiB  | 49 MiB                                   | 96 MiB    | 192   |
| `metrics` | 15 MiB  | 15 MiB, 30 MiB in an earlier run         | 32 MiB    | 64    |

It handles about 400 cache refreshes per second. The measurement had no TLS to the brokers.

Two separate consumers, measured the same day with 1000 new customers, need 28 MiB each at rest. The one for events needed 36 MiB at most, the one for cache refreshes 39 MiB.

The budget of the service is 0.50 GB of requested memory, read as 0.50 GiB (512 MiB):

| Variant                                                   | Requested in production     | Fits |
| --------------------------------------------------------- | --------------------------- | ---- |
| One worker for both kinds of messages, with its sidecar   | 2 × 192 + 128 = 512 MiB     | Yes  |
| Two workers, one for each kind, each with its own sidecar | 2 × 192 + 2 × 128 = 640 MiB | No   |

A rollout of the service needs 192 MiB more for a short time.

To turn it on:

1. The platform needs Kafka, the tenant entry `kafka: true`, the topics of `deploy/kafka/topics.yaml`, a login for `core-service` and the ConfigMap `kafka-ca` in the namespace.
2. The login needs: write to all five topics, read from all five (the dead letters only for [a replay](operational.md#coreservicedeadletters)), and the consumer groups `core-service.*`.
3. Seal `KAFKA_SASL_PASSWORD`, add its name to `credentials.keys`, and set `kafka.enabled` and `kafka.bootstrapServers` in the values file of the environment.

### Events

An event is one JSON object in the envelope of the platform, `contracts/event-envelope/v1.schema.json` of bootstrap-infrastructure:

```json
{
  "id": "019b5f0e-7c1a-7d3e-9f4a-5b6c7d8e9f00",
  "type": "customer.created",
  "occurredAt": "2026-12-27T10:15:30Z",
  "data": { "customer_id": "01JKX8XGHV0000000000000000" },
  "tenantId": "01JKX8XGHV0000000000000000",
  "actorId": "018f3f0c-1b2d-7c3e-8f4a-5b6c7d8e9f00"
}
```

- `actorId` is the user of the access token. It is missing when nobody is logged in, or when the token does not name a UUID.
- `userId` of the contract, the user whom an event is about, is not set. Nobody has decided yet who is told about a customer (issue 397).
- `data` holds ids and the values of types and statuses, never an email address.

`EventEnvelopeContractTest` checks every event against a copy of the contract.

## Workflow callers

| File                               | What it calls                                                                                     | When it runs                                                                              |
| ---------------------------------- | ------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| `.github/workflows/publish.yml`    | `service-publish.yml` of bootstrap-infrastructure v0.53.0, then a start of the published digest   | On `main`, only with the repository variable `CORE_SERVICE_PUBLISH_ENABLED` set to `true` |
| `.github/workflows/service-ci.yml` | `service-ci.yml` of the same release: only the release App may change `deploy/chart/release.yaml` | On pull requests, with the same variable                                                  |

`publish.yml` needs the environment `publish`, limited to `main`, with the secrets `COSIGN_PRIVATE_KEY` and `COSIGN_PASSWORD`. Its first job stops while `values-test.yaml` holds a placeholder. It does not wait for the other checks of `main`, like the caller of the website.

## Differences from the texts of the epic

- **Two database logins instead of one.** The plans name one login, `core`, for the service and the migration Job. With `core-service` and `core-db-migrate`, a break-in into the service cannot change the schema.
- **No blue-green deploy with a verify Job in test.** The platform refuses a Job of the Rollouts controller. Both environments use the canary, and the gate runs after the sync.
- **The gate uses k6 only.** The Schemathesis image is not admitted. Schemathesis stays in the pull requests.
- **The gate cannot roll back.** It runs when the new version already serves all requests; a red gate marks the sync as failed. See [the runbook](operational.md#red-gate).
- **No autoscaler.** A third replica exceeds the 0.50 GB that the epic gives this service.
- **No alerts for failed Jobs or a stopped rollout.** The platform does not export these metrics.
- **The sweep of the cache is no CronJob.** The platform refuses a CronJob of a service, so the message worker runs it.
- **The worker replaces its pod instead of rolling.** A second pod does not fit into the quota of test. Messages wait in Kafka for that time.
- **An own transport instead of a shared package.** The epic wants one package for all PHP services. No such package exists.
- **One topic for events.** The epic names `core.customers.v1` and `core.customer-reference.v1`. With one topic, `core.events.v1`, one retry topic and one topic of dead letters are enough. No other service reads it.
- **Tenant and actor are extra members of the envelope.** The contract of the platform does not name them. It allows members that it does not know.
- **Cache refreshes have no envelope.** They are commands of this service to itself on a topic of their own, not events.
- **No claim for cache refreshes.** A refresh that arrives twice fills the same entry twice, which does no harm.
- **No `make worker-smoke`.** The tests with Kafka run in CI. The worker in the production image was tested by hand.

## Order of the first deploy

1. Create the tenant, the database and the Valkey user in the test cluster.
2. Seal the four values for test, add the public key of user-service, and commit both.
3. Create the environment `publish` with its two secrets, then set `CORE_SERVICE_PUBLISH_ENABLED` to `true`.
4. Merge to `main`. The release App opens a pull request with the digest; merge it, and Argo CD deploys to test.
5. Check the migration Job, the gate and the alerts in test.
6. Close the issues of the blockers, then run `make security-blockers-guard`. It must pass before production gets a route.
7. Repeat steps 1 and 2 for production, and promote.
