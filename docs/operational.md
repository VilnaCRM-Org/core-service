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

## Required Checks

The ruleset of `main` requires these 13 checks: `Static checks`, `symfony-checks`, `PHPUnit`, `Behat`, `Schemathesis`, `openapi-diff`, `Openapi-diff` (GraphQL), `lint`, `K6` and `Run K6 Smoke Shard (0)` to `(3)`.

Every other check runs only for some pull requests or is information, so do not require it: GitHub would wait for it without end. Whoever renames a job of the list changes the ruleset at the same time.

The platform adds the statuses `deploy/ci`, `deploy/test-e2e` and `deploy/verify` when it can deploy the service. Require them then.

## Runbooks

The commands are for production, namespace `core-service`. In the test cluster it is `core-service-test`. They need `kubectl` with the plugin `argo rollouts`. Changes go through Git: Argo CD reverts a manual change of an object.

First look, for every alert:

```bash
kubectl -n core-service get pods,rollout
```

```bash
kubectl -n core-service logs -l app.kubernetes.io/name=core-service --tail=100 --prefix
```

The message worker, which exists only with `kafka.enabled`, has the label `app.kubernetes.io/name=core-service-worker`.

### Error Codes

A log line with the level `warn` or `error` has a stable `error_code`. Search for the code, not for the message. Every answer of the API has the header `X-Request-Id`, and the lines of that request, also the one of the access log, have the same `request_id`. So a user who reports an error needs to send only this id.

| Code                          | Meaning                                                                            | What to do                                                             |
| ----------------------------- | ---------------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
| `access_token_refused`        | A token is malformed or names no roles. The client got a 401                       | [Every request gets 401](#every-request-gets-401) when it is every one |
| `broker_unreachable`          | The health check does not reach Kafka                                              | [CoreServiceBrokerDown](#coreservicebrokerdown)                        |
| `cache_dedupe_unavailable`    | The mark against a double refresh was not written, so a refresh can run twice      | [Valkey outage](#valkey-outage)                                        |
| `cache_invalidation_failed`   | An old customer can stay in the cache until its lifetime ends                      | [Valkey outage](#valkey-outage)                                        |
| `cache_invalidation_refused`  | The same, but Valkey answered and refused                                          | [Valkey outage](#valkey-outage)                                        |
| `cache_refresh_failed`        | An entry was not filled. The next read fills it                                    | Nothing for a single one                                               |
| `cache_refresh_not_scheduled` | The message for a refresh was not sent                                             | [CoreServiceBrokerDown](#coreservicebrokerdown)                        |
| `cache_unavailable`           | A read went to the database, because the cache failed                              | [Valkey outage](#valkey-outage)                                        |
| `customer_lookup_failed`      | The customer was not found before its deletion, so its cache entry can stay        | Check the database                                                     |
| `event_not_dispatched`        | An event was not sent to the topic and is lost                                     | [CoreServiceEventFailures](#coreserviceeventfailures)                  |
| `event_subscriber_failed`     | A subscriber failed. The worker tries the message again                            | [CoreServiceEventFailures](#coreserviceeventfailures)                  |
| `flag_relay_unavailable`      | The relay gave no answer, so the flag is off                                       | [Feature flags](feature-flags.md)                                      |
| `framework`                   | A message of Symfony or of a library, also for a token that Symfony refuses itself | Look at `context.exception`                                            |
| `kafka_client`                | The Kafka client reports a problem with a connection                               | [CoreServiceBrokerDown](#coreservicebrokerdown)                        |
| `message_undecodable`         | A message was moved to the dead letters unread                                     | [CoreServiceDeadLetters](#coreservicedeadletters)                      |
| `metric_failed`               | A metric was not counted. The request itself is fine                               | Nothing for a single one                                               |

`make logging-guard` refuses a code that is not in this table.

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

### Exposure in steps

The callers decide who reaches core-service (story S15.8): a flag in crm, website and the QA tools selects the users. The gateway has no flags. **This was never run.** It needs a deployed service and the flag platform.

Before the first step:

1. `make security-blockers-guard` passes, which needs the closed issues of the five blockers. While it fails, core-service gets no route in production.
2. The gate in production is green for the running digest, and no alert is firing.
3. The flag exists in the repository of each caller with the default **off**, and its guardrails read the metrics of core-service: share of 5xx above 1 percent, p95 above 1 second.
4. A QA user can sign in through the gateway and read a customer.

| Step | Users          | Stay at least | Go on when                                                                          |
| ---- | -------------- | ------------- | ----------------------------------------------------------------------------------- |
| 0    | Nobody         | One day       | Only the probes and the gate make requests: the promotion is dark                   |
| 1    | The QA group   | One day       | The QA checks pass, and a user outside the group does not reach the service         |
| 2    | 1 percent      | One day       | Share of 5xx below 1 percent, p95 below 1 second, no dead letters                   |
| 3    | 5 percent      | Two days      | The same. **Stop here** until the owner has signed the availability record (S36.44) |
| 4    | 25, 50 percent | One day each  | The same, and none of the [scale-out triggers](performance.md#scale-out-path) fires |
| 5    | 100 percent    |               | After one quiet week, remove the flag from the callers                              |

The times are a proposal. Each step is one pull request that changes the flag, and only the owner merges it. `flags-lint` of the flag platform must refuse a step above 5 percent without the signed record; that check does not exist yet.

To go back, set the flag to 0. It changes no data. How fast it works was never measured; the flag platform should need no more than a minute. Then do a [rollback](#rollback) if the release is the cause. The last resort is to remove the route from the gateway.

### Red gate

The Job `core-service-gate-<hash>` failed after a sync. **The new version already serves all requests.**

1. Read the cause: `kubectl -n core-service logs -l app.kubernetes.io/name=core-service-gate`.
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

The Job `core-service-migrate-<hash>` failed, and the sync stopped before the Rollout changed. The old version keeps serving.

1. Read the cause: `kubectl -n core-service logs -l app.kubernetes.io/name=core-service-migrate --all-containers`. The container `migrate` runs the migrations, and `grant` gives the login of the service its rights.
2. `CreateContainerConfigError`: the Secret `core-db-migrate` is missing, so its `SealedSecret` was not opened.
3. No connection: the error names the reason. `certificate verify failed`: the ConfigMap `databases-ca` does not belong to this database. `password authentication failed`: the two sealed copies of the password come from different runs of [`seal_values.py`](platform.md#credentials). Otherwise check `migration.host` in the values and that the database accepts connections.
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

1. Find the error in the logs: filter by `level=error` and count the lines of each `error_code`. The [table](#error-codes) explains the codes. All lines of one request share its `request_id`.
2. After a new release: do a [rollback](#rollback).
3. `/api/health` answers 500: the database is not reachable. Check the cluster `pg` in the namespace of the databases, to which the service connects directly. The pods are not restarted by this. They recover without help when the database closed the connections: a connection attempt fails after 3 seconds, and a worker drops a dead connection after one failed request. When a node vanished without closing them, a worker can wait for many minutes. Restart the Rollout if pods stay unready after the database is back.

### CoreServiceLatencyHigh

The p95 is above 1 second for 10 minutes.

1. Check the database first: slow queries and the number of connections.
2. `frankenphp_busy_threads` equal to `frankenphp_total_threads`: all PHP threads are busy, requests wait.
3. Check [Valkey](#valkey-outage): without a cache every read goes to the database.

### CoreServiceRestarts

More than two restarts in 15 minutes. `kubectl -n core-service describe pod <pod>` shows the reason of the last end. `OOMKilled`: the pod needed more than 384 MiB; lower `FRANKENPHP_LOOP_MAX`, so that PHP workers restart earlier, and look for a leak with `make memory-tests`.

### CoreServiceBrokerDown

The service cannot open a connection to `MESSAGE_BROKER_ADDRESS`. Requests still succeed, but events are not sent. In the cluster this address is empty until Kafka is there, so the alert cannot fire before that.

Check the brokers, the egress label `vilna.io/egress-kafka` of the pods and the login: the lines with the code `kafka_client` name the reason in `context.detail`. Events of requests during the outage are lost, see [CoreServiceEventFailures](#coreserviceeventfailures). Messages that already are in Kafka wait there.

### CoreServiceDeadLetters

An event failed all its attempts, or could not be read at all. It stays in `core.events.v1.dlq` for at least 14 days, and nothing else waits for it. The alert needs the worker, so it cannot fire without `kafka.enabled`.

1. Find the cause in the logs: search for the event id.
2. Correct the cause and deploy it.
3. Handle the messages again, in the pod of the worker:

   ```bash
   kubectl -n core-service exec -it deploy/core-service-worker -c worker -- \
     env WORKER_METRICS_FILE= php bin/console messenger:consume dead-domain-events --time-limit=60 -vv
   ```

   The empty variable keeps the metrics of the worker as they are. Repeat the command while it still handles messages. An event that fails again starts all its attempts again. A message that still cannot be read goes back to the end of the topic, so the log shows it about once a second; correct the service first. Do not use `messenger:failed:retry`: it cannot list the messages of Kafka.

### CoreServiceEventFailures

An event was not sent, or its handler failed. The request of the user succeeded. **Such an event is lost** when it was not sent, or when there is no Kafka and its handler failed inside the request: find its name and id in the logs and repeat its effect by hand. With Kafka, an event whose handler failed is tried six more times: at once, and then five times with a delay. For a cache event nothing is needed; the entry ends with its lifetime.

### CoreServiceWorkerDown

Nothing serves the metrics of the worker for 5 minutes. The requests of users are not affected; messages wait in Kafka.

1. `kubectl -n core-service get pods -l app.kubernetes.io/name=core-service-worker`. Two containers must be ready.
2. Only `metrics` is not ready: the worker still works, but nobody sees it. Read the log of that container.
3. `worker` restarts: read its log with `--previous`. A restart once an hour is normal, because the worker ends itself after 3600 seconds. The liveness probe ends a worker about 3 minutes after it wrote its metrics for the last time.
4. The log shows `Kafka did not take the message` before each restart: the worker could not move a failed message to its next topic, so it reads the same message again. No message is lost. Check that the retry and dead-letter topics exist and that the login may write to them. `Message size too large` has the same effect: the message is above 1 MB.

### CoreServiceConsumerLag

More than 1000 messages of one topic wait for 10 minutes. One worker handles about 400 cache refreshes per second, so this is not a normal load.

1. `core.cache-refresh.v1`: harmless. The next read fills the cache too.
2. A topic with `.retry`: its messages wait for their delay. Find the failing handler in the logs.
3. `core.events.v1`: look for a slow or failing handler, and check the database. While its messages wait, the worker reads nothing else: retries, cache refreshes and the sweep wait too. After 5 minutes Kafka takes the other topics from the worker, and gives them back after the backlog.
4. The worker is healthy and only too slow: raise `kafka.worker.replicas` in the values file to at most 3, the number of partitions. The quota of test has no room for a second pod.

### CoreServiceSweepStopped

The sweep `app:cache:reconcile` has not finished for about 30 minutes. The worker runs it every 5 minutes. It removes the cache entries of customers that changed in the last 15 minutes, and those of all types and statuses, in case a write could not do it.

1. The log of the worker names the error. If the cache does not answer, see [Valkey](#valkey-outage).
2. After a long backlog the sweep waits for the messages before it. See [CoreServiceConsumerLag](#coreserviceconsumerlag).
3. Run it by hand in a pod: `php bin/console app:cache:reconcile`. A gap longer than 15 minutes is not repaired by later sweeps; those entries end with their lifetime, 30 minutes at most.

### CoreServiceScaleOutStandby

For information. The database cluster has fewer than two running instances, or none, or its standby is more than 5 seconds behind for 15 minutes. This is step 1 of the [scale-out path](performance.md#scale-out-path). In test one instance is intended, so leave `observability.scaleOut` off there.

### CoreServiceScaleOutReadReplica

For information. One instance, normally the primary, used more than 60 percent of its CPU on average for a week. The rule needs six days of measurements. Read `pg_stat_statements` before you take step 2 of the [scale-out path](performance.md#scale-out-path): it helps only if most of the time is spent on reads.

### CoreServiceScaleOutInstance

For information. The CPU of one instance was above 70 percent for a week, the cache of the database finds less than 99 percent of the blocks, or its volume is 70 percent full. This is step 3 of the [scale-out path](performance.md#scale-out-path). A full volume cannot wait: enlarge it at once.

### Valkey outage

No failed request and no alert of its own: the service reads from the database and logs a warning. Expect a higher latency. After a longer outage [CoreServiceSweepStopped](#coreservicesweepstopped) can fire, and `CoreServiceLatencyHigh` when the server does not answer. A server that refuses connections costs almost nothing. One that does not answer costs each cache call up to 1 second for the connection or 1 second for the answer, and a process can wait 5 seconds when it first loses the connection. Changes that happen during the outage cannot remove old entries, so an entry can be old for up to its lifetime, 30 minutes at most, after Valkey is back. With the message worker, its next sweep removes the entries of customers that changed in the last 15 minutes. Entries of deleted customers stay until their lifetime ends.

No restart is needed: each process connects again with a later request or message. While the server is away, every cache call tries to connect.

### Database Capacity

Watch the metrics of the [scale-out path](performance.md#scale-out-path) and take the next step only when its trigger is met. When a trigger is met:

1. Look for a slow query first: `pg_stat_statements` shows the statements with the highest total time.
2. Check that the query uses an index of its tenant (`EXPLAIN (ANALYZE, BUFFERS)`).
3. If the load itself has grown, record the metric in an issue and plan the step.

Learn more about [Security Documentation](security.md).
