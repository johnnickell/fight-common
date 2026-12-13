---
id: TICKET-00064
epic: EPIC-00015
title: Preserve release certification while removing its host Python helpers
status: done
---

# Preserve release certification while removing its host Python helpers

## Problem statement

Release certification uses embedded host Python for candidate workspace setup, cleanup and final handoff placement. Changing the interpreter must not change which commit was tested, what the certificate proves, or which resources cleanup may touch.

## Solution and boundaries

Use the host PHP and ownership contracts from [TICKET-00062](00062-TICKET.md) for release-specific setup, cleanup and final handoff placement. Keep the existing `./bin/release certify <version>` flow from [ADR 0025](../../adr/0025-thin-release-certification.md), including clean exact-candidate checks, one ordinary dependency resolution and complete gate, retained evidence, and qualification of the installed `--no-dev` consumer. Preserve historical receipt readability and the installed package surface. This work does not authorize certification of a release, signing, tagging, publication, or live resource cleanup.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Release maintainer certifies a candidate when separately authorized | `./bin/release certify <version>` | Verify candidate commit, export and runtime identity, retained evidence and installed-consumer surface | No product events | Existing local build, archive and certification evidence; only owned temporary resources eligible for cleanup |

## Validation and permissions

Retain existing checkout and export safeguards, exact resource identity and all-consumer checks before cleanup, and failure behavior when ownership or results are uncertain. Do not recreate a second release process or add release-process tests to the product suites. Keep [publication authority](../../adr/0028-clear-package-release-decisions.md) separate.

## Acceptance and evidence

Compare setup, qualification evidence and guarded cleanup with the existing contracts. Use the retained verification paths and isolate any disposable resources; reserve actual release certification for its own approval. Confirm release tooling remains absent from consumer autoload. Before EPIC closeout, reconcile the [Python inventory](../../../docs/engineering/PYTHON_INVENTORY.md) against live wrappers, CI and images across this EPIC: normal host commands must not need Python, and every remaining third-party or legacy compatibility use must be documented.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00326](../../tasks/archive/00326-TASK.md) | Move release workspace setup and cleanup to host PHP | done |
| [TASK-00327](../../tasks/archive/00327-TASK.md) | Verify the Python cutover across maintainer tooling | done |
| [TASK-00333](../../tasks/archive/00333-TASK.md) | Finalize release handoff without host Python or premature success | done |
<!-- /planning:children -->

## Decisions and progress

The maintainer approved the requirements under [EPIC-00015](../../epics/archive/00015-EPIC.md) and the original two-TASK split.
The workspace port is accepted. The v2 release audit found a separate host Python call for handoff placement.
[TASK-00333](../../tasks/archive/00333-TASK.md) owns that port and the cleanup outcome message, after the workspace port and
before the EPIC-wide evidence check. The Board owns work selection.
