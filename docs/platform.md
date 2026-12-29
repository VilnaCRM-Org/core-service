# Core Service on the VilnaCRM platform

What the k3s platform of `VilnaCRM-Org/bootstrap-infrastructure` accepts, how `deploy/chart/` meets it, and what must exist before the first deploy (epic E15, [issue 401](https://github.com/VilnaCRM-Org/core-service/issues/401)). The comparison is with bootstrap-infrastructure at commit `6f98b78257dcdfcb7ad6a30b4d2ce6a0e67753f2` and the library chart `vilna-service` 0.14.0.

**The chart waits for the platform and the owner.** Everything that this repository can do for the first deploy to test is done; the [order of the first deploy](#order-of-the-first-deploy) says who does the rest.

## Stories of epic E15

| Story                             | State                                                                                                                                                                                                                                                                                                                                                                                                                    |
| --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| S15.1 Security blockers           | List and guard are done, and all five fixes ([security-blockers.md](security-blockers.md))                                                                                                                                                                                                                                                                                                                               |
| S15.2 Mercure, plain HTTP, image  | Done                                                                                                                                                                                                                                                                                                                                                                                                                     |
| S15.3 Kafka, UUID v7, worker      | Done except for the [shared package and the topic names](#differences-from-the-texts-of-the-epic), so issue 396 stays open. Events use the [envelope of the platform](#events). Tests with Kafka prove one effect for two deliveries. Off in the cluster, see [Messages](#messages)                                                                                                                                      |
| S15.4 Metrics and probes          | Done, with the [audit log](security.md#audit-log), [safe logging](security.md#safe-logging), the metrics of the worker and the ban of SQS outside the load-test harness                                                                                                                                                                                                                                                  |
| S15.5 Valkey and flags            | Valkey is done ([advanced-configuration.md](advanced-configuration.md#valkey)). Flags are ready and off ([feature-flags.md](feature-flags.md)), because the platform has no running relay                                                                                                                                                                                                                                |
| S15.6 Chart, values, Tilt, routes | Done and checked by rendering, not in a cluster. `deploy/Tiltfile` was never run. It has the [migration Job](#database-migrations) and the message worker; the platform creates the topics                                                                                                                                                                                                                               |
| S15.7 Import of live data         | Not needed: the owner decided on 2026-12-12 that there is no production data and every database starts empty (ADR-47 of bootstrap-infrastructure)                                                                                                                                                                                                                                                                        |
| S15.8 Exposure in steps           | Waiting. The [runbook](operational.md#exposure-in-steps) is prepared. It needs a deployed service, the flag platform, closed issues of the blockers, and the token of a test user                                                                                                                                                                                                                                        |
| S15.9 Gate and runbooks           | Gate, alerts, [runbooks](operational.md#runbooks) and a dashboard are done and tested without a cluster. The dashboard is off (`observability.dashboards.enabled`), because the platform cannot load one yet. It has the format of Grafana; the plan names Perses, so it must be converted. Missing: `deployed-verify.yml` with the status `deploy/verify` (S37.3), which does not exist in bootstrap-infrastructure yet |
| S15.10 Release gate               | Done: [`make ci-release`](testing.md#ci-lanes-and-their-release-equivalents), the comparison with the workflows, the pins and `.templatesyncignore`. **Open:** the publish does not run the gate first. The publish workflow of the organisation has no input for it yet (story S36.1 of bootstrap-infrastructure); add `quality_target: make ci-release` to `publish.yml` then                                          |
| S15.11 Guards of the chart        | Done except for the install in a k3d cluster (T15.11.2), which waits for the k3d harness of bootstrap-infrastructure. So no pull request proves yet that the migration Job runs in a cluster                                                                                                                                                                                                                             |

## Stories of epics E32 and E34

| Story                                        | State                                                                                                                                                                                                                                                           |
| -------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| S32.1 to S32.4 PostgreSQL instead of MongoDB | Done. The `value` of types and statuses is unique, see [Constraints](database.md#constraints)                                                                                                                                                                   |
| S32.5, S32.6 Import of live data             | Not needed, see S15.7 and the [decisions of the owner](security-blockers.md#decisions-of-the-owner)                                                                                                                                                             |
| S34.1 Shard-ready rules                      | Done, `make shard-rules`                                                                                                                                                                                                                                        |
| S34.2 Tenant context and filter              | Done with one default tenant. Open: which claim or header names the tenant (OQ-1). Until then `CORE_TENANCY_MODE=multi` answers `401`                                                                                                                           |
| S34.3 Citus guard                            | Done on PostgreSQL 18, because Citus does not support 19 yet                                                                                                                                                                                                    |
| S34.4 Scale-out path                         | Done: the [document](performance.md#scale-out-path) and alerts for information for steps 1 to 3 (`observability.scaleOut.enabled`). They are off, because the platform does not have the metrics of the database cluster yet. Steps 4 and 5 stay a manual check |

## What the platform accepts and what the chart does

| Subject             | Platform                                                                                   | Chart                                                                                                                                                                                                                                                                                                                                                              |
| ------------------- | ------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Library chart       | A service builds on `vilna-service` from GHCR                                              | `vilna-service.digest` pins the archive; `make chart-library` downloads and compares it                                                                                                                                                                                                                                                                            |
| Image               | Only `ghcr.io/vilnacrm-org/<service>` by digest                                            | Argo CD sets the digest from `deploy/chart/release.yaml`. The zero digest of the values files only renders                                                                                                                                                                                                                                                         |
| Names               | Release `core-service`, namespaces `core-service-test` and `core-service`                  | The same                                                                                                                                                                                                                                                                                                                                                           |
| Canary              | Argo Rollouts; the only Job of the Rollouts controller that it admits registers the routes | Queries on the metrics of the new pods: scraped, share of 5xx, p95 latency, restarts. No data counts as a failure. The Job for the [routes](#routes) is ready and off                                                                                                                                                                                              |
| Network policies    | Owned by the tenancy, chosen by labels `vilna.io/egress-<class>`                           | The pods carry `databases` and `valkey`, and with Kafka also `kafka`. The chart has no NetworkPolicy, because the platform refuses one                                                                                                                                                                                                                             |
| Quota, size `small` | test: 500m CPU, 512Mi requested, 1Gi limit, 10 pods; prod: 1 CPU, 1Gi, 2Gi, 20 pods        | Peak during a rollout: test 200m, 384Mi, 768Mi, 2 pods; prod 300m, 576Mi, 1152Mi, 3 pods. With the Job for the routes: test 250m, 448Mi, 896Mi, 3 pods; prod 350m, 640Mi, 1280Mi, 4 pods. With Kafka: test 260m, 512Mi, 1024Mi, 3 pods, which is all the memory there is; prod 360m, 704Mi, 1408Mi, 4 pods. **Kafka and the routes together do not fit into test** |
| Metrics             | Scrape of allowed ports, without following a redirect                                      | One ServiceMonitor, port 9090, paths `/metrics` and `/metrics/app`. With Kafka a second one for the worker, port 9464                                                                                                                                                                                                                                              |
| Logs                | One JSON object per line with the fields of the platform                                   | [Safe logging](security.md#safe-logging)                                                                                                                                                                                                                                                                                                                           |
| Admission           | Offline checker `platform_chart_admission.py`                                              | No finding                                                                                                                                                                                                                                                                                                                                                         |
| Limits              | Every container needs a limit for CPU and memory                                           | Both on every container, also in the Jobs. The schema of the values refuses one without them                                                                                                                                                                                                                                                                       |
| Hook Jobs           | A Job cannot be changed, so a fixed name breaks the next sync                              | The names of the migration and the gate end in a hash of the release. Argo CD removes a Job when it succeeded or before the next one, Kubernetes after a day                                                                                                                                                                                                       |

`make chart-test` repeats the comparison: it renders both environments as Argo CD does, checks the schemas, runs the checker of the pinned commit and adds up the quota.

It also refuses what the chart must never have: a kind of object that it does not need (one that keeps data or reaches beyond its namespace, for example), a volume that keeps data, a wildcard or access to Secrets in a Role, and a workload without the labels `vilna.io/owner`, `vilna.io/cost-center` and `app.kubernetes.io/part-of`. The owner `platform` is a name of the register of owners in bootstrap-infrastructure. The platform proposes to drop the cost center; until the owner decides, it names this service.

`make chart-render ENV=test` writes the manifests of an environment to `build/chart-render`. Two renders of one commit are identical.

**The canary is weaker than a test of the endpoints.** While nobody calls the service, only the probes make requests. The canary then proves that the new pods start, reach the database and answer the health check. The gate Job after the sync checks the health, the release and that a request without a token is refused. It has no token, so it reads no data.

## Prerequisites before the first deploy

The add-ons for PostgreSQL and Valkey, the Sealed Secrets and the tenant `core-service` exist in bootstrap-infrastructure. What follows is still missing or must be checked there.

### Tenant

| Item           | Value                                                                                                                                                                     |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tenant entry   | `platform/tenancy/tenants/core-service.yaml`: `egress` with `databases`, `valkey` and `gateway-control`. The last one is only for the [routes](#routes) and missing today |
| Ingress        | From the API gateway and from pods of the same namespace (the gate Job) to port 8080, nothing else                                                                        |
| Scrape port    | 9090, and 9464 of the message worker                                                                                                                                      |
| Egress classes | `databases` and `valkey`; `kafka` with `kafka.enabled`; `gateway-control` with the routes                                                                                 |
| Deploy switch  | `deploy.test: true`, as the last step                                                                                                                                     |
| Observability  | The namespace in `watch`, `watchNamespaces`, `targets` and `platform/rbac/observability.yaml`, and a receiver for alerts                                                  |
| Releases       | A release baseline for `core-service`, and `argo-rollouts-core-service` on                                                                                                |
| Routes         | See [Routes](#routes)                                                                                                                                                     |

### Who may call the service

The gateway and the service both check the access token of user-service ([security.md](security.md#authentication-and-authorization)). This needs:

| Who          | What                                                                                                                                                                                                          |
| ------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| API gateway  | The upstream of core-service with `forwardCredentials: true`. Without it the gateway removes the token, and every request gets 401                                                                            |
| user-service | Nothing: its public signing keys of both clusters are in `vilna-service.config.JWT_PUBLIC_KEYSET`, copied from the values of the gateway. A new key must be added there **before** user-service signs with it |
| user-service | `ROLE_ADMIN` in the token of an administrator. Nobody gets it today                                                                                                                                           |
| Platform     | A test account for the gate, so that it can read data                                                                                                                                                         |

`deploy/routes/core-service.json` still leaves out GraphQL and the writes on types and statuses. Add them when an administrator can get a token.

### Data services

| Item       | Value                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PostgreSQL | `databases.core` of the add-on with two logins. The old owner `core` belongs into `retired`, or it stays a usable login. **`core-db-migrate`** is the `owner`, with `pooled: false` and `direct: 5`; only the migration Job uses it. **`core-service`** is the `runtime.login` with `direct: 20`: it may only read and write rows. Both connect to `pg-rw`, because the add-on refuses a runtime login behind the pooler. A `statement_timeout` for the runtime login, for example 5 s, is a wish: the add-on has no value for it yet |
| Valkey     | An ACL user `core-service`, limited to the keys `cs:*`, whose entry holds the SHA-256 of the password. In production the service asks Sentinel for the primary, with the same user                                                                                                                                                                                                                                                                                                                                                    |
| ConfigMaps | `databases-ca` and `valkey-ca` in the namespace of the service, each with `ca.crt`. Without one the pods do not start                                                                                                                                                                                                                                                                                                                                                                                                                 |

### Credentials

| Secret            | Keys                                                 | Read by                            | Place of the sealed text                                         |
| ----------------- | ---------------------------------------------------- | ---------------------------------- | ---------------------------------------------------------------- |
| `core-service`    | `APP_SECRET`, `DATABASE_PASSWORD`, `VALKEY_PASSWORD` | The service                        | `sealedSecret.encryptedData`, one entry per key                  |
| `core-service`    | `KAFKA_SASL_PASSWORD`, only with `kafka.enabled`     | The service and the message worker | `sealedSecret.encryptedData`, and its name in `credentials.keys` |
| `core-db-migrate` | `DATABASE_PASSWORD`                                  | The migration Job                  | `migration.encryptedPassword`                                    |

Only the passwords are secret. The chart builds each URL from a password and plain values, so everybody can read the hosts, and the schema refuses a host outside the cluster. Every connection uses TLS: the service compares the certificate and the name of the server with the authority in `databases-ca` or `valkey-ca`, and the chart does not render without them when it uses sealed values.

A Secret cannot be read from another namespace, and sealed text opens in one namespace only. So the service has a copy of its own, and the add-ons of the platform have theirs. The owner makes all of them in one run, with the public certificate of Sealed Secrets of that cluster:

```bash
scripts/chart/seal_values.py --env test --cert test-cluster.pem
```

It needs `kubeseal` and `openssl`, compares the certificate with the one that bootstrap-infrastructure names for the cluster, makes the values itself and shows none of them. It prints four lines for `values-test.yaml` of this repository and three for the add-ons `databases` and `valkey` of bootstrap-infrastructure. Commit all seven: with only one half, the logins fail. Valkey reads its users only when it starts, so restart its StatefulSets one after the other after the sync. Without that the service works, but without a cache: the logs hold the code `cache_unavailable`. A second run makes new passwords, so it replaces all seven again.

`make chart-readiness CHART_ENV=test` refuses a placeholder. A changed sealed value of `core-service` restarts the pods.

### Routes

`deploy/routes/core-service.json` holds the routes, and the chart has a copy of it. Nobody registers them today: `vilna-service.routeRegister.enabled` is `false`. When it is on, a Job in the last step of the canary sends them to the control API of the gateway, so a route appears only after the new version has passed the canary.

It needs:

1. The issues of the [security blockers](security-blockers.md) closed. `make security-blockers-guard` checks this.
2. In the gateway: `serviceAccounts.principals.core-service` with the namespace, the host and the origins that `gatewayRoutes` names, and `forwardCredentials: true` for the upstream.
3. In the tenant entry: the egress class `gateway-control`.
4. A **second** release. Argo Rollouts runs no steps for the first version of a service, so the first deploy registers nothing.

## Database migrations

The Job `core-service-migrate-<hash>` runs `doctrine:migrations:migrate` with the new image in each sync, before the Rollout changes. Then it runs `app:database:grant-runtime-rights`: the login of the service may read and write the rows of every table, only read the list of migrations, and never change the schema. If one of the two fails, the sync stops and the old version keeps serving ([runbook](operational.md#failed-migration)).

- It connects to the primary and not to the pooler, because long statements and `CREATE INDEX CONCURRENTLY` do not work in transaction mode (decision C4). Its login has a Secret of its own; the chart refuses to share it with the pods of the service.
- It is a Sync hook in wave -1 and not a PreSync hook, as the epic says. Argo CD creates a `SealedSecret` in the Sync phase, so a PreSync Job of the first deploy would wait for its Secret until it fails. The order that the epic wants is the same.
- The platform has one egress class for the whole namespace of the databases. It cannot yet let only this Job reach the primary, as the architecture asks.

The connections were tested on 2026-12-29 outside a cluster: the production image with the settings that the chart renders for test and for production, against PostgreSQL 19 with TLS and both logins, and Valkey with TLS, the ACL user and, for production, Sentinel. With a wrong authority every connection was refused.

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
- `data` holds ids and the values of types and statuses, never the email address of a customer. An administrator writes those values, and nothing filters them.

`EventEnvelopeContractTest` checks every event against a copy of the contract.

## Workflow callers

| File                                  | What it calls                                                                                                    | When it runs                                                                              |
| ------------------------------------- | ---------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| `.github/workflows/publish.yml`       | `service-publish.yml` of bootstrap-infrastructure v0.83.0, then a start of the published digest                  | On `main`, only with the repository variable `CORE_SERVICE_PUBLISH_ENABLED` set to `true` |
| `.github/workflows/service-ci.yml`    | `service-ci.yml` of the same release: only the release App may change `deploy/chart/release.yaml`                | On pull requests, with the same variable                                                  |
| `.github/workflows/service-diff.yml`  | `service-diff.yml` of the same release: a comment with the change of the manifests of test and prod              | On pull requests that change `deploy/chart`                                               |
| `.github/workflows/service-rules.yml` | `service-rules.yml` of the same release: no SDK of AWS, and no template sync that changes a file of this service | On pull requests                                                                          |

`publish.yml` needs the environment `publish`, limited to `main`, with the secrets `COSIGN_PRIVATE_KEY` and `COSIGN_PASSWORD`. Its first job stops while `values-test.yaml` holds a placeholder. It does not wait for the other checks of `main`, like the caller of the website.

The publish stops before the signature when the image has a critical vulnerability. A reviewed exception goes into `.trivyignore.yaml` ([rules](https://github.com/VilnaCRM-Org/bootstrap-infrastructure/blob/main/docs/service-publish.md)).

`.templatesyncignore` keeps a sync of the template out of `deploy/` and of these four files and `nightly.yml`.

## Differences from the texts of the epic

- **Two database logins instead of one.** The plans name one login, `core`, for the service and the migration Job. With `core-service` and `core-db-migrate`, a break-in into the service cannot change the schema.
- **No blue-green deploy with a verify Job in test.** Of the Jobs of the Rollouts controller, the platform admits only the one for the routes. Both environments use the canary, and the gate runs after the sync.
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
- **The guards of the chart are in `make chart-test`, not in suites of helm-unittest.** They read the whole render of both environments, with and without Kafka; a suite sees one template at a time.
- **No tests of network policies and topics in the chart.** The platform owns both. The chart only chooses its egress classes, and tests check these labels.
- **No `sealed/{test,prod}/README`.** The sealed values are in the values files, and [Credentials](#credentials) says how to make them.

## Order of the first deploy

Test first. The steps in **bold** need the owner.

1. **Run `scripts/chart/seal_values.py --env test --cert <file>`** and commit its four lines here and its three lines in bootstrap-infrastructure ([Credentials](#credentials)).
2. In bootstrap-infrastructure: the two logins, with the old login `core` in `retired`, the user of Valkey and a restart of its StatefulSets, the two ConfigMaps, the release baseline and the observability of the namespace ([Prerequisites](#prerequisites-before-the-first-deploy)).
3. **Create the environment `publish`** with `COSIGN_PRIVATE_KEY` and `COSIGN_PASSWORD`, then set `CORE_SERVICE_PUBLISH_ENABLED` to `true`.
4. Merge to `main`. The release App opens a pull request with the digest; **merge it**.
5. **Set `deploy.test: true`** in the tenant entry. Argo CD deploys to test.
6. Check the migration Job, the gate and the alerts in test.
7. **Close the issues of the blockers**, then turn on the [routes](#routes) with the next release.
8. Repeat all of this for production, and promote.
