# Issue 401 core-service Kubernetes Migration Planning Specs

Repository-scoped BMAD planning bundle for the core-service part of the Kubernetes-native platform migration. The organisation-wide plan is `specs/issue-307-k8s-native-platform/` in VilnaCRM-Org/bootstrap-infrastructure#311 (migration strategy v1.0, approved 2026-12-06). This bundle refines only what core-service owns.

## Epics Owned

| Epic | GitHub issue                              | Title                                                              |
| ---- | ----------------------------------------- | ------------------------------------------------------------------ |
| E15  | VilnaCRM-Org/core-service#401             | Run core-service on Kubernetes                                     |
| E32  | VilnaCRM-Org/core-service#398             | Move core-service from Doctrine ODM to ORM on PostgreSQL           |
| E34  | VilnaCRM-Org/core-service#399             | Shard-ready rules and Citus CI guard                               |
| E35  | VilnaCRM-Org/core-service#400             | Roadmap: nested and dynamic per-tenant fields                      |
| E21  | VilnaCRM-Org/bootstrap-infrastructure#324 | Core-service slice of the Doctrine ORM spike (S21.1, S21.4, S21.5) |
| E28  | org epic E28                              | Core-service slice of the feature-flag spike (S28.2 consumer)      |

## Artifacts

- [Research](research.md)
- [Product Brief](product-brief.md)
- [PRD](prd.md)
- [Architecture](architecture.md)
- [Epics and Stories](epics.md)
- [Implementation Readiness](implementation-readiness.md)
- [Run Summary](run-summary.md)

## Scope

These specs are planning-only. They do not implement the migration and change no production code, quality threshold, protected configuration or steering file.
