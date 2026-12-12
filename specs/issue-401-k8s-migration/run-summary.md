# Issue 401 BMAD Planning Run

Bundle directory: `specs/issue-401-k8s-migration/` (follows `specs/issue-176-async-cache-refresh/` naming and depth).

Task: Plan the core-service part of the Kubernetes-native platform migration (epics E15 #401, E32 #398, E34 #399, E35 #400, plus the core-service slices of E21 and E28), grounded in the real code, from the approved org plan `specs/issue-307-k8s-native-platform/` in VilnaCRM-Org/bootstrap-infrastructure#311.

Scope guard: planning only. No production code, threshold, protected configuration or agent steering file was changed.

Planning skill: this repository's `bmad-autonomous-planning`. Repository rules won where they differ from any generic guidance: `AGENTS.md` and the issue-176 bundle shape were followed. The repository has no software-delivery profile file, so no profile validation was run.

## Stage Execution Log

The repository skill asks for one separate pass per BMALPH stage with `_bmad/` assets. `_bmad/` is not present in this checkout (it is created locally by `bmalph init` and git-ignored) and no way to run separate passes was available, so every stage was executed by the single worker, following the stage order and artifact contents of the skill. This differs from the skill's "one separate pass per stage" rule and is recorded as a deviation.

| Phase                    | BMALPH command             | Artifact                      | Status                                                                                                                                                                                                                                                                                                          |
| ------------------------ | -------------------------- | ----------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Research                 | `analyst`                  | `research.md`                 | Complete, direct synthesis from code and org plan                                                                                                                                                                                                                                                               |
| Product brief            | `create-brief`             | `product-brief.md`            | Complete                                                                                                                                                                                                                                                                                                        |
| PRD                      | `create-prd`               | `prd.md`                      | Complete (49 FR, 18 NFR; 38 and 13 before the parity amendment)                                                                                                                                                                                                                                                 |
| Architecture             | `create-architecture`      | `architecture.md`             | Complete (16 ADRs, 16 risks; 12 and 11 before the amendment)                                                                                                                                                                                                                                                    |
| Epics and stories        | `create-epics-stories`     | `epics.md`                    | Complete (30 stories, 168 tasks; 26 and 140 before the amendment)                                                                                                                                                                                                                                               |
| Implementation readiness | `implementation-readiness` | `implementation-readiness.md` | Self-review PASS with conditions. The independent review (section 6) covers only the content before the parity amendment; the amendment (section 8) was independently reviewed in four rounds and approved; the hosting alignment of 2026-12-12 (section 9) had four independent reviews; the last two approved |

Validation rounds: research 1, brief 1, PRD 1, architecture 1, epics 1, readiness 1 self-review pass with 5 corrections (listed in `implementation-readiness.md` section 4). The self-review ran in this worker. The independent review requested by the brief was completed separately by a reviewer that did not write the bundle on 2026-12-06, on the content before the parity amendment; its findings and conditions C1 to C4 are in `implementation-readiness.md` section 6. The parity amendment of 2026-12-07 was independently reviewed in four rounds and approved (`implementation-readiness.md` section 8).

## Skill Triage

Verdicts follow the skill-triage rule: every skill gets EXECUTE with evidence or NOT APPLICABLE with a reason. The run changes only Markdown under `specs/`.

### Repository skills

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

### Additional skills

Skills with the same name as a repository skill follow the repository version (rule: repository rules first) and share its verdict above.

| Skill                                                                                                                                                                                                                                        | Verdict        | Evidence or reason                                                                                                                               |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| bmad-autonomous-planning, cache-management, code-organization, database-migrations, documentation-sync, implementing-ddd-architecture, load-testing, observability-instrumentation, openapi-development, quality-standards, testing-workflow | EXECUTE        | Same as the repository skill of the same name (above)                                                                                            |
| api-platform-crud, ci-workflow, code-review, complexity-management, deptrac-fixer, documentation-creation, query-performance-analysis, structurizr-architecture-sync                                                                         | NOT APPLICABLE | Same reason as the repository skill of the same name (above)                                                                                     |
| bmad-fr-nfr-review-gate                                                                                                                                                                                                                      | NOT APPLICABLE | Post-implementation gate; nothing is implemented. Required for each implementation story (`BMAD_REVIEW_SPEC_PATH=specs/issue-401-k8s-migration`) |
| clean-architecture-llm                                                                                                                                                                                                                       | NOT APPLICABLE | No LLM-backed module is part of the scope                                                                                                        |
| security-audit                                                                                                                                                                                                                               | NOT APPLICABLE | No code changed; the five security blockers are separate issues and are only consumed as a gate (S15.1)                                          |

## Commands Run

| Command                                                                                                                        | Result                                                                                                                                                                                                                                      |
| ------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `git status`, `git branch -a` in `/home/user/core-service`                                                                     | The working branch exists locally and on origin with no commit beyond `main` (HEAD `8304100`); reused                                                                                                                                       |
| `gh api repos/VilnaCRM-Org/core-service/issues/{n}` (read only) for 330, 332, 335, 343, 344, 355, 327, 396, 398, 399, 400, 401 | All open; titles recorded in `research.md`; no write call                                                                                                                                                                                   |
| `prettier --write` then `--check` on `specs/issue-401-k8s-migration/*.md` from the repository root (uses `.prettierrc.yml`)    | All files use Prettier code style (prettier 3.8.1), run again after the parity amendment and after review round 6                                                                                                                           |
| `make docs-check`                                                                                                              | `docs-check: validated 21 required documents and local Markdown links`                                                                                                                                                                      |
| Word-bounded greps, line-length and dependency-cycle scripts over the bundle (hosting alignment)                               | No target-state AWS reference; no banned word; no odd indentation; no new prose line above 400 characters (padded table rows and lines that were already longer are kept as before); the same cross-reference pairs as before, no new cycle |
| Trailing-whitespace grep over the bundle                                                                                       | None                                                                                                                                                                                                                                        |
| markdownlint (super-linter `VALIDATE_MARKDOWN`)                                                                                | Not run: tool not installed locally; CI super-linter step is `continue-on-error` and auto-fixes Prettier                                                                                                                                    |
| `make ci`, unit, integration, Behat, Infection, Psalm, PHPInsights, Deptrac                                                    | Not run: no code changed; Docker stack not started for a documentation-only change                                                                                                                                                          |

## Artifact Checksums (sha256, taken after formatting; `run-summary.md` cannot hash itself)

| File                          | sha256                                                             |
| ----------------------------- | ------------------------------------------------------------------ |
| `README.md`                   | `0b48b0f814e79ba3422a8a0cd30df0d9742e9d600406068cf46d0808dbed3fcb` |
| `research.md`                 | `62e6b26c3a84d39e1df17f6470c11b4c437595679e37bbd827779d4acff44bcf` |
| `product-brief.md`            | `e36f6eccce758bf9e15eac88d789f5f0d643191561c59699d09e29d29f959a73` |
| `prd.md`                      | `9eff9674363dfcd035dc9573cd00f30078bd35fe735fa6f0f5e3db6e138b6c7c` |
| `architecture.md`             | `eb7a6c5937ff08e4834dbd1fd4ff2257595f0aca44aee840bb0692bd8d3cb26b` |
| `epics.md`                    | `d1c96a253e2af08d7625c3a1e4d2a361845f72036b4876d83f030fe39afa183c` |
| `implementation-readiness.md` | `7095a3382148e23978f287b505bd358cdfed5e8ba458c3549e6596614c2f48e3` |

## Open Questions, Warnings, Blockers

- Independent readiness review of 2026-12-06 (`implementation-readiness.md` section 6, content before the parity amendment): READY WITH CONDITIONS, 0 blocking, 7 major (4 fixed, 1 accepted, 2 open), 12 minor findings. Conditions C1 to C4 were decided on 2026-12-06 and applied (section 8.3 of the readiness check). The parity amendment of 2026-12-07 was independently reviewed in four rounds and approved (`implementation-readiness.md` section 8).
- OQ-1 (tenant source, gateway contract) and OQ-2 (who writes reference data) need answers before S34.2 and S32.2.
- OQ-3 is decided (2026-12-06): a malformed cursor returns 400. It is one of the planned contract deltas (the other is the 409 of T32.2.4); snapshots and changelog are updated in T21.4.7.
- OQ-5 (topic and event schema names, `#397` notification events) must be agreed with the platform event-envelope contract before S15.3 merges.
- Blocker for exposure, not for planning: #330, #332, #335, #343, #344 are open.
- Org-text note: the strategy cites #327 for "secrets out of the image"; the issue is titled "signed, multi-arch, reproducible image". Both halves are planned.

## Review round 1 (automated review, PR #402)

Review rounds 1 to 5 (the sections titled "Review round 1" to "Review round 5") and the independent re-checks named in them cover the bundle as it stood before the parity amendment of 2026-12-07 (the section "Parity Amendment (2026-12-07)"); none of them reviewed the amendment.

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

## Review round 2 (automated review, PR #402)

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

## Parity Amendment (2026-12-07)

Trigger: the org plan added the parity decisions P-D1 to P-D10 after an audit of the shared infrastructure template (50 rows) and the pull request lanes of this repository. This section records what the amendment changed. Its checks are in `implementation-readiness.md` section 8. **An independent review blocked the first version of the amendment; after three rounds of fixes it approved the amendment on 2026-12-07.**

### Changes

| Area              | Change                                                                                                                                                                                                                                                                                                                                                      |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Requirements      | CS-FR-39 to CS-FR-49 (publish precondition, TEST verify Job, prod post-sync smoke, probes and nightly suites, lane binding, alerts, dashboard and runbooks, render and k3d install, chart guards, labels, pin rule and template sync, migration through `-rw`); CS-NFR-14 to CS-NFR-18 (parity, fail closed, gate duration, alert hygiene, read-only smoke) |
| Decisions         | ADRs CS-13 (three-layer CD test gate), CS-14 (`make ci-release` and the subset rule), CS-15 (read-only prod smoke), CS-16 (stateless chart); CS-4 label, CS-5 `-rw`, CS-6 Accepted; risks CR-12 to CR-16; open questions OQ-8 to OQ-11                                                                                                                      |
| Org decisions     | C1 sidecar exporter, C2 measure then one Deployment, C3 (product owner, 2026-12-06) S32.5 and S32.6 deferred, C4 `-rw`, OQ-3 400 for a malformed cursor; P-D6, P-D7, P-D9 applied, P-D1 to P-D5, P-D8 and P-D10 traced in `prd.md` section 8.3                                                                                                              |
| Stories added     | S15.9 (org story, 6.5 d here against 3 d in the org plan), S15.10 (3.5 d), S15.11 (4 d), S15.12 (2 d); the last three are repository stories that the org plan does not list                                                                                                                                                                                |
| Stories changed   | S15.6 (T15.6.2, T15.6.5, T15.6.7), S15.8 (T15.8.2 to T15.8.5, new T15.8.6, 3.5 d), S15.1, S15.3 (T15.3.4, T15.3.5, T15.3.10), S15.4 (T15.4.2, T15.4.6), S21.4 (T21.4.5, new T21.4.7, 3.5 d with S21.5), S21.5 (new T21.5.5), S32.3 and S32.5 and S32.6 wording                                                                                              |
| Parity trace      | `prd.md` section 8: 14 weaker or GAP rows mapped (12 to a core-service task, 2 residual), 36 other rows bound, decisions P-D1 to P-D10 traced                                                                                                                                                                                                               |
| Counts            | Stories 26 to 30; tasks 140 to 168; FR 38 to 49; NFR 13 to 18; ADRs 12 to 16; risks 11 to 16; open questions 7 to 11                                                                                                                                                                                                                                        |
| Effort            | Repository plan 89.5 d against 75 d in the org plan: E15 39.5 d against 26 d, the slices of E21 and E28 10 d against 9 d                                                                                                                                                                                                                                    |
| Files not changed | No production code, locked configuration, threshold or steering file                                                                                                                                                                                                                                                                                        |

Follow-up fix made after the approved review: the TEST Rollout is now blue-green with `prePromotionAnalysis` and a `previewService` (a canary `setCanaryScale` is invalid without `trafficRouting`), with fail-closed deadline, `failureLimit` and URL checks. An independent re-review on 2026-12-07 approved this fix after its findings were applied. Promotion in TEST waits for the `prePromotionAnalysis` and is automatic. The library chart renders the strategy from `rollout.strategy`, with `blueGreen` allowed only in TEST and `canary` only in prod. Lanes that did not run are reported as `not run`, and `restartPolicy: Never` is set on the verify pod and the prod smoke Job pod.

### Org follow-ups (points the org plan has to take over)

1. S15.9 is 3 d in the org plan and 6.5 d here; S15.10 to S15.12 (9.5 d) and T15.8.6 are not in the org plan, so the E15 total differs (39.5 d against 26 d).
2. TEST is blue-green with `prePromotionAnalysis`, as org S36.2 says (T15.9.5); prod is the replica-ratio canary 25, 50, 100 (T15.9.9).
3. The org publish workflow must accept a second image (the verify image) and carry its digest in `release.yaml`.
4. Org S36.15 has no lane for the core-service audit line (T15.4.6).
5. The third acceptance criterion of org S32.5 (seed-data rehearsal) conflicts with the deferral of S32.5 (decision C3).
6. Org S36.41 excludes core-service by default; OQ-10 asks whether the reviewer gate applies to prod promotion.
7. The org dependency list of S15.6 lacks S15.10, and that of S15.8 lacks S15.12 (the org S15.8 already names S15.9 and S36.44).
8. The AWS k6 harness (`tests/Load/aws-*`) is an open follow-up under strategy 10.6 (replace it with in-cluster k6 or retire it), kept until that change lands (org epic E30). Superseded text: it was first recorded as kept until org S30.3 decides keep or drop; S30.3 does not cover core-service.
9. The gate budgets of CS-NFR-16 (90, 15, 5 and 15 minutes) are proposals and unmeasured.
10. OQ-8 (the smoke principal) needs the gateway and IAM contract before the prod probes and the gateway-route check can be switched on; until then the prod smoke calls the canary Service directly and no flag step goes above the QA cohort. The TEST Jobs need a sealed `verify-principal`.
11. S36.2 verify Job runs lanes as ordered init containers (Argo runs the templates and metrics of a `prePromotionAnalysis` concurrently, so core-service orders the lanes inside one Job).
12. The `vilna-service` library chart (S7.11) must render `spec.strategy` from values and support blue-green with `prePromotionAnalysis`.
13. Org S36.5 (nightly suites) covers frontends only; `nightly.yml` is self-contained here.
14. The residuals (CS-NFR-14, readiness 8.4, OQ-10) are pending owner sign-off in org S0.13.

### Proposed issue checklist detail for the new stories

Paste under the S15.9 to S15.12 lines of the E15 checklist if tasks are wanted in the issue.

- [ ] S15.9 (11 tasks): verify image, deployed Behat smoke, deployed Schemathesis, deployed k6 smoke and budget, chart wiring, reports and status, fault drill, prod smoke Job, canary step and rollback proof, alerts and dashboard, runbooks and security checklist
- [ ] S15.10 (4 tasks): `make ci-release` and `contract-snapshot-check`, lane contract test, pin rule and template sync, lane table and required checks
- [ ] S15.11 (6 tasks): `make chart-render`, k3d install, RBAC cases, stateless guard and destructive-migration rule, owner and cost labels, migration connection test
- [ ] S15.12 (4 tasks): synthetic probes, nightly workflow, nightly issue handling, probe fault case

## Review round 6 and hosting alignment (PR #402)

### Automated review 6310841803

Three findings, each checked against the bundle; all were valid and all led to edits. Story, task, FR, NFR, ADR, risk and open-question counts are unchanged.

- 4896961458 (P2), `architecture.md` section 6, `networkPolicy`: the egress list omitted the CNPG `-rw` service that the PreSync migration Job reaches through `core-db-migrate`. Disposition: valid.
  The list now says that the Job reaches only `-rw`, and the new section 6.1 gives one rule set per workload class: api, workers and CronJobs (Pooler, Kafka, Valkey, flag relay, DNS), the migration Job (`-rw` only), the TEST verify Job (the preview pods and the worker sidecar port) and the prod smoke Job (the canary or api pods).
- 4896961458, continued: default deny is kept, no pod carries the external egress label, and T15.6.2, T15.6.7, T15.11.6 and CS-FR-49 carry the matching values and helm-unittest cases.
- 4896961454 (P2), `run-summary.md` stage log row and "Recommended Next Step": both said that the parity amendment still needs an independent review. Section 8 of `implementation-readiness.md` (result paragraph, reviewer paragraph and 8.6) records four independent rounds and an approval, so the finding is valid. Both places now say so, and the one self-checked part is the hosting alignment below.
- 4896961461 (P3), review-round cross-reference above "Review round 1": the text said "this section and the next three", which skipped round 5. Disposition: valid. It now reads "Review rounds 1 to 5" and names the real headings.

### Hosting alignment (org plan v1.3, decision of 2026-12-12)

Trigger: strategy section 10.6 of the org plan (issue #307) replaces the AWS hosting target with one HA k3s cluster of three Contabo nodes in the EU, Cloudflare in front, and different Kafka and Valkey topologies in test and prod. `implementation-readiness.md` section 9 holds the checks.

- A grep of the bundle for the retired services (EKS, EC2, ALB, NLB, CloudFront, Route 53, EBS, RDS, ElastiCache, MSK, ECR, eu-central-1, S3, SQS, SNS) finds no target-state reference. The remaining hits are legacy-state text (marked as legacy) and org story ids such as S3.8.
- New `architecture.md` section 2.3: environment table (namespaces, replicas, PostgreSQL, Kafka, Valkey), edge and client address, certificates and storage, backups, rehearsal node, remaining AWS (none for core-service), multi-arch images.
- Kafka per environment: replication factor 3 and 2 in-sync replicas in prod, 1 and 1 in test, `acks=all` (CS-FR-7, `architecture.md` section 4, T15.3.2, T15.6.2). Valkey per environment: Sentinel-aware DSN in prod, plain DSN in test (CS-FR-13, T15.5.1, T15.5.2, the S15.5 acceptance).
- Client address: the gateway writes `X-Forwarded-For`, core-service trusts only the gateway, `TRUSTED_PROXIES` is the pod CIDR (CS-1, T15.2.1, T15.6.2). Namespaces `core-service` and `core-service-test` (CS-FR-15). Backups are pgBackRest to R2 with a weekly restore drill (P-D8 row, T15.8.6); Kafka has no backup.
- Choices taken where the brief left them open (recommended or most conservative option):
  reads retry once after a failover and writes surface the error (CS-5, T21.5.3);
  the values schema rejects a replication factor above the broker count (section 4); Sentinel host names, the set name, the CNPG primary pod selector and the pod CIDR stay platform values and are not invented here (readiness 9.3); no core-service pod gets external egress.
- Org follow-up: the org plan has to publish the Sentinel hosts, set name and port 26379 of `valkey` (the egress template lists 6379 and 16379), the node IPs for the verify rule on 6443, the primary-role pod selector of the CNPG cluster and the pod CIDR.
- No independent review has covered the hosting alignment. No threshold, protected file or steering file changed.

### Review round 6, pass 2

An independent review blocked the hosting alignment of round 6. Every finding was checked and applied; counts are unchanged.

- Verify Job egress: T15.9.2 checks the worker Deployment through the kube-apiserver, which default deny blocked. The verify row of `architecture.md` section 6.1 now allows the node IPs on TCP 6443 (a platform value), and the Kafka-offset fallback was dropped from T15.9.2. T15.6.7, T15.11.6 and readiness 9.2 check 3 match.
- Section 6.1 gained rows for `kafka-provision` (brokers on 9093 only, policy of the `kafka` namespace) and for the prod `route-register` analysis (the `iam-control` management API only); T15.6.7 and T15.9.9 carry the helm-unittest cases.
- Worker ingress on the sidecar port 9464 is a separate line (`observability` and the verify Job). The verify and smoke rows name the pod labels of `previewMetadata` and `canaryMetadata` and the gateway listener port.
- Readiness section 7 is marked superseded by section 9, the former 8.5 bullet moved to the new 9.3, the P-D7 rows cite ADR-45 and strategy 10.6, and the long lines of the readiness result paragraph and of this file were split.
- The AWS k6 harness is named as the one AWS-dependent development tool (architecture 2.3, brief, research). The nodes are x86-64 and arm64 is a portability proof, not a cluster gate. T15.2.1 gives `TRUSTED_PROXIES` a private-range default for local runs.
- That pass was followed by a further independent review that approved the hosting alignment.

### Review round 6, pass 3

The independent review blocked pass 2. Every finding was checked and applied; counts are unchanged.

- `route-register` calls `PUT /api/route-configurations/{host}` on the `iam-control` management API in the `api-gateway` namespace (port 8081 today, a platform value), not on the gateway internal port 9090, which admits only `iam-control` and gateway pods. The row in `architecture.md` section 6.1, readiness 9.3 and the pass 2 entry are corrected; no task text named 9090.
- The gateway admits its listener on 8443 only from `edge` and its own smoke pods, so readiness 9.3 records that after OQ-8 its ingress policy must admit the core-service smoke Job.
- The `tests/Load/aws-*` harness is no longer attributed to org S30.3, which covers user-service and api-gateway-service only. It is recorded as an open follow-up under strategy 10.6 (replace by in-cluster k6 or retire), kept until that change lands, owned by org epic E30 (architecture 2.3, brief, research, readiness 9.3).
- The multi-arch bullet cites org ADR-46 beside strategy 3.4.
- The older mentions of S30.3 for the harness (parity trace TPL-P-26, readiness 8.5, the org follow-up list, the Makefile bullet and T15.3.4) now use the same wording; the S30.3 references for the live-store inventory (S32.5, S32.6) are unchanged.

## Review round 7 (PR #402)

Four findings on the pushed head; all were checked and led to edits. Counts are unchanged.

- 4897253661 (P2), `TRUSTED_PROXIES` as the pod CIDR lets any admitted pod spoof `X-Forwarded-For`. Valid as a residual. The text now matches the trust model of the org plan (strategy 3.6) and the residual recorded in user-service: the trust rests on the NetworkPolicy that admits ingress only from `api-gateway`, `observability` and the service's own verify and smoke Jobs.
- 4897253661, continued: the residual that those Jobs can present any `X-Forwarded-For` is accepted (they are the service's own test Jobs); a gateway-only CIDR or a signed header is a possible org follow-up. `architecture.md` section 2.3 and T15.2.1 say exactly this, and T15.2.1 adds a PHPUnit case and the ingress case of T15.6.7.
- 4897253656 (P2), hosting check row 1 of the readiness file was too absolute. Valid. The row now names the exceptions, and a note below the table lists the legacy-state text, the documented remaining platform resources and the open harness follow-up.
- 4897253666 (P3), the readiness result paragraph, section 9, the new 9.4 verdict and the next step said that the hosting alignment still needs review. Valid: it was reviewed independently three times and the last review approved it. Those places are updated.
- 4897253664 (P3), the brief header lacked the 2026-12-12 revision. Valid; added.
- Follow-up nits from the fourth independent review: the review status now reads four independent reviews, the last two approving (readiness result, section 9 header and verdict, and the readiness row above); T15.2.1 names its PHPUnit test file `tests/Integration/TrustedProxiesTest.php` and runs it through `make integration-tests`.

## Recommended Next Step

Review and merge this planning pull request, answer OQ-1, OQ-2 and OQ-8 to OQ-11, and resolve OQ-5 before S15.3 merges;
the parity amendment (section 8) and the hosting alignment (section 9) are independently reviewed and approved,
then implement in the order of `prd.md` section 5, one pull request at a time: S21.x slice on throwaway branches, then S15.1, S15.10, S15.2, S34.1, S32.1.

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
- [ ] S15.9 Post-deploy gate and operability pack for core-service (org S15.9)
- [ ] S15.10 Publish precondition and lane binding (repository story)
- [ ] S15.11 Chart parity controls (repository story)
- [ ] S15.12 Probes and nightly suites (repository story)
- [ ] S21.1 PostgreSQL 19 compose and CI slice (core-service slice of E21)
- [ ] S21.4 `UlidRangeFilter` and cursor pagination slice (E21)
- [ ] S21.5 ORM paginator and prepared statements behind the Pooler, core-service slice (E21)
- [ ] S28.2c OpenFeature provider in FrankenPHP worker mode (core-service slice of E28)

### VilnaCRM-Org/core-service#398 (E32) Move core-service from Doctrine ODM to ORM on PostgreSQL

- [ ] S32.1 Behaviour-pinning tests for Customer
- [ ] S32.2 Entities and the first tenant-aware migration
- [ ] S32.3 Repositories, cursor pagination and `UlidRangeFilter`
- [ ] S32.4 ODM removal and green suites on PostgreSQL 19
- [ ] S32.5 Export, import and dual-read tooling (deferred, decision C3)
- [ ] S32.6 Data-migration rehearsal sign-off (conditional, human, deferred with S32.5)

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
