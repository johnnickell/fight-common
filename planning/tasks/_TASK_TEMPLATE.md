---
id: TASK-NNNNN
ticket: TICKET-NNNNN
kind: feature
title: Brief executable outcome
status: needs-triage
order:
blocked_by:
pr:
---

# Brief executable outcome

## Outcome

State the bounded use case or chore and its independently reviewable outcome. A TASK normally owns one PR.

## Scope

- In scope:
- Out of scope:

## Use cases and contracts

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Describe the interaction | Name or justified N/A | Name or justified N/A | Name or justified N/A | Describe changes |

## Validation and permissions

State validation, permissions, and rejection behavior. Explain justified exclusions. Silence does not waive
the shared security process.

## Acceptance criteria

- [ ] Observable behavior or artifact, including relevant failure paths.

## Verification and evidence

Name the TASK-specific checks and evidence needed to prove the criteria. Follow the
[Testing standard](../../docs/engineering/standards/Testing.md#gate-boundaries) for verification requirements.

## Coordination

If needed, record SUBTASK dependencies, integration order and ownership. Use the
[shared handoff rules](../agents/shared-workflows.md#handoffs).

## Completion notes

At the recorded checkpoint, summarize the outcome for each acceptance criterion and what remains open.

- **Verification:** Tested revision or content snapshot, actual checks and results, and relevant warnings or limits.
  Reference the run evidence; distinguish fresh checks from reused or unrun checks.
- **Independent assessment:** Reference the [Review verdict](../../docs/engineering/standards/Review.md#canonical-durable-handoff)
  and [QA disposition](../../docs/engineering/standards/QA.md#canonical-report) when available. Say what is still pending.
- **Next:** Name the next action and owner if work, assessment or a decision remains.

Follow [Planning Conventions](../CONVENTIONS.md#metadata-and-lifecycle) for status and closeout.
