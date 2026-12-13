---
id: TICKET-00061
epic: EPIC-00015
title: Run planning and archive offline in PHP
status: done
---

# Run planning and archive offline in PHP

## Problem statement

Maintainers need to validate records, refresh views and archive completed work before the package runtime or Composer dependencies are prepared. Before this migration, both commands required host Python.

## Solution and boundaries

Keep `bin/planning-check` and `bin/archive-planning` as host-callable wrappers for PHP tooling. Neither command requires `vendor/` or network access. Select compatible host PHP first, then a compatible PHP service already running for the exact checkout, then a disposable one-off using an explicitly prepared local image. Host PHP must work without Docker. Do not start Compose, build or pull an image, download PHP, or retry a command after it starts. If nothing qualifies, identify the prerequisite and setup action. Host-only bootstrap and orchestration belong to [TICKET-00062](00062-TICKET.md); agree early on PHP compatibility and checkout selection.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Maintainer or build preflight checks planning | `./bin/planning-check` | Read local records, Git metadata and generated views | No product events | No planning writes |
| Maintainer refreshes or archives records | `./bin/planning-check --write`, `./bin/archive-planning` with dry run or explicit `--apply` | Read record and archive eligibility, links and Git ignore rules | No product events | Only authorized write modes refresh views, move records or rewrite links |

## Validation and permissions

Qualify the runtime for the selected checkout, the actual source mount and the requested access before execution. Preserve argument handling, validation before writes, terminal-state rules and exit status. Do not use a container from another checkout or widen read-only commands' access.

## Acceptance and evidence

Compare all three runtime choices and the no-runtime failure without `vendor/`, using main and linked checkouts. Demonstrate no Docker prerequisite with compatible host PHP, correct read and write access, no retry after a command failure, byte-equivalent generated views on the same input, archive and link parity, and no planning writes on dry runs or rejected inputs. Keep the read-only build preflight and final planning check intact.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00316](../../tasks/archive/00316-TASK.md) | Run planning-check in PHP with offline runtime fallback | done |
| [TASK-00317](../../tasks/archive/00317-TASK.md) | Run archive-planning in PHP and retire the planning Python scripts | done |
<!-- /planning:children -->

## Decisions and progress

The maintainer approved the requirements under [EPIC-00015](../../epics/archive/00015-EPIC.md) and the two-TASK split. The planning cutover was accepted against the Python baseline that includes the Wayfinder cycle fix. The archive cutover was accepted under [TASK-00317](../../tasks/archive/00317-TASK.md), and both commands now run offline in PHP. The Board owns work selection.
