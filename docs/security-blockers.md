# Security blockers of the production exposure

Story S15.1 of epic E15 ([issue 408](https://github.com/VilnaCRM-Org/core-service/issues/408)): core-service gets no public route in production while one of these findings is open. The list is `deploy/security-blockers.json`; `make security-blockers-guard` reads the state of each issue on GitHub and fails while one is open.

The guard is not part of `make ci`, because an open finding must not stop unrelated work. Whoever promotes the service to production runs it first ([runbook](operational.md#promote)).

## State

| Issue                                                          | Finding                                                      | Evidence in the code                                                                                           | State after this work                                                                                                                                                                                                                                    |
| -------------------------------------------------------------- | ------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| [330](https://github.com/VilnaCRM-Org/core-service/issues/330) | Anonymous access to all customer data                        | There was no security bundle in `config/bundles.php` and no `security` key in `config/api_platform/resources/` | **Closed by this work**: the service checks the access token of each request itself ([security.md](security.md#authentication-and-authorization)). `tests/Integration/AuthorizationTest.php`, `features/authorization.feature`                           |
| [332](https://github.com/VilnaCRM-Org/core-service/issues/332) | Anyone may change customer types and statuses                | The same; the write operations of both resources had no role                                                   | **Closed by this work**: these writes need `ROLE_ADMIN`, over REST and GraphQL. The same tests                                                                                                                                                           |
| [335](https://github.com/VilnaCRM-Org/core-service/issues/335) | The client chooses the page size without a limit             | `config/packages/api_platform.yaml` had no `pagination_maximum_items_per_page`                                 | **Closed by this work**: at most 30 items; a GraphQL `last` above 30 is refused. `tests/Integration/RequestLimitsTest.php`                                                                                                                               |
| [343](https://github.com/VilnaCRM-Org/core-service/issues/343) | Filters on reference values read the whole collection        | No index could serve such a filter in MongoDB                                                                  | **Closed by this work**: PostgreSQL joins the small reference table and reads `idx_customers_type` or `idx_customers_status`. The order by e-mail has an index too. `CustomerLargeCollectionTest` checks the plans. [What remains](#what-remains-of-343) |
| [344](https://github.com/VilnaCRM-Org/core-service/issues/344) | One GraphQL request can hold any number of aliased mutations | No rule counted them                                                                                           | **Closed by this work**: at most 5 mutation fields, parameter `app.graphql.max_mutation_fields`. `OperationFieldLimitRuleTest`, `RequestLimitsTest`                                                                                                      |

"Closed by this work" means that the fix and its test are in the code. A maintainer closes the issue after the merge; the guard counts it as open until then.

### What remains of 343

An order by `type.value` or `status.value` still sorts all matching customers of the tenant, and each collection request counts them, whatever its filter is. The cost of both grows with the number of customers of one tenant, and the page has at most 30 items. One GraphQL request can name a collection several times under different aliases, so it can run at most 10 queries (parameter `app.graphql.max_query_fields`, `OperationFieldLimitRuleTest`, `RequestLimitsTest`). One request can therefore cost up to 10 counts. [performance.md](performance.md#postgresql-baseline) has the numbers. The platform should limit the time of a statement for the login of the service, but not for the login of the migrations: `ALTER ROLE ... SET statement_timeout`. The service cannot do this itself behind a pooler in transaction mode.

## Decisions of the owner

| Question                               | Decision                                                                                                                                                                                                                                                                                                                  |
| -------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Who proves the caller of a request?    | **Both.** The gateway refuses a request without a valid token, and the service checks the same token itself. It reads the signed token and not the `X-IAM-*` headers, which are unsigned: so a pod that reaches port 8080 without the gateway gets nothing                                                                |
| Who may change types and statuses?     | **Only an administrator of the platform**, `ROLE_ADMIN`, because all tenants share both tables. The service checks the role itself (CS-9). Nobody gets this role yet                                                                                                                                                      |
| Is there live data in MongoDB to move? | **No.** Decided on 2026-12-12 (ADR-47 of bootstrap-infrastructure): no production data exists and every database starts empty. Close S15.7 and S32.6, which the plan already marks as superseded. Close S32.5 too, but first drop its criterion that the import tool runs on seed data for the exit rehearsal of phase P3 |

Still undecided is the tenant of a request: neither the token nor the gateway names one, so `CORE_TENANCY_MODE` stays `single`.

## Other findings this work changes

| Issue                                                          | Change                                                                                                                                                                               |
| -------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| [331](https://github.com/VilnaCRM-Org/core-service/issues/331) | **In part:** only a signed-in user can look up a customer by e-mail or phone. Every such user still can                                                                              |
| [334](https://github.com/VilnaCRM-Org/core-service/issues/334) | A type or status that customers use cannot be deleted: `409`. Only `ROLE_ADMIN` may delete one, see 332                                                                              |
| [336](https://github.com/VilnaCRM-Org/core-service/issues/336) | Metric labels come from the route, no longer from the raw path. The number of series per pod is limited                                                                              |
| [340](https://github.com/VilnaCRM-Org/core-service/issues/340) | Neither the access log nor the application log holds query strings, referrers or e-mail addresses, also not in the target of a redirect. `make image-check` looks at a real log line |
| [348](https://github.com/VilnaCRM-Org/core-service/issues/348) | JSON logs with a trace id, metrics, alerts, and an [audit line](security.md#audit-log) for each change that names the caller                                                         |
| [352](https://github.com/VilnaCRM-Org/core-service/issues/352) | The database refuses a second customer with the same e-mail address, so a lost race answers `422`                                                                                    |
| [355](https://github.com/VilnaCRM-Org/core-service/issues/355) | The Mercure hub is removed                                                                                                                                                           |

## What protects the service

- **The service itself.** Without a valid token of user-service every request gets 401, except the health check and the description of the API. A pod that reaches port 8080 past the gateway gets no further.
- **The gateway.** Every route of `deploy/routes/core-service.json` has `anonymous: false`. A test refuses another value.
- **The network.** The Service has the type `ClusterIP`; the chart has no Ingress and no route object. The network policies of the platform must let only the namespace of the API gateway and the pods of the same namespace (the gate Job) reach port 8080 ([platform.md](platform.md#tenant)).

**What is still open:** every signed-in user reads and changes all customers. All data belongs to one tenant, and a customer has no owner that a rule could use.
