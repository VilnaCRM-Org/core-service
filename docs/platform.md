# Core Service on the VilnaCRM platform

What the k3s platform of `VilnaCRM-Org/bootstrap-infrastructure` accepts, how `deploy/chart/` meets it, and what must exist before the first deploy (epic E15, [issue 401](https://github.com/VilnaCRM-Org/core-service/issues/401)). The comparison is with bootstrap-infrastructure at commit `caf8b9e9f6796e8dcf684f681eb6f73360b67bdc` and the library chart `vilna-service` 0.8.0.

**The chart cannot be deployed yet.** The service still stores its data in MongoDB, and the platform offers PostgreSQL only. The move is epic E32.

## Stories of epic E15

| Story                             | State                                                                                                                                                                                                                                                                     |
| --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| S15.1 Security blockers           | List, guard and four of five fixes are done ([security-blockers.md](security-blockers.md)). 343 is open                                                                                                                                                                   |
| S15.2 Mercure, plain HTTP, image  | Done                                                                                                                                                                                                                                                                      |
| S15.3 Kafka, UUID v7, worker      | Only the event ids are UUID v7. The rest is described under [Messages](#messages)                                                                                                                                                                                         |
| S15.4 Metrics and probes          | Partly. Open: the audit log line (the caller is known now, the line is not written); the ban of all SQS references, because the local queue needs them until Kafka; the metrics of the worker, see [Messages](#messages)                                                  |
| S15.5 Valkey and flags            | Valkey is done ([advanced-configuration.md](advanced-configuration.md#valkey)). The flag platform is not part of this work                                                                                                                                                |
| S15.6 Chart, values, Tilt, routes | Done and checked by rendering, not in a cluster. `deploy/Tiltfile` was never run. The migration Job, the worker and the topics follow with E32 and Kafka                                                                                                                  |
| S15.7 Import of live data         | Not needed: the epic calls it superseded, because no live store exists (decision of the owner, 2026-12-12)                                                                                                                                                                |
| S15.8 Exposure in steps           | Not started. It needs a deployed service, a closed blocker 343, and the token of a test user                                                                                                                                                                              |
| S15.9 Gate and runbooks           | Gate, alerts and [runbooks](operational.md#runbooks) are done and tested without a cluster. Missing: a dashboard, which the platform cannot load, and `deployed-verify.yml` with the status `deploy/verify` (S37.3), which does not exist in bootstrap-infrastructure yet |

## What the platform accepts and what the chart does

| Subject             | Platform                                                                            | Chart                                                                                                             |
| ------------------- | ----------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| Library chart       | A service builds on `vilna-service` from GHCR                                       | `vilna-service.digest` pins the archive; `make chart-library` downloads and compares it                           |
| Image               | Only `ghcr.io/vilnacrm-org/<service>` by digest                                     | Argo CD sets the digest from `deploy/chart/release.yaml`. The zero digest of the values files only renders        |
| Names               | Release `core-service`, namespaces `core-service-test` and `core-service`           | The same                                                                                                          |
| Canary              | Argo Rollouts; a Job of the Rollouts controller is refused                          | Queries on the metrics of the new pods: scraped, share of 5xx, p95 latency, restarts. No data counts as a failure |
| Network policies    | Owned by the tenancy, chosen by labels `vilna.io/egress-<class>`                    | The pods carry `databases` and `valkey`. The chart has no NetworkPolicy, because the platform refuses one         |
| Quota, size `small` | test: 500m CPU, 512Mi requested, 1Gi limit, 10 pods; prod: 1 CPU, 1Gi, 2Gi, 20 pods | Peak during a rollout: test 200m, 384Mi, 768Mi, 2 pods; prod 300m, 576Mi, 1152Mi, 3 pods                          |
| Metrics             | Scrape of allowed ports                                                             | One ServiceMonitor, port 9090, paths `/metrics` and `/metrics/app`                                                |
| Admission           | Offline checker `platform_chart_admission.py`                                       | One accepted finding, `AD005` for the `SealedSecret`: the checker does not know this kind yet                     |

`make chart-test` repeats the comparison: it renders both environments as Argo CD does, checks the schemas, runs the checker of the pinned commit and adds up the quota.

**The canary is weaker than a test of the endpoints.** While nobody calls the service, only the probes make requests. The canary then proves that the new pods start, reach the database and answer the health check. The gate Job after the sync checks the health, the release and that a request without a token is refused. It has no token, so it reads no data.

## Prerequisites before the first deploy

Nothing of this section exists today.

### Tenant

| Item            | Value                                                                                                                    |
| --------------- | ------------------------------------------------------------------------------------------------------------------------ |
| Tenant entry    | `platform/tenancy/tenants/core-service.yaml` with `size: small`. `kafka: true` is refused until the Kafka controls exist |
| Ingress         | From the API gateway to port 8080, nothing else                                                                          |
| Scrape port     | 9090                                                                                                                     |
| Egress classes  | `databases` and `valkey`; `kafka` later                                                                                  |
| Deploy switch   | `deploy.test: true`; the platform refuses it today (TN016)                                                               |
| Sealed Secrets  | `core-service-test` and `core-service` in `additionalNamespaces` of the add-on, and their Role and RoleBinding           |
| Offline checker | `SealedSecret` as an admitted kind (`AD005`)                                                                             |
| Observability   | The namespace in `watch`, `watchNamespaces`, `targets` and `platform/rbac/observability.yaml`, and a receiver for alerts |
| Releases        | `release-pr.yml`, `promote.yml` and the release baselines know only `website`                                            |
| Routes          | The gateway must read `deploy/routes/core-service.json`, after blocker 343 is closed                                     |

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

| Item       | Value                                                                                                                                                                                                              |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| PostgreSQL | A database and login for this service behind the pooler. The URL replaces the value of `DB_URL`, or its key when E32 picks another name (`credentials.keys` in `values.yaml`, `sealedSecret` in both environments) |
| Valkey     | An add-on that does not exist yet, with an ACL user limited to the keys `cs:*`, reached over TLS in production                                                                                                     |

### Credentials

The pod reads three values from the Secret `core-service`: `APP_SECRET`, `DB_URL` and `REDIS_URL`. The owner seals each one for one cluster and one namespace, and puts only the sealed text into `sealedSecret.encryptedData` of `values-test.yaml` or `values-prod.yaml`:

```bash
kubeseal --raw --namespace core-service-test --name core-service --from-file=/dev/stdin
```

The command reads the value from the standard input, so it is in no file and no shell history. `make chart-readiness CHART_ENV=test` refuses a placeholder. A changed sealed value restarts the pods.

## Messages

In the cluster every message is handled inside the request (`sync://`), because the platform has no Kafka yet. This is a real limit: a slow or failed event handler has no retry and no dead-letter queue there. The request itself still succeeds, and the alert `CoreServiceEventFailures` reports the loss.

What S15.3 needs, in this order. The outbox is a table, so it must follow the move to PostgreSQL:

1. **Outbox.** The transaction that saves a customer also saves the event. A relay sends it. Without it, a crash between the two steps loses an event.
2. **Transport.** `symfony/amazon-sqs-messenger` is replaced by a Kafka transport, with SASL_SSL and the login of the service ([issue 396](https://github.com/VilnaCRM-Org/core-service/issues/396)). The image needs the extension `rdkafka`.
3. **Topics.** `customer.events.v1`, `.retry` and `.dlq`, keyed by tenant and customer, created by the platform.
4. **Consumer.** A Deployment `core-service-worker` with the same image, which stores each handled event id. The id is a UUID v7 since this work, so old entries can be removed by age.
5. **Metrics of the worker.** The counters are in the shared memory of the web server. A worker process has its own memory and no port, so its `dlq_routed_total` and `retry_attempts_total` are lost and `CoreServiceDeadLetters` cannot fire. The worker needs a storage that a sidecar on port 9464 can read (decision C1 of the epic).
6. **Chart.** The egress class `kafka`, `MESSAGE_BROKER_ADDRESS`, the transport settings and alerts for the lag of the consumer.

## Workflow callers

| File                               | What it calls                                                                                     | When it runs                                                                              |
| ---------------------------------- | ------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| `.github/workflows/publish.yml`    | `service-publish.yml` of bootstrap-infrastructure v0.53.0, then a start of the published digest   | On `main`, only with the repository variable `CORE_SERVICE_PUBLISH_ENABLED` set to `true` |
| `.github/workflows/service-ci.yml` | `service-ci.yml` of the same release: only the release App may change `deploy/chart/release.yaml` | On pull requests, with the same variable                                                  |

`publish.yml` needs the environment `publish`, limited to `main`, with the secrets `COSIGN_PRIVATE_KEY` and `COSIGN_PASSWORD`. Its first job stops while `values-test.yaml` holds a placeholder. It does not wait for the other checks of `main`, like the caller of the website.

## Differences from the texts of the epic

- **No blue-green deploy with a verify Job in test.** The platform refuses a Job of the Rollouts controller. Both environments use the canary, and the gate runs after the sync.
- **The gate uses k6 only.** The Schemathesis image is not admitted. Schemathesis stays in the pull requests.
- **The gate cannot roll back.** It runs when the new version already serves all requests; a red gate marks the sync as failed. See [the runbook](operational.md#red-gate).
- **No autoscaler.** A third replica exceeds the 0.50 GB that the epic gives this service.
- **No alerts for failed Jobs or a stopped rollout.** The platform does not export these metrics.

## Order of the first deploy

1. Merge the move to PostgreSQL (E32), with an index for the filters of blocker 343 and the migration Job.
2. Create the tenant, the database and the Valkey user in the test cluster.
3. Seal the three values for test, add the public key of user-service, and commit both.
4. Create the environment `publish` with its two secrets, then set `CORE_SERVICE_PUBLISH_ENABLED` to `true`.
5. Merge to `main`. The release App opens a pull request with the digest; merge it, and Argo CD deploys to test.
6. Check the gate and the alerts in test.
7. Close the issues of the blockers, then run `make security-blockers-guard`. It must pass before production gets a route.
8. Repeat steps 2 and 3 for production, and promote.
