---
id: TICKET-00063
epic: EPIC-00015
title: Validate docs and identity assets with PHP
status: done
---

# Validate docs and identity assets with PHP

## Problem statement

Common's own documentation and identity helpers are written in Python alongside MkDocs. Moving them must not change the generated identity assets or weaken validation of the published site inputs and output.

## Solution and boundaries

Move Common-owned docs, README, workflow and identity validation and generation helpers to PHP. Keep MkDocs and its required Python dependencies and runtime-specific checks isolated in the docs build. Preserve the preview, build and validation commands and the quality gate's prepared-docs path. Host-side image preparation and locking belong to [TICKET-00062](00062-TICKET.md); agree on their handoff without making docs work wait for the host migration. Do not replace MkDocs or change Pages permissions, deployment policy or artifact paths.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Maintainer or CI validates docs | `./bin/docs validate` and the full build gate | Inspect README rendering, generated site, assets and workflow semantics | No product events | Generate the normal local site output; invalid results fail the gate before artifact upload |
| Maintainer previews, builds or updates assets | `./bin/docs preview`, `./bin/docs build`, documented identity generation and validation commands | Inspect site inputs, current assets and manifest | No product events | Preview or generate existing outputs; identity check mode does not rewrite assets |

## Validation and permissions

Keep structured and rendered validation, not text-only substitutes that lose coverage. Preserve failure diagnostics and nonzero exits. Coordinate the workflow-validator cutover with the separate [TASK-00312](../../tasks/archive/00312-TASK.md) prerequisite-check repair so the PHP path preserves the intended validation-before-upload gate. Do not trigger a deployment for verification.

## Acceptance and evidence

Compare generated asset bytes and site output, and exercise controlled failures for identity, README, site and workflow checks. Verify that validation failure blocks upload in the existing workflow contract. Update affected CI invocations and maintainer docs, and document which dependencies remain solely for MkDocs or its Python runtime.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00322](../../tasks/archive/00322-TASK.md) | Generate and validate identity assets in PHP | done |
| [TASK-00323](../../tasks/archive/00323-TASK.md) | Validate the rendered README in PHP | done |
| [TASK-00324](../../tasks/archive/00324-TASK.md) | Validate the generated MkDocs site in PHP | done |
| [TASK-00325](../../tasks/archive/00325-TASK.md) | Validate the Pages workflow in PHP | done |
<!-- /planning:children -->

## Decisions and progress

The maintainer approved the requirements under [EPIC-00015](../../epics/archive/00015-EPIC.md) and the four-TASK split.
[TASK-00322](../../tasks/archive/00322-TASK.md) established and verified the docs-side PHP path.
[TASK-00323](../../tasks/archive/00323-TASK.md) moved README validation to PHP while keeping Python-Markdown as the renderer.
[TASK-00324](../../tasks/archive/00324-TASK.md) moved the generated-site validator to PHP without changing the site output.
[TASK-00325](../../tasks/archive/00325-TASK.md) moved the Pages workflow validator to PHP and verified that docs
validation must succeed before upload. The Board owns work selection.
