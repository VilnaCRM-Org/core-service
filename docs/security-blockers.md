# Security blockers of the production exposure

Story S15.1 of epic E15 ([issue 408](https://github.com/VilnaCRM-Org/core-service/issues/408)): core-service gets no public route in production while one of these findings is open. The list is `deploy/security-blockers.json`; `make security-blockers-guard` reads the state of each issue on GitHub and fails while one is open.

The guard is not part of `make ci`, because an open finding must not stop unrelated work. Whoever promotes the service to production runs it first ([runbook](operational.md#promote)).

## State

| Issue                                                          | Finding                                                      | Evidence in the code                                                                              | State after this work                                                                                                                                                                                                                                    |
| -------------------------------------------------------------- | ------------------------------------------------------------ | ------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| [330](https://github.com/VilnaCRM-Org/core-service/issues/330) | Anonymous access to all customer data                        | No security bundle in `config/bundles.php`, no `security` key in `config/api_platform/resources/` | **Open.** Needs the decision which component proves the caller (requirements CS-1 and CS-9). Until then the service has no route: see below                                                                                                              |
| [332](https://github.com/VilnaCRM-Org/core-service/issues/332) | Anyone may change customer types and statuses                | The same; the write operations of both resources have no role                                     | **Open**, for the same reason. `deploy/routes/core-service.json` leaves these writes and GraphQL out                                                                                                                                                     |
| [335](https://github.com/VilnaCRM-Org/core-service/issues/335) | The client chooses the page size without a limit             | `config/packages/api_platform.yaml` had no `pagination_maximum_items_per_page`                    | **Closed by this work**: at most 30 items; a GraphQL `last` above 30 is refused. `tests/Integration/RequestLimitsTest.php`                                                                                                                               |
| [343](https://github.com/VilnaCRM-Org/core-service/issues/343) | Filters on reference values read the whole collection        | No index could serve such a filter in MongoDB                                                     | **Closed by this work**: PostgreSQL joins the small reference table and reads `idx_customers_type` or `idx_customers_status`. The order by e-mail has an index too. `CustomerLargeCollectionTest` checks the plans. [What remains](#what-remains-of-343) |
| [344](https://github.com/VilnaCRM-Org/core-service/issues/344) | One GraphQL request can hold any number of aliased mutations | No rule counted them                                                                              | **Closed by this work**: at most 5 mutation fields, parameter `app.graphql.max_mutation_fields`. `OperationFieldLimitRuleTest`, `RequestLimitsTest`                                                                                                      |

"Closed by this work" means that the fix and its test are in the code. A maintainer closes the issue after the merge; the guard counts it as open until then.

### What remains of 343

An order by `type.value` or `status.value` still sorts all matching customers of the tenant, and each collection request counts them, whatever its filter is. The cost of both grows with the number of customers of one tenant, and the page has at most 30 items. One GraphQL request can name a collection several times under different aliases, so it can run at most 10 queries (parameter `app.graphql.max_query_fields`, `OperationFieldLimitRuleTest`, `RequestLimitsTest`). One request can therefore cost up to 10 counts. [performance.md](performance.md#postgresql-baseline) has the numbers. The platform should limit the time of a statement for the login of the service, but not for the login of the migrations: `ALTER ROLE ... SET statement_timeout`. The service cannot do this itself behind a pooler in transaction mode.

## Decisions of the owner

330 and 332 wait for the first two answers. The third one is given.

| Question                               | Recommendation                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| -------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Who proves the caller of a request?    | **The gateway proves, the service checks.** The API gateway already refuses a request without a valid token, removes every `X-IAM-*` header of the client and sets `X-IAM-Subject` and `X-IAM-Subject-Kind`. The service answers 401 to a business request without a subject. See `pipeline/headers.rs` of api-gateway-service. The headers are not signed, so this is safe only while the network policy lets nobody but the gateway and the pods of the same namespace reach port 8080    |
| Who may change types and statuses?     | **Only an administrator of the platform.** Both tables are shared by all tenants, so an administrator of one tenant must not change them. The gateway already has one permission key for each REST operation and GraphQL field (`policy/permission_catalogue.rs` of api-gateway-service). Give the keys of these writes to that role only. The service must check it again (CS-9), and for that the gateway must first send the role or the permission: no `X-IAM-*` header names one today |
| Is there live data in MongoDB to move? | **No.** Decided on 2026-12-12 (ADR-47 of bootstrap-infrastructure): no production data exists and every database starts empty. Close S15.7 and S32.6, which the plan already marks as superseded. Close S32.5 too, but first drop its criterion that the import tool runs on seed data for the exit rehearsal of phase P3                                                                                                                                                                   |

Two consequences of the first answer need work when the service starts to check the header:

- **The gate Job calls the service without the gateway** (`deploy/chart/templates/gate.yaml`), so it would get 401. It needs a way through the gateway, or a header of its own.
- **Pods of the same namespace may reach port 8080** and could write the header themselves. Today these are only the service, its gate and its migration Job. A token that the gateway signs and the service verifies removes this dependence on the network policy. It is the stronger choice if the gateway can offer it.

The tenant of a request is a part of the first question: the gateway sends none today, so `CORE_TENANCY_MODE` stays `single`.

## Other findings this work changes

| Issue                                                          | Change                                                                                                                                                                               |
| -------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| [331](https://github.com/VilnaCRM-Org/core-service/issues/331) | **Still open:** anyone who reaches the service can look up a customer by e-mail or phone. It needs the proven caller of 330                                                          |
| [334](https://github.com/VilnaCRM-Org/core-service/issues/334) | A type or status that customers use cannot be deleted: `409`. The authentication that it also asks for is part of 330                                                                |
| [336](https://github.com/VilnaCRM-Org/core-service/issues/336) | Metric labels come from the route, no longer from the raw path. The number of series per pod is limited                                                                              |
| [340](https://github.com/VilnaCRM-Org/core-service/issues/340) | Neither the access log nor the application log holds query strings, referrers or e-mail addresses, also not in the target of a redirect. `make image-check` looks at a real log line |
| [348](https://github.com/VilnaCRM-Org/core-service/issues/348) | In part: JSON logs with a trace id, metrics and alerts. An audit line that names the actor needs a proven caller first                                                               |
| [352](https://github.com/VilnaCRM-Org/core-service/issues/352) | The database refuses a second customer with the same e-mail address, so a lost race answers `422`                                                                                    |
| [355](https://github.com/VilnaCRM-Org/core-service/issues/355) | The Mercure hub is removed                                                                                                                                                           |

## What protects the service until 330 and 332 are closed

- The Service has the type `ClusterIP`. The chart has no Ingress and no route object.
- The network policies of the platform must let only the namespace of the API gateway and the pods of the same namespace (the gate Job) reach port 8080 ([platform.md](platform.md#tenant)).
- Every route of `deploy/routes/core-service.json` has `anonymous: false`. A test refuses another value.

These points limit who can reach the service. They do not replace the check inside the service: any pod that reaches port 8080 can still read and change all customers.
