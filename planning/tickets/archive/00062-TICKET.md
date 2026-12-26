---
id: TICKET-00062
epic: EPIC-00015
title: Run builds and manage local runtimes without host Python
status: done
---

# Run builds and manage local runtimes without host Python

## Problem statement

Build setup, locks, receipt verification and guarded Docker/worktree operations depend on Python running on the host. They need access to the host's exact checkout and native resource state, so moving them into the package service would change their safety boundary.

## Solution and boundaries

Migrate Common-owned host tooling to PHP, including build and runtime helpers, the host parts of the quality and docs wrappers, and standalone coding-standard qualification. Prefer compatible PHP on the host; otherwise reuse an explicitly prepared, pinned, checksum-verified host PHP bootstrap. Without either, stop with the setup command. Do not download on ordinary command invocation or expose the Docker socket to a PHP container. Keep existing container-run quality work in its owning runtime. Coordinate PHP compatibility and checkout selection with [TICKET-00061](00061-TICKET.md). Release-specific helpers belong to [TICKET-00064](00064-TICKET.md).

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Maintainer or CI runs the gate | `./bin/build`, `./bin/build --force`, related quality and docs preparation commands | Inspect checkout, native runtime, inputs and receipt evidence | No product events | Prepare or reuse qualified runtime; retain existing build artifacts and receipts |
| Maintainer manages a checkout runtime or qualifies the coding standard | `./bin/up`, `./bin/down`, `./bin/runtime`, existing qualification command | Inspect Git registrations and native resources, mounts and consumers | No product events | Only existing authorized effects on owned resources; qualification retains its read-only source boundary |

## Validation and permissions

Preserve fail-closed identity, ownership, consumer and lock checks, including uncertain Docker exits. Preserve cache invalidation, source isolation and historical receipt recovery. Keep the original legacy database receipt reader until a PHP replacement safely handles old receipts; do not rewrite them or discard cleanup obligations. Do not retire live resources to qualify this migration.

## Acceptance and evidence

Demonstrate host PHP selection, explicit bootstrap preparation and reuse, and clear refusal when neither runtime qualifies. Compare fresh and reused builds, `--force`, failed admission, receipt invalidation, interrupted runtime handling and main/linked checkout isolation. Verify legacy receipt handling with disposable evidence, and retain independent checks for native exit results and coverage artifacts. Include new tooling in applicable development checks and input hashing. Document host prerequisites and any retained legacy-only Python path.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00318](../../tasks/archive/00318-TASK.md) | Run coding-standard qualification on host PHP with explicit setup | done |
| [TASK-00319](../../tasks/archive/00319-TASK.md) | Run builds and native checkout runtimes on PHP | done |
| [TASK-00320](../../tasks/archive/00320-TASK.md) | Guard delivered worktree removal in PHP | done |
| [TASK-00321](../../tasks/archive/00321-TASK.md) | Recover historical database receipts in PHP | done |
<!-- /planning:children -->

## Decisions and progress

The maintainer approved the requirements under [EPIC-00015](../../epics/archive/00015-EPIC.md) and the four-TASK split.
Host setup, the build and native-runtime cutover, guarded worktree removal, and historical receipt
recovery are complete. Native teardown and supported direct recovery use PHP. The documented manual
one-receipt fallback still requires Python 3 for a retired creator without a locator. The Board owns work selection.
