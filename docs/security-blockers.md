# Security blockers of the production exposure

Story S15.1 of epic E15 ([issue 408](https://github.com/VilnaCRM-Org/core-service/issues/408)): core-service gets no public route in production while one of these findings is open. The list is `deploy/security-blockers.json`; `make security-blockers-guard` reads the state of each issue on GitHub and fails while one is open.

The guard is not part of `make ci`, because an open finding must not stop unrelated work. Whoever promotes the service to production runs it first ([runbook](operational.md#promote)).

## State

| Issue                                                          | Finding                                                      | Evidence in the code                                                                              | State after this work                                                                                                                                                                                                          |
| -------------------------------------------------------------- | ------------------------------------------------------------ | ------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| [330](https://github.com/VilnaCRM-Org/core-service/issues/330) | Anonymous access to all customer data                        | No security bundle in `config/bundles.php`, no `security` key in `config/api_platform/resources/` | **Closed by this work**: the service checks the access token of each request itself ([security.md](security.md#authentication-and-authorization)). `tests/Integration/AuthorizationTest.php`, `features/authorization.feature` |
| [332](https://github.com/VilnaCRM-Org/core-service/issues/332) | Anyone may change customer types and statuses                | The same; the write operations of both resources had no role                                      | **Closed by this work**: these writes need `ROLE_ADMIN`, over REST and GraphQL. The same tests                                                                                                                                 |
| [335](https://github.com/VilnaCRM-Org/core-service/issues/335) | The client chooses the page size without a limit             | `config/packages/api_platform.yaml` had no `pagination_maximum_items_per_page`                    | **Closed by this work**: at most 30 items; a GraphQL `last` above 30 is refused. `tests/Integration/RequestLimitsTest.php`                                                                                                     |
| [343](https://github.com/VilnaCRM-Org/core-service/issues/343) | Filters on reference values read the whole collection        | `config/doctrine/Customer.mongodb.xml` has no index that such a filter can use                    | **Open.** The mapping belongs to the move to PostgreSQL (E32), where the index must be created                                                                                                                                 |
| [344](https://github.com/VilnaCRM-Org/core-service/issues/344) | One GraphQL request can hold any number of aliased mutations | No rule counted them                                                                              | **Closed by this work**: at most 5 mutation fields, parameter `app.graphql.max_mutation_fields`. `MutationFieldLimitRuleTest`, `RequestLimitsTest`                                                                             |

"Closed by this work" means that the fix and its test are in the code. A maintainer closes the issue after the merge; the guard counts it as open until then.

## Other findings this work changes

| Issue                                                          | Change                                                                                                                                         |
| -------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| [336](https://github.com/VilnaCRM-Org/core-service/issues/336) | Metric labels come from the route, no longer from the raw path. The number of series per pod is limited                                        |
| [340](https://github.com/VilnaCRM-Org/core-service/issues/340) | Neither the access log nor the application log holds query strings, referrers or e-mail addresses                                              |
| [348](https://github.com/VilnaCRM-Org/core-service/issues/348) | In part: JSON logs with a trace id, metrics and alerts. The caller is proven now, so an audit line can name them; that line is not written yet |
| [355](https://github.com/VilnaCRM-Org/core-service/issues/355) | The Mercure hub is removed                                                                                                                     |

## What protects the service

- **The service itself.** Without a valid token of user-service every request gets 401, except the health check and the description of the API. A pod that reaches port 8080 past the gateway gets no further.
- **The gateway.** Every route of `deploy/routes/core-service.json` has `anonymous: false`. A test refuses another value.
- **The network.** The Service has the type `ClusterIP`; the chart has no Ingress and no route object. The network policies of the platform must let only the namespace of the API gateway reach port 8080 ([platform.md](platform.md#tenant)).

**What is still open:** every signed-in user reads and changes all customers. The data has no owner or tenant that a rule could use.
