# TASK Board

## Routing index

Read only current human decisions and active work below; otherwise the first ready TASK.
Use [lightweight routing](../CONVENTIONS.md#lightweight-work-routing) for validation and evidence limits.
[Wayfinder status and frontiers](../wayfinder/README.md) answer the decision-routing question.
Use the [Roadmap](../ROADMAP.md) and current handoffs for planning phases; do not infer full decomposition from closed maps.
Read the referenced current section, not the full historical record. Missing handoff/phase needs owner input.

Execution view for Fight Common. TASK records own status, dependencies, priority (`order`), and PR links.
Refresh generated rows with `./bin/planning-check --write`. A PR link does not assert merge or deployment.
[Shared handoffs](../agents/shared-workflows.md#handoffs) select the next stage from actual evidence. Implemented
TASKs awaiting independent Review/QA remain active, not done; historical terminal records retain their old meaning.

## What's next?

For `/ask-matt` or an unqualified "What's next?", report the current Human Action or Needs Info decision and the
active TASK. Otherwise return the first executable TASK in Ready Frontier. Do not select by ID alone.

<!-- planning:next -->
| Route | TASK | Title | Status | Blocked by |
|---|---|---|---|---|
| Needs Info | [TASK-00342](00342-TASK.md) | Adopt shared Docker resource lifecycle management in Fight Common | needs-info | — |
| Needs Info | [TASK-00338](00338-TASK.md) | Retire the Fight Common file backlog at hosted activation | needs-info | — |
| Needs Info | [TASK-00345](00345-TASK.md) | Qualify Fight Common lifecycle with the v3 ingress supplier | needs-info | [TASK-00342](00342-TASK.md) |
| Ready Frontier | [TASK-00344](00344-TASK.md) | Remove Fight Common's standalone PHP download | ready-for-agent | — |
<!-- /planning:next -->

This summary and the [Roadmap execution handoff](../ROADMAP.md#current-task-handoff) derive from the same TASK
records as the sections below. Inspect each selected TASK's current handoff and independent evidence to choose
its workflow stage; metadata alone does not establish Review, QA or delivery. Do not add competing current-status
prose here. Historical completion and delivery evidence remain in the owning TASK records.

<!-- planning:board -->
## Active Work

| Order | TASK ID | Title | Parent TICKET | Status | Blocked by | PR |
|---|---|---|---|---|---|---|
| None | — | — | — | — | — | — |

## Ready Frontier

| Order | TASK ID | Title | Parent TICKET | Status | Blocked by | PR |
|---|---|---|---|---|---|---|
| — | [TASK-00344](00344-TASK.md) | Remove Fight Common's standalone PHP download | — (standalone chore) | ready-for-agent | — | — |
| — | [TASK-00347](00347-TASK.md) | Correct planning templates and consolidate Board routing | — (standalone chore) | ready-for-agent | — | — |
| — | [TASK-00348](00348-TASK.md) | Shorten contributor setup and keep recovery procedures on demand | — (standalone chore) | ready-for-agent | — | — |
| — | [TASK-00349](00349-TASK.md) | Shorten consumer migration guidance and pilot simpler Atlas navigation | — (standalone chore) | ready-for-agent | — | — |

## Waiting

| Order | TASK ID | Title | Parent TICKET | Status | Blocked by | PR |
|---|---|---|---|---|---|---|
| None | — | — | — | — | — | — |

## Needs Info

| Order | TASK ID | Title | Parent TICKET | Status | Blocked by | PR |
|---|---|---|---|---|---|---|
| 1 | [TASK-00342](00342-TASK.md) | Adopt shared Docker resource lifecycle management in Fight Common | — (standalone chore) | needs-info | — | — |
| — | [TASK-00338](00338-TASK.md) | Retire the Fight Common file backlog at hosted activation | — (standalone chore) | needs-info | — | — |
| — | [TASK-00345](00345-TASK.md) | Qualify Fight Common lifecycle with the v3 ingress supplier | — (standalone chore) | needs-info | [TASK-00342](00342-TASK.md) | — |

## Human Action

| Order | TASK ID | Title | Parent TICKET | Status | Blocked by | PR |
|---|---|---|---|---|---|---|
| None | — | — | — | — | — | — |

## Needs Triage

| Order | TASK ID | Title | Parent TICKET | Status | Blocked by | PR |
|---|---|---|---|---|---|---|
| None | — | — | — | — | — | — |

## Recently Closed

| Order | TASK ID | Title | Parent TICKET | Status | Blocked by | PR |
|---|---|---|---|---|---|---|
| 1 | [TASK-00335](00335-TASK.md) | Retire isolated library builds outside the shared PHP mount | — (standalone chore) | done | — | [PR #481](https://github.com/johnnickell/fight-common/pull/481) |
| 1 | [TASK-00341](00341-TASK.md) | Let Common finish beside a missing unrelated Docker bind | — (standalone bug) | done | — | [PR #487](https://github.com/johnnickell/fight-common/pull/487) |
| 1 | [TASK-00343](00343-TASK.md) | Patch Fight Common build and CI PHP to 8.5.14 | — (standalone chore) | done | — | [PR #496](https://github.com/johnnickell/fight-common/pull/496) |
| 2 | [TASK-00339](00339-TASK.md) | Check direct parser coverage before the full build | — (standalone chore) | done | — | [PR #488](https://github.com/johnnickell/fight-common/pull/488) |
| 4 | [TASK-00337](00337-TASK.md) | Keep Fight Common run evidence in its owning workspace | — (standalone chore) | done | — | [PR #495](https://github.com/johnnickell/fight-common/pull/495) |
| — | [TASK-00336](00336-TASK.md) | Record 2.0 support and establish its maintenance branch | — (standalone chore) | done | — | [PR #483](https://github.com/johnnickell/fight-common/pull/483) |
| — | [TASK-00340](00340-TASK.md) | Reconcile historical Fight Common run evidence | — (standalone chore) | done | — | [PR #497](https://github.com/johnnickell/fight-common/pull/497) |
| — | [TASK-00346](00346-TASK.md) | Shorten agent guidance and clarify checkout selection | — (standalone chore) | done | — | [PR #499](https://github.com/johnnickell/fight-common/pull/499) |
<!-- /planning:board -->

## Wayfinder

Consult the [map index](../wayfinder/README.md) for current charting state. A map's authored Frontier identifies
the next decision; a closed map does not create a new implementation commitment.

## History

Completed planning remains in the [TASK archive](archive/README.md). The [migration map](../MIGRATION.md) resolves
old IDs and paths. Archive records only on an explicit request.
