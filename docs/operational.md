# Operational Security

This document outlines the operational security practices adopted by our team to ensure the integrity and confidentiality of the data managed by the Core Service. Our commitment to security involves a comprehensive approach, addressing potential vulnerabilities and protecting our customer's information.

## Security Practices

### Sensitive Data Handling

#### Customer Data

Customer data in the Core Service is handled with care to ensure privacy and security. All customer information (initials, email, phone, lead source) is validated and stored securely in PostgreSQL.

Data validation is performed using the [Symfony Validator Component](https://symfony.com/doc/current/validation.html), which ensures that all input data meets the required criteria before being processed.

You can find our validation configuration in the `src/Core/Customer/Application/DTO/` directory.

#### ULID Identifiers

The Core Service uses ULIDs (Universally Unique Lexicographically Sortable Identifiers) for entity identification. ULIDs are:

- **Non-Sequential:** ULIDs are designed to be non-sequential while maintaining sortability, making it harder to predict or enumerate resource identifiers.
- **Timestamp Component:** The timestamp component of ULIDs helps with database indexing and sorting without exposing sequential IDs.

You can find our ULID factory implementation in the `src/Shared/Domain/Factory/` directory.

#### Database Security

PostgreSQL is configured with proper authentication and access controls:

- **Authentication:** All database connections require authentication.
- **Environment Variables:** Database credentials are stored in environment variables and never committed to version control.
- **Connection Encryption:** Supports encrypted connections for production environments.

You can find our database configuration in the `config/packages/doctrine.yaml` file.

### Data Validation

#### Input Validation

All API inputs are validated at multiple levels:

- **API Level:** API Platform validates incoming requests against OpenAPI schemas.
- **Application Level:** Symfony Validator constraints on DTOs.
- **Domain Level:** Value objects with validation in constructors.

#### Custom Validators

The service includes custom validators:

- **UniqueEmail:** Ensures email uniqueness across customers.
- **Initials:** Validates customer initials format.
- **MutationInputValidator:** Validates GraphQL mutation inputs.

### Health Monitoring

| Address        | Port | Answers                                                               | Used by                    |
| -------------- | ---- | --------------------------------------------------------------------- | -------------------------- |
| `/ping`        | 8080 | 200 without PHP or the database, with the release in `X-Build-Digest` | Startup and liveness probe |
| `/api/health`  | 8080 | 204, or 500 when the database fails                                   | Readiness probe            |
| `/metrics`     | 9090 | Requests, latency, PHP threads                                        | Prometheus                 |
| `/metrics/app` | 9090 | Business metrics and `messaging_broker_up`                            | Prometheus                 |

An outage of the cache or of the message broker does not make the service unhealthy: it is logged and measured. Port 9090 is not published, and `/metrics` does not exist on port 8080.

The counters live in the memory of a pod and start again at zero after a restart. Read them with `rate()` or `increase()`, as the alerts do.

## Runbooks

The commands are for production, namespace `core-service`. In the test cluster it is `core-service-test`. They need `kubectl` with the plugin `argo rollouts`. Changes go through Git: Argo CD reverts a manual change of an object.

First look, for every alert:

```bash
kubectl -n core-service get pods,rollout
```

```bash
kubectl -n core-service logs -l app.kubernetes.io/name=core-service --tail=100 --prefix
```

### Promote

The workflow `promote.yml` of bootstrap-infrastructure promotes a release and watches it; its rules are in `docs/service-release.md` there. It does not know core-service yet ([platform.md](platform.md#tenant)).

1. Run `make security-blockers-guard` and `make chart-readiness CHART_ENV=prod`. Both must pass. The promotion does not run them by itself: keep a `hold-prod` issue open until they do.
2. Check that the gate in test is green for the same digest.
3. The owner starts **Promote**.
4. Watch the canary, which measures the new pods at 25 and at 50 percent: `kubectl -n core-service argo rollouts get rollout core-service --watch`.
5. Check that `X-Build-Digest` of `/ping` is the promoted digest.

### Hold production

Open an issue with the label `hold-prod` in this repository. No promotion starts while it is open, and only the owner lifts it. A rollback stays possible.

A canary that already runs goes on. To stop it, do a [rollback](#rollback).

### Rollback

1. A maintainer starts the workflow **Service rollback** of bootstrap-infrastructure on `main`. It puts the earlier release on the branch `deploy/prod`.
2. During a canary the old version already serves the other pods, and gets all requests within minutes. After a finished canary the old version runs all canary steps first.
3. A version that was rolled back is never promoted again, but a newer one is. Open a `hold-prod` issue first if that is not wanted.
4. A rollback changes no data. Before a release with a database migration is rolled back, check that the old version can read the new schema.

Test has no rollback: correct the error on `main`.

### Red gate

The Job `core-service-gate` failed after a sync. **The new version already serves all requests.**

1. Read the cause: `kubectl -n core-service logs job/core-service-gate`.
2. `the service runs …, expected …`: the rollout did not finish or was aborted. Look at its analysis: `kubectl -n core-service get analysisrun`.
3. A failed check names the endpoint. If users are affected, do a [rollback](#rollback).
4. `… needs a token` failed: the answer without a token was not 401. Send such a request by hand. If it returns data, treat it as an incident and do a [rollback](#rollback) at once. A 500 on every path except the health check means that `JWT_PUBLIC_KEYSET` is missing or no valid JSON; the service then refuses everybody.
5. Only the limit for the p95 latency failed: compare with `CoreServiceLatencyHigh`, and sync again when the load is normal.

### Out of sync

Argo CD shows `OutOfSync`. See the difference with `argocd app diff`. A manual change is reverted by a sync. If the sync itself fails, its message names the refused object: admission, quota (`kubectl -n core-service describe resourcequota`) or a `SealedSecret` that was sealed for another cluster or namespace.

### Every request gets 401

No alert reports this, because 401 is not an error of the service. The gate cannot see it either: it has no token.

1. `kubectl -n core-service get configmap -o yaml` shows `JWT_ISSUER`, `JWT_AUDIENCE` and `JWT_PUBLIC_KEYSET`. An empty key set refuses everybody.
2. user-service signs with a new key: add its public half to `JWT_PUBLIC_KEYSET` in the values file and keep the old one. The pods restart by themselves.
3. The gateway does not pass the token on: its upstream needs `forwardCredentials: true` ([platform.md](platform.md#who-may-call-the-service)).
4. The log says why a token was refused, and never holds the token: `An error occurred while decoding and validating the token` with the reason in `context.error`, or `The token was refused` with the reason in `context.reason`, for example a token without roles. An expired token gives the same line, so single lines are normal.
5. The clocks of the nodes differ: the service accepts no token from the future.

### Failed migration

The Job `core-service-migrate` failed, and the sync stopped before the Rollout changed. The old version keeps serving.

1. Read the cause: `kubectl -n core-service logs job/core-service-migrate`.
2. `CreateContainerConfigError`: the Secret `core-db-migrate` is missing, so its `SealedSecret` was not opened.
3. No connection: check that the URL names the primary and that the database accepts connections.
4. A failed statement: its migration was rolled back, the earlier ones stay. Correct it with a new release. Never edit a migration that has succeeded anywhere.
5. A failed `CREATE INDEX CONCURRENTLY` leaves an invalid index behind. Drop it before the next sync.

### CoreServiceDown

No pod answers its metrics scrape for 5 minutes.

1. Pods `Pending`: the quota or the node has no room. `kubectl -n core-service describe pod <pod>`.
2. `CreateContainerConfigError`: the Secret `core-service` is missing, so the `SealedSecret` was not opened.
3. `CrashLoopBackOff`: read the log with `--previous`.
4. The pods are ready: the scrape is broken, not the service. Check the ServiceMonitor and the network policy for port 9090.

### CoreServiceErrorRatioHigh

More than 1 percent of the requests end in a 5xx.

1. Find the error in the logs. Lines of a request that came with a `traceparent` header share its `trace_id`. The access log and requests without that header have none.
2. After a new release: do a [rollback](#rollback).
3. `/api/health` answers 500: the database is not reachable. Check the pooler and the cluster in the namespace of the databases. The pods are not restarted by this. They recover without help when the database closed the connections: a connection attempt fails after 3 seconds, and a worker drops a dead connection after one failed request. When a node vanished without closing them, a worker can wait for many minutes. Restart the Rollout if pods stay unready after the database is back.

### CoreServiceLatencyHigh

The p95 is above 1 second for 10 minutes.

1. Check the database first: slow queries and the number of connections.
2. `frankenphp_busy_threads` equal to `frankenphp_total_threads`: all PHP threads are busy, requests wait.
3. Check [Valkey](#valkey-outage): without a cache every read goes to the database.

### CoreServiceRestarts

More than two restarts in 15 minutes. `kubectl -n core-service describe pod <pod>` shows the reason of the last end. `OOMKilled`: the pod needed more than 384 MiB; lower `FRANKENPHP_LOOP_MAX`, so that PHP workers restart earlier, and look for a leak with `make memory-tests`.

### CoreServiceBrokerDown

The service cannot open a connection to `MESSAGE_BROKER_ADDRESS`. Requests still succeed, but events are not sent. In the cluster this address is empty until Kafka is there, so the alert cannot fire before that. Check the broker and the egress label of the pods.

### CoreServiceDeadLetters

A message failed all its retries. It is kept, and nothing else waits for it. This alert needs the metrics of a worker, so it cannot fire before S15.3 ([platform.md](platform.md#messages)).

1. Find the cause in the logs: search for the event id.
2. Correct the cause and deploy it.
3. Send the messages again, from a pod with the same version: `php bin/console messenger:failed:retry --transport=dead-domain-events`.

### CoreServiceEventFailures

An event was not sent, or its handler failed. The request of the user succeeded. In the cluster events are handled inside the request until Kafka is there, so **this event is lost**: find its name and id in the logs and repeat its effect by hand. For a cache event nothing is needed; the entry ends with its lifetime.

### Valkey outage

No alert and no failed request: the service reads from the database and logs a warning. Expect a higher latency. An outage costs each cache call up to 0.5 seconds for the connection. Changes that happen during the outage cannot remove old entries, so an entry can be old for up to its lifetime, 30 minutes at most, after Valkey is back.

### Database Capacity

Watch the metrics of the [scale-out path](performance.md#scale-out-path) and take the next step only when its trigger is met. When a trigger is met:

1. Look for a slow query first: `pg_stat_statements` shows the statements with the highest total time.
2. Check that the query uses an index of its tenant (`EXPLAIN (ANALYZE, BUFFERS)`).
3. If the load itself has grown, record the metric in an issue and plan the step.

Learn more about [Security Documentation](security.md).
