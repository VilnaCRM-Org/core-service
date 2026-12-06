# Issue 401 BMAD Planning Run

Bundle directory: `specs/issue-401-k8s-migration/` (follows `specs/issue-176-async-cache-refresh/` naming and depth).

Task: Plan the core-service part of the Kubernetes-native platform migration (epics E15 #401, E32 #398, E34 #399, E35 #400, plus the core-service slices of E21 and E28), grounded in the real code, from the approved org plan `specs/issue-307-k8s-native-platform/` in VilnaCRM-Org/bootstrap-infrastructure#311.

Scope guard: planning only. No production code, threshold, protected configuration or agent steering file (`AGENTS.md`, `CLAUDE.md`, `.claude/**`) was changed.

Plugin: `php-backend-sdlc` (`/sdlc-plan` planning stage and its `bmad-autonomous-planning` skill). Repository rules won over the plugin where they differ: this repository's `bmad-autonomous-planning` skill, `AGENTS.md` and the issue-176 bundle shape were followed. The repository has no `.claude/php-sdlc.yml` and no governance block in `CLAUDE.md`, so `/sdlc-setup` has not been run here; `validate-profile.sh` was therefore not run.

## Stage Execution Log

The repository skill asks for one subagent per BMALPH stage with `_bmad/` assets. `_bmad/` is not present in this checkout (it is created locally by `bmalph init` and git-ignored) and no subagent tool was available, so every stage was executed by the single worker, following the stage order and artifact contents of the skill. This differs from the skill's "one subagent per stage" rule and is recorded as a deviation.

| Phase                    | BMALPH command             | Artifact                      | Status                                                             |
| ------------------------ | -------------------------- | ----------------------------- | ------------------------------------------------------------------ |
| Research                 | `analyst`                  | `research.md`                 | Complete, direct synthesis from code and org plan                  |
| Product brief            | `create-brief`             | `product-brief.md`            | Complete                                                           |
| PRD                      | `create-prd`               | `prd.md`                      | Complete (38 FR, 13 NFR)                                           |
| Architecture             | `create-architecture`      | `architecture.md`             | Complete (10 ADRs, 11 risks)                                       |
| Epics and stories        | `create-epics-stories`     | `epics.md`                    | Complete (26 stories, 138 tasks)                                   |
| Implementation readiness | `implementation-readiness` | `implementation-readiness.md` | Self-review PASS with conditions; independent review NOT performed |

Validation rounds: research 1, brief 1, PRD 1, architecture 1, epics 1, readiness 1 self-review pass with 5 corrections (listed in `implementation-readiness.md` section 4). Independent opus review requested by the brief: not possible with the tools available to this worker; handed to the orchestrator.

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
| `prettier --config .prettierrc.yml --write` then `--check` on `specs/issue-401-k8s-migration/*.md`                             | All files use Prettier code style (prettier 3.8.1)                                                                                   |
| `make docs-check`                                                                                                              | `docs-check: validated 21 required documents and local Markdown links`                                                               |
| Trailing-whitespace grep over the bundle                                                                                       | None                                                                                                                                 |
| markdownlint (super-linter `VALIDATE_MARKDOWN`)                                                                                | Not run: tool not installed locally; CI super-linter step is `continue-on-error` and auto-fixes Prettier                             |
| `make ci`, unit, integration, Behat, Infection, Psalm, PHPInsights, Deptrac                                                    | Not run: no code changed; Docker stack not started for a documentation-only change                                                   |

## Artifact Checksums (sha256, taken after formatting; `run-summary.md` cannot hash itself)

| File                          | sha256                                                             |
| ----------------------------- | ------------------------------------------------------------------ |
| `README.md`                   | `6289d9d658b0fd58ef2f3a7ca0cc9563cbdea90749283a8a43a3ce0689e67c3d` |
| `research.md`                 | `ff74244eec2086ffdf5a59d42cbfe46632a22ec04d307df37694435be6a0b53f` |
| `product-brief.md`            | `928a93267b28d30892b1ad0f493851bffadaa721441825664220e2276e02d64e` |
| `prd.md`                      | `1e86062e771b41945bfd215f63f281916eb3cb5d8c9371c927680330ffc5460e` |
| `architecture.md`             | `7372ce18dde392997506d291ede95f6d197293cc869e4d893ec2213696000a40` |
| `epics.md`                    | `e7748c7281587db4f0667021c0469e9aa7095a64e6741ac973553b999e1a20a9` |
| `implementation-readiness.md` | `141b77606d2bdf60b17ad6003cdc7c091b673965b6afb971aeb54358726953f3` |

## Open Questions, Warnings, Blockers

- Independent readiness review done on 2026-12-06 (`implementation-readiness.md` section 6): READY WITH CONDITIONS, 0 blocking, 7 major (4 fixed, 1 accepted, 2 open), 12 minor findings; conditions C1 to C4 gate S15.4, S15.6, S21.6 and S21.5.
- OQ-1 (tenant source, gateway contract) and OQ-2 (who writes reference data) need answers before S34.2 and S32.2.
- OQ-3 (malformed cursor is 4xx) is the one planned contract delta; product confirmation needed before S32.3.
- OQ-5 (topic and event schema names, `#397` notification events) must be agreed with the platform event-envelope contract before S15.3 merges.
- Blocker for exposure, not for planning: #330, #332, #335, #343, #344 are open.
- Org-text note: the strategy cites #327 for "secrets out of the image"; the issue is titled "signed, multi-arch, reproducible image". Both halves are planned.
- Git note: the brief asked for a commit trailer naming Claude Opus 5.5; the session attribution rule in force for this run names Claude Sonnet 5.5, which is what the commit carries.

## Recommended Next Step

Review and merge this planning pull request, answer OQ-1 to OQ-3, then implement in the order of `prd.md` section 5, one pull request at a time: S21.x slice on throwaway branches, then S15.1, S15.2, S34.1, S32.1.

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
