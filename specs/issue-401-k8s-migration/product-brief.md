# Product Brief: core-service on the Kubernetes-Native Platform

Date: 2026-12-06; amended 2026-12-07 for the parity decisions and 2026-12-12 for the hosting decision of the org plan v1.3. Owner issue: VilnaCRM-Org/core-service#401 (E15). Org source: `specs/issue-307-k8s-native-platform/` in VilnaCRM-Org/bootstrap-infrastructure#311.

## Problem

core-service is the Customer, CustomerType and CustomerStatus API of VilnaCRM (REST and GraphQL on Symfony 7, API Platform 4, FrankenPHP). It has never been deployed. It is also the service the product owner marked last in P3 because it cannot be exposed safely today:

- Anyone can create, read, change and delete customer PII (#330, #332, #335, #343, #344).
- Its legacy runtime depends on AWS SQS, CloudWatch EMF and the MongoDB wire protocol (Doctrine ODM), none of which exist on the new platform. The platform decision of 2026-12-05 is plain PostgreSQL 19 for every service, with no MongoDB-compatible store.
- Its image contains `.env` files with secrets (the final stage already has no `git` or `composer`), a Mercure hub that is open by design (#355), and TLS termination that the platform edge now owns.
- No process consumes its queues.

## Goal

Run core-service in the shared k3s cluster (three Contabo nodes in the EU, namespaces `core-service` and `core-service-test`) from the same Helm chart in test and prod, with:

1. the five security blockers closed before any public route,
2. persistence on PostgreSQL 19 through Doctrine ORM, shard-ready from the first migration,
3. Kafka instead of SQS (3 brokers in prod, 1 in test), Prometheus instead of EMF, the standalone Valkey for cache (Sentinel in prod, one instance in test), OpenFeature flags with default off,
4. a hardened, signed, multi-arch image and the standard deploy layout,
5. exposure only through a caller-side flag ladder (QA, 1, 5, 25, 50, 100 percent) and dark promotion with a p95 budget,
6. a delivery gate with no weaker test than the legacy lanes: the full repository gate before publish, a verify Job in test, a read-only smoke and rollback in prod, probes and nightly suites (parity decision P-D6, ADRs CS-13 to CS-15),
7. a public API contract that changes only by the documented deltas: the malformed-cursor 400 (CS-6), the 409 on deleting a referenced type or status (T32.2.4) and the deltas of the security fixes #330, #332, #335 and #344, which their own pull requests document; the committed OpenAPI and GraphQL snapshots show no other diff.

## Users and Value

| User                    | Value                                                                                                                                            |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| CRM and website callers | The same REST and GraphQL contract (apart from the documented deltas), now behind authentication and the gateway, with stable cursor pagination. |
| Platform SRE            | One deploy pattern, one metrics format, one database engine, signed images, a measured p95 budget.                                               |
| core-service developers | A single persistence engine, tests that pin behaviour, a Citus guard that keeps the schema scalable.                                             |
| Product owner           | A deployable service with a roadmap hook (E35) for per-tenant dynamic fields, outside the migration phases.                                      |

## Scope

In scope (this repository): E15 (12 stories: the 8 of the first plan, org S15.9, and the repository stories S15.10 to S15.12), E32 (6), E34 (4), E35 (4, roadmap), the core-service slice of E21 (3 stories: S21.1, S21.4, S21.5) and of E28 (1 consumer story). 30 stories in total, expanded to repository tasks in `epics.md`.

Out of scope here (owned elsewhere, referenced by id): the shared Kafka transport package and slim image (E13, php-service-template), the `vilna-service` library chart (E7), Kafka and Valkey and CNPG platform components (E2, E5, E25, E27), the gateway route and authentication contract (E16, E17), CRM caller-side flag (E14 pattern, crm). core-service consumes their outputs.

## Success Measures

| Measure                                               | Target                                                                                                                       |
| ----------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| Security blockers open at promotion time              | 0 (guard enforced in CI, S15.1)                                                                                              |
| AWS, MongoDB and Mercure references in runtime/config | 0 (CI grep excludes `specs/`, dependency metadata such as `composer.lock`, and approved legacy-import documentation/tooling) |
| `make ci` thresholds                                  | Unchanged: PHPInsights 100/93/100/100, Deptrac 0, Psalm 0, coverage and MSI 100 percent                                      |
| API contract diff                                     | None beyond the documented deltas (CS-NFR-2) in `.github/openapi-spec/spec.yaml` and `.github/graphql-spec/spec`             |
| Citus guard                                           | Required check, red when a tenant table lacks `tenant_id` or a table is unclassified (reference, local or distributed)       |
| Data migration (only if a live store exists)          | Counts and checksums equal, dual-read clean, rehearsal report signed                                                         |
| Exposure                                              | QA cohort first, p95 inside the budget derived in P2 (NFR-21)                                                                |

## Constraints and Assumptions

> Assumption: the platform inventory (P0, A1) will find no live core-service data, because the service has never been deployed (strategy section 2). S15.7 stays conditional, and S32.5 and S32.6 are deferred (decision C3) until a live store is found.

> Assumption: tenant identity arrives from the gateway or IAM contract after #330 closes. Until then a configured default tenant is used (ADR CS-1). The gateway claim name is an open question for api-gateway-service.

> Assumption (org plan v1.3, 2026-12-12): the platform is one HA k3s cluster of three Contabo nodes behind a Cloudflare Tunnel; Kafka and Valkey differ per environment (prod: 3 brokers with factor 3 and 2 in-sync replicas, Valkey with a replica and Sentinels; test: one instance each); core-service uses no AWS service at runtime.
> The one AWS-dependent dev tool is the k6 harness `tests/Load/aws-*`, an open follow-up under strategy 10.6 (replace by in-cluster k6 or retire), kept until that change lands (org epic E30).

> Assumption: strategy 10.2's 0.50 GB core-service memory budget covers the API and worker pods together; S15.3 measures worker usage and org decision C2 settles the shape (one worker Deployment if it fits 0.50 GB). Migration Jobs use the CNPG `-rw` service, not the Pooler (org decision C4).

- Repository rules win over any generic skill (`AGENTS.md`). All commands run through `make`. No static methods. No threshold is lowered. Protected configuration changes go to a maintainer under the approval label.
- Commits and pull-request titles follow `type(#issue): subject`, with the issue of the owning epic. Work is delivered one pull request at a time (serial CI), not as one large change.

## Risks (top 5)

| Id  | Risk                                                               | Mitigation                                                                      |
| --- | ------------------------------------------------------------------ | ------------------------------------------------------------------------------- |
| R4  | ORM move changes behaviour (filters, pagination, malformed cursor) | Behaviour-pinning tests first (S32.1); explicit behaviour-delta decision (CS-6) |
| R38 | Schema drifts away from shard-ready                                | Citus guard as a required job (S34.3), single tenant filter (S34.2)             |
| R39 | ORM estimate (2 to 3 weeks) is exceeded                            | E21 slice confirms it in P0 (S21.6 of the org plan)                             |
| R8  | Kafka at-least-once duplicates side effects                        | Idempotent consumers and UUID v7 event ids before Kafka goes live (S15.3)       |
| R36 | A live legacy store appears late                                   | S32.5 and S32.6 are planned but deferred; the old store stays snapshotted       |
