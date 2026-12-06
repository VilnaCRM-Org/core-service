# Issue 401 BMAD Planning Run

Bundle directory: `specs/issue-401-k8s-migration/` (follows `specs/issue-176-async-cache-refresh/` naming and depth).

Task: Plan the core-service part of the Kubernetes-native platform migration (epics E15 #401, E32 #398, E34 #399, E35 #400, plus the core-service slices of E21 and E28), grounded in the real code, from the approved org plan `specs/issue-307-k8s-native-platform/` in VilnaCRM-Org/bootstrap-infrastructure#311.

Scope guard: planning only. No production code, threshold, protected configuration or agent steering file (`AGENTS.md`, `CLAUDE.md`, `.claude/**`) was changed.

Plugin: `php-backend-sdlc` (`/sdlc-plan` planning stage and its `bmad-autonomous-planning` skill). Repository rules won over the plugin where they differ: this repository's `bmad-autonomous-planning` skill, `AGENTS.md` and the issue-176 bundle shape were followed. The repository has no `.claude/php-sdlc.yml` and no governance block in `CLAUDE.md`, so `/sdlc-setup` has not been run here; `validate-profile.sh` was therefore not run.

## Stage Execution Log

The repository skill asks for one subagent per BMALPH stage with `_bmad/` assets. `_bmad/` is not present in this checkout (it is created locally by `bmalph init` and git-ignored) and no subagent tool was available, so every stage was executed by the single worker, following the stage order and artifact contents of the skill. This differs from the skill's "one subagent per stage" rule and is recorded as a deviation.

| Phase                    | BMALPH command             | Artifact                      | Status                                                                                       |
| ------------------------ | -------------------------- | ----------------------------- | -------------------------------------------------------------------------------------------- |
| Research                 | `analyst`                  | `research.md`                 | Complete, direct synthesis from code and org plan                                            |
| Product brief            | `create-brief`             | `product-brief.md`            | Complete                                                                                     |
| PRD                      | `create-prd`               | `prd.md`                      | Complete (38 FR, 13 NFR)                                                                     |
| Architecture             | `create-architecture`      | `architecture.md`             | Complete (12 ADRs, 11 risks)                                                                 |
| Epics and stories        | `create-epics-stories`     | `epics.md`                    | Complete (26 stories, 140 tasks)                                                             |
| Implementation readiness | `implementation-readiness` | `implementation-readiness.md` | Self-review PASS with conditions; independent review done (section 6: READY WITH CONDITIONS) |

Validation rounds: research 1, brief 1, PRD 1, architecture 1, epics 1, readiness 1 self-review pass with 5 corrections (listed in `implementation-readiness.md` section 4). The self-review ran in this worker. The independent review requested by the brief was completed separately by a reviewer that did not write the bundle on 2026-12-06; its findings and conditions C1 to C4 are in `implementation-readiness.md` section 6.

## Skill Triage

Verdicts follow the plugin rule: every skill gets EXECUTE with evidence or NOT APPLICABLE with a reason. The run changes only Markdown under `specs/`.

### Repository skills (`.claude/skills`)

| Skill                         | Verdict        | Evidence or reason                                                                                                             |
| ----------------------------- | -------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| bmad-autonomous-planning      | EXECUTE        | Stage order, artifact set and run-summary contents followed; `_bmad/` absent so commands were applied manually                 |
| documentation-sync            | EXECUTE        | `make docs-check` run and green; per-story doc updates are planned (S15.2, S15.3, S15.6, S32.4, S34.1, S34.4)                  |
| code-organization             | EXECUTE        | New classes placed only in existing class-type directories; new top-level locations flagged for maintainer approval (epics.md) |
| quality-standards             | EXECUTE        | Thresholds read from `AGENTS.md`; CS-NFR-1 and every story carry the "no threshold lowered" rule                               |
| testing-workflow              | EXECUTE        | Test strategy per story (pinning, Behat, Pooler, Kafka duplicate delivery, k6); no tests run (no code change)                  |
| cache-management              | EXECUTE        | Cache semantics preserved across the ORM move (CS-7, T32.3.2, T15.5.2, T34.2.5)                                                |
| database-migrations           | EXECUTE        | Skill is ODM-specific; used as the checklist for the ORM migration plan (S32.2, CS-4); skill itself needs an update in S32.4   |
| implementing-ddd-architecture | EXECUTE        | Domain stays annotation-free; TenantId value object, repositories behind existing interfaces (S32.2, S32.3)                    |
| observability-instrumentation | EXECUTE        | EMF to Prometheus adapter behind the existing port (S15.4); skill is EMF-specific and is listed for rewrite in S15.4           |
| load-testing                  | EXECUTE        | k6 budgets and soak in S15.8, S35.4; existing `tests/Load` reused                                                              |
| openapi-development           | EXECUTE        | Contract-diff rule and the CS-6 delta regeneration plan (T32.3.7, T32.4.5)                                                     |
| developing-openapi-specs      | NOT APPLICABLE | No OpenAPI factory or processor is planned for change; only the generated snapshot is regenerated                              |
| api-platform-crud             | NOT APPLICABLE | No new resource or operation; filters and providers are re-created on the ORM with the same syntax (covered by S32.3)          |
| complexity-management         | NOT APPLICABLE | No code written; complexity is gated in every implementation story through `make phpinsights`                                  |
| deptrac-fixer                 | NOT APPLICABLE | No Deptrac violation exists or was changed                                                                                     |
| ci-workflow                   | NOT APPLICABLE | `make ci` not run: documentation-only change and Docker is not available to the planner; each story requires it                |
| code-review                   | NOT APPLICABLE | No pull-request comments exist yet for this branch                                                                             |
| documentation-creation        | NOT APPLICABLE | Documentation suite already exists (21 required files); the plan updates, not creates                                          |
| query-performance-analysis    | NOT APPLICABLE | No query runs now; `EXPLAIN` assertions planned in T21.4.6, T32.3.5, T35.4.2                                                   |
| structurizr-architecture-sync | NOT APPLICABLE | No component changes now; `workspace.dsl` updates are planned in S15.2, S15.3, S32.4                                           |

### Plugin skills (`php-backend-sdlc`)

Skills with the same name as a repository skill follow the repository version (rule: repository rules first) and share its verdict above.

| Skill                                                                                                                                                                                                                                        | Verdict        | Evidence or reason                                                                                                                               |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| bmad-autonomous-planning, cache-management, code-organization, database-migrations, documentation-sync, implementing-ddd-architecture, load-testing, observability-instrumentation, openapi-development, quality-standards, testing-workflow | EXECUTE        | Same as the repository skill of the same name (above)                                                                                            |
| api-platform-crud, ci-workflow, code-review, complexity-management, deptrac-fixer, documentation-creation, query-performance-analysis, structurizr-architecture-sync                                                                         | NOT APPLICABLE | Same reason as the repository skill of the same name (above)                                                                                     |
| bmad-fr-nfr-review-gate                                                                                                                                                                                                                      | NOT APPLICABLE | Post-implementation gate; nothing is implemented. Required for each implementation story (`BMAD_REVIEW_SPEC_PATH=specs/issue-401-k8s-migration`) |
| clean-architecture-llm                                                                                                                                                                                                                       | NOT APPLICABLE | No LLM-backed module is part of the scope                                                                                                        |
| security-audit                                                                                                                                                                                                                               | NOT APPLICABLE | No code changed; the five security blockers are separate issues and are only consumed as a gate (S15.1)                                          |

## Commands Run

| Command                                                                                                                        | Result                                                                                                                               |
| ------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------ |
| `git status`, `git branch -a` in `/home/user/core-service`                                                                     | Branch `claude/vilnacrm-sdlc-orchestrator-xcu1qj` exists locally and on origin with no commit beyond `main` (HEAD `8304100`); reused |
| `gh api repos/VilnaCRM-Org/core-service/issues/{n}` (read only) for 330, 332, 335, 343, 344, 355, 327, 396, 398, 399, 400, 401 | All open; titles recorded in `research.md`; no write call                                                                            |
| `prettier --config .prettierrc.yml --write` then `--check` on `specs/issue-401-k8s-migration/*.md`                             | All files use Prettier code style (prettier 3.9.10)                                                                                  |
| `make docs-check`                                                                                                              | `docs-check: validated 21 required documents and local Markdown links`                                                               |
| Trailing-whitespace grep over the bundle                                                                                       | None                                                                                                                                 |
| markdownlint (super-linter `VALIDATE_MARKDOWN`)                                                                                | Not run: tool not installed locally; CI super-linter step is `continue-on-error` and auto-fixes Prettier                             |
| `make ci`, unit, integration, Behat, Infection, Psalm, PHPInsights, Deptrac                                                    | Not run: no code changed; Docker stack not started for a documentation-only change                                                   |

## Artifact Checksums (sha256, taken after formatting; `run-summary.md` cannot hash itself)

| File                          | sha256                                                             |
| ----------------------------- | ------------------------------------------------------------------ |
| `README.md`                   | `0ded8643efe97ba52847b18ac59d1dd0921efdc2ea5f023bc9b3218b3f53279d` |
| `research.md`                 | `859379aa78039ee413aa5bf5b3a18dfbb6ed012b7b5ccb94de0ac76b24a26564` |
| `product-brief.md`            | `8e6ccadab6f2a0dd6a596179fdf968a33866d09b3b15f5e1f96fa4579f8c2da4` |
| `prd.md`                      | `8fada9690cd811b74d26bd453f1873b5dd390c4f0828bf0e12810bfaaaf8a654` |
| `architecture.md`             | `4b205e709cc8d51f83c99818d4a71d66a795129489c4e96ca81b9415cff3603b` |
| `epics.md`                    | `d111d9fd2b5da4f4f7131b029dd7f9f68b615cd0041633b3dda346cd815806d7` |
| `implementation-readiness.md` | `a0d43721021e33e699cf548f3f413b4c1b87273a3b1b927db0fc898f1cea4a7f` |

## Open Questions, Warnings, Blockers

- Independent readiness review done on 2026-12-06 (`implementation-readiness.md` section 6): READY WITH CONDITIONS, 0 blocking, 7 major (4 fixed, 1 accepted, 2 open), 12 minor findings; conditions C1 to C4 gate S15.4, S15.6, S21.6 and S21.5.
- OQ-1 (tenant source, gateway contract) and OQ-2 (who writes reference data) need answers before S34.2 and S32.2.
- OQ-3 (malformed cursor is 4xx) is one of the planned contract deltas (the other is the 409 of T32.2.4); product confirmation needed before S32.3.
- OQ-5 (topic and event schema names, `#397` notification events) must be agreed with the platform event-envelope contract before S15.3 merges.
- Blocker for exposure, not for planning: #330, #332, #335, #343, #344 are open.
- Org-text note: the strategy cites #327 for "secrets out of the image"; the issue is titled "signed, multi-arch, reproducible image". Both halves are planned.
- Git note: the commit carries the session's attribution trailer.

## Review round (cubic, PR #402)

Automated review raised 23 findings; all were checked against the bundle and the code at HEAD and all led to edits. Changes:

- Design (P1): Kafka metadata is a non-fatal readiness check in CS-FR-6, the architecture health row, T15.4.5 and the S15.4 acceptance. New ADR CS-11: `DomainEventMessageHandler` swallows subscriber failures today, so the handler rethrows after all subscribers ran and the retry, `.retry` and `.dlq` path applies (T15.3.12, S15.3 acceptance; bounded `.retry` stage, see below). New ADR CS-12: a broker outage at publish time is recovered by the existing synchronous flush listener, the `app:cache:reconcile` sweep and TTL bounds instead of an outbox (T15.3.13, a CronJob in T15.6.2). ADRs 10 to 12, tasks 138 to 140 (E15 50 to 52); FR, NFR and story counts are unchanged.
- Requirements: CS-FR-2 scopes the Mercure grep to service-owned files; CS-FR-7 allows `.retry` and `.dlq` suffixes; CS-FR-18 is phase-aware (ODM and ORM coexist until S32.4); CS-FR-26 allows the CS-NFR-2 deltas; CS-FR-13 and CS-NFR-10 cover the outage recovery.
- Architecture: consumer-group prefix ACL `core-service.` next to the topic prefix ACL `core.`; the memory budget covers api and workers (condition C2).
- Brief: contract goal and measure allow the documented deltas; the legacy grep excludes `specs/`, dependency metadata and approved import tooling; the Citus guard fails on unclassified tables, not on reference tables; the memory assumption covers workers.
- Research: `.env.test` is excluded by `.dockerignore`; the handler acknowledges caught subscriber failures while other exceptions follow the retry strategy; the `cs:` namespace is configured by the application, not by the ACL user.
- Readiness and README: planned work is no longer described as done, the path check says "existing or explicitly planned new paths", the post-review note was added, the README heading and the E28 row are traceable and linked.
- Run summary: the stage log and validation sentence now say the independent review was performed; OQ-3 and the next step (OQ-5) were corrected.

Independent check of the round: five follow-up fixes.

- CS-11 now bounds the `.retry` stage (5 attempts, exponential backoff from 1 s to 5 min, then `.dlq`) and retires `InfiniteRetryStrategy` from the domain-event path, because at HEAD it never dead-letters a transient error; architecture section 4, CS-11, T15.3.12, CS-FR-9, CS-NFR-10 and the S15.3 acceptance agree.
- CS-12 layer 1 is the existing synchronous `CacheInvalidationDoctrineEventListener`; the dispatcher only counts the failure, and the redundant task was dropped (tasks 141 to 140, E15 53 to 52; T15.3.14 renumbered T15.3.13).
- T15.3.13 states that the sweep cannot see deletes, which rely on the listener and the TTL bound.
- T15.6.2, T15.8.5 and CS-NFR-3 describe the 0.50 GB as the budget for api and workers together (condition C2).
- The readiness coverage row names S28.2c and links bootstrap-infrastructure#331.

## Review round 2 (cubic, PR #402)

Six further findings on the new head; all were verified against the bundle, `Dockerfile`, `.github/openapi-spec/spec.yaml` and the handler code, and all were valid.

- Research image inventory (P3): the final `frankenphp_prod` stage copies neither `git` nor `composer`; research, brief, architecture and T15.2.4 now say so and keep it as a pinned property.
- Idempotency race (P1): CS-8 defines an atomic claim in the PostgreSQL table (`INSERT ... ON CONFLICT DO NOTHING` with `status` and a `claimed_at` lease, `done` on success, release on failure, stale-lease takeover), the phasing (no store before the ORM wave, handler unchanged until then) and the concurrent-delivery tests (T15.3.8, S15.3 acceptance, CS-FR-9).
- Guard placement (P2): T15.3.8 moves the guard from message middleware to each subscriber invocation inside the handler (CS-11 consistent).
- T15.3.12 scheduling (P2): `prd.md` section 5 now lands it right after T15.3.8 in the ORM wave.
- T15.3.13 dependencies (P2): it depends on T34.2.1 and S32.3 and is merged after S32.3 in the ORM wave (story map, S15.3 header, section 5, readiness G4).
- Health contract (P2): `/api/health` stays 204 without a body; Kafka degradation is a log line and the `messaging_broker_up` gauge (CS-FR-6, architecture health row, CS-12, T15.4.5, S15.4 acceptance). Task counts are unchanged (140).
- An independent re-check found 10 corrections, which were applied.
- A second independent re-check found 10 further corrections, applied.
- A third independent re-check found 5 further corrections, applied.
- A fourth independent re-check found 5 further corrections, applied.
- A fifth independent re-check found 4 further corrections, applied.
- A sixth independent re-check found 9 further corrections, applied: the entrypoint note (T15.2.5), `/ping` moved to S15.2, `security-blockers-guard` wiring moved to T15.6.5, T34.2.4 write scope, T32.2.4 to T32.2.6 merging with S32.3, the locked-file list (T15.2.6, readiness G6), "one contract delta" wording, the section 10 gate list, and the skill count in research.
- A seventh independent re-check found 8 further corrections, applied: T34.4.2 ordering after S15.6, the test-database migrate step (T34.2.0, T32.4.3), the bats, Behat and Schemathesis updates of T15.2.3 and T15.3.4, the T34.2.4 and T32.2.1 tenant wiring, the envelope tenant source, the S15.1 acceptance, the "two documented deltas" wording and T32.4.2.
- An eighth independent re-check found 9 further corrections, applied: the test-database steps of T34.2.0 (create and migrate on both environments), the load-test script defaults in T15.2.3, the Test DB row and research note, the envelope tenant parameter in T15.3.9 and T15.6.2, the test callers in T32.2.1, the make targets of T34.2.0, the T32.3.7 delta wording, the T34.4.2 order note and the order of these lines.

## Review round 3

Automated review and the independent follow-ups after the push of round 2.

- C1 (research, P3): the cache-refresh dedupe marker is a 60 s marker in the Redis-backed `cache.customer` pool (Valkey after the migration), not Valkey today; corrected in research, architecture section 2.2 and T15.3.8.
- C2 (architecture CS-8, P2): the purge could remove a claim for a message that Kafka can still replay. The replay horizon is now explicit: consumed topics keep 7 days (`kafka.topics[].retentionDays`), `CORE_IDEMPOTENCY_RETENTION_DAYS` defaults to 14 and must exceed it, a worker startup check and a values-schema rule enforce that, and offset resets beyond the horizon are an accepted operator action (CS-8, T15.3.8, T15.6.2).
- F1: T34.2.0 and T32.4.3 update the bats assertion for `ensure-test-services` and list `tests/CLI/bats/`.
- F2: T34.2.0 sets `doctrine.dbal.schema_filter` to exclude `processed_messages`, so `migrations-diff-check` stays empty.
- F3: T34.2.0 uses the `doctrine.orm` default entity manager beside the ODM document manager and lists `migrations/`.
- F4: T15.2.3 updates `BASE_URL` in `.env.test` and `apiScheme`/`apiPort` in `tests/Load/config.json.dist`.
- Independent re-check: T15.3.8 now adds `CORE_IDEMPOTENCY_LEASE_SECONDS`, `CORE_IDEMPOTENCY_RETENTION_DAYS` and `CORE_KAFKA_TOPIC_RETENTION_DAYS` to `.env` and `.env.test`, so its startup check has defaults before the chart of T15.6.2 sets them; `CORE_KAFKA_TOPIC_RETENTION_DAYS` is the largest consumed-topic retention; T15.3.5 also updates the `ensure-test-services` bats assertion.

Task count stays at 140.

## Review round 4 (PR #402)

Four findings on `epics.md`; each was checked against the code at HEAD, all were valid and all led to edits. Task, story, FR, NFR and ADR counts are unchanged.

| Comment    | Finding                                                                                                                                                                                  | Disposition                                                                                                                                                                                                                                                                                                                |
| ---------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 4817307701 | T21.1.1 replaces the only MongoDB service while `DBCheckSubscriber` still pings MongoDB through the `DocumentManager`, so the healthy-start acceptance cannot pass on a Mongo-free slice | Valid. The slice stays Mongo-free (CS-FR-18, T21.1.4 guard); T21.1.2 swaps the probe to a DBAL `SELECT 1` on the slice branch with its two `DBCheckSubscriberTest` files, T21.1.1 verifies only the `database` service, and the S21.1 acceptance names `/api/health` returning 204. `main` keeps ODM until S32.4 (T34.2.0) |
| 4817307709 | With `.env*` excluded from the image build, `composer dump-env prod` fails for lack of `.env`                                                                                            | Valid (`Dockerfile` runs it; the planned `.dockerignore` removes `.env`). T15.2.4 uses `composer dump-env prod --empty` (locked `symfony/flex` v2.11.0) and adds an image check that no `.env*` file remains                                                                                                               |
| 4817307712 | Removing the AWS SDK leaves the unit and integration `BrokerCheckSubscriberTest` importing `Aws\Sqs\SqsClient`                                                                           | Valid. T15.3.4 now replaces both test files in the same change (paths listed) and T15.3.1 is merged together with T15.3.4                                                                                                                                                                                                  |
| 4817307715 | `UlidType` stores BSON binary, so `mongoexport` and `bsondump` emit `$binary` and `$date` wrappers, not ULID strings                                                                     | Valid (`UlidType` returns `MongoDB\BSON\Binary`). T32.5.1 fixes the format as Extended JSON as emitted, T32.5.2 decodes the wrappers (unknown wrapper is an error), T32.5.4 builds the fixture from a real export, and the S32.5 acceptance checks ULIDs, references and dates                                             |

## Review round 5 (PR #402)

One finding on `epics.md`, valid as a wording issue; task, story, FR, NFR and ADR counts are unchanged.

| Comment    | Finding                                                                                   | Disposition                                                                                                                                   |
| ---------- | ----------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- |
| 4817333193 | T15.2.4 creates `.env.local.php` but its task text asks for an image with no `.env*` file | Valid. The task text now allows only that `.env.local.php`, with `APP_ENV` and `APP_DEBUG` as its only keys, matching the Verification column |

## Recommended Next Step

Review and merge this planning pull request, answer OQ-1 to OQ-3, and resolve OQ-5 before S15.3 merges; then implement in the order of `prd.md` section 5, one pull request at a time: S21.x slice on throwaway branches, then S15.1, S15.2, S34.1, S32.1.

## Proposed Issue Checklists

Issues hold only epics with sub-tasks. Paste each block into the named issue body.

### VilnaCRM-Org/core-service#401 (E15) Run core-service on Kubernetes

- [ ] S15.1 Security blockers gate
- [ ] S15.2 Remove Mercure, plain HTTP and secrets out of the image
- [ ] S15.3 Kafka, UUID v7 ids and the worker
- [ ] S15.4 Prometheus metrics and probe cleanup
- [ ] S15.5 Standalone Valkey and OpenFeature flags
- [ ] S15.6 Chart, values, Tilt and route file
- [ ] S15.7 Live store import (conditional)
- [ ] S15.8 Exposure ladder, dark promotion and budgets
- [ ] S21.1 PostgreSQL 19 compose and CI slice (core-service slice of E21)
- [ ] S21.4 `UlidRangeFilter` and cursor pagination slice (E21)
- [ ] S21.5 ORM paginator and prepared statements behind the Pooler, core-service slice (E21)
- [ ] S28.2c OpenFeature provider in FrankenPHP worker mode (core-service slice of E28)

### VilnaCRM-Org/core-service#398 (E32) Move core-service from Doctrine ODM to ORM on PostgreSQL

- [ ] S32.1 Behaviour-pinning tests for Customer
- [ ] S32.2 Entities and the first tenant-aware migration
- [ ] S32.3 Repositories, cursor pagination and `UlidRangeFilter`
- [ ] S32.4 ODM removal and green suites on PostgreSQL 19
- [ ] S32.5 Export, import and dual-read tooling
- [ ] S32.6 Data-migration rehearsal sign-off (conditional, human)

### VilnaCRM-Org/core-service#399 (E34) Shard-ready rules and Citus CI guard

- [ ] S34.1 Shard-ready rules
- [ ] S34.2 Single tenant filter (includes the ORM foundation task T34.2.0)
- [ ] S34.3 Citus CI guard
- [ ] S34.4 Scale-out path and thresholds

### VilnaCRM-Org/core-service#400 (E35) Roadmap: nested and dynamic per-tenant fields

- [ ] S35.1 Roadmap brief and acceptance (human)
- [ ] S35.2 JSONB attributes, field definitions and indexes
- [ ] S35.3 `AttributeFilter` and `AttributeOrderFilter`
- [ ] S35.4 Performance and shard checks

### Artifacts

- `specs/issue-401-k8s-migration/README.md`
- `specs/issue-401-k8s-migration/research.md`
- `specs/issue-401-k8s-migration/product-brief.md`
- `specs/issue-401-k8s-migration/prd.md`
- `specs/issue-401-k8s-migration/architecture.md`
- `specs/issue-401-k8s-migration/epics.md`
- `specs/issue-401-k8s-migration/implementation-readiness.md`
- `specs/issue-401-k8s-migration/run-summary.md`
