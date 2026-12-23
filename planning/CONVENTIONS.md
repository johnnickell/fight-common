# Planning Conventions

## Lightweight work routing

For “What's next?”, `next`, or an unqualified `/ask-matt`, start at the [TASK Board](tasks/BOARD.md).
This read-only path precedes general orientation; full implementation, review, QA and delivery requirements
still apply when the selected workflow is invoked.

1. Run offline read-only `./bin/planning-check` once before selection. Failure stops selection with the actual
   planning-owner/input gap; do not refresh views. Historical publication checkpoints do not create current
   merge actions, historical PR scans or recurring post-merge planning work. An explicitly requested delivery
   observation is read-only and exact-subject-specific under the workflow binding. Without a validator,
   disclose that limitation and check selected metadata against the authored Board; do not claim generated freshness.
2. Surface current decisions and missing inputs from Human Action and Needs Info. Report all Active Work;
   if none is active, use the first executable TASK in Ready Frontier in Board order, not ID order alone.
   If nothing is executable, say so. For a non-executable next action, point to the current human decision or,
   if none, the first Needs Info entry, then the first Needs Triage entry, in Board order. If only Waiting work
   remains, name its unmet blockers. Say “no unfinished TASKs” only when every TASK is terminal or the
   portfolio is empty. Verify selected TASK metadata and its current handoff, plus blocker metadata only as
   needed. Treat contradictions as named input gaps, not permission to scan all records or infer acceptance.
3. Read the Wayfinder index's map-status/frontier inventory. Closed or decision-complete maps need no historical
   reread. For active/open maps, read only current frontier and decision/dependency status or explicit external
   prerequisite evidence needed for availability. Unknown state or an absent frontier needs its owner's input.
   Multiple available maps remain independent choices; no global priority is implied.
4. Use the Board/Roadmap's current planning handoff for unfinished decomposition, including closed maps.
   Verify the named phase in the owning record's current progress/approval section. Map closure, parent status
   and child counts do not prove complete decomposition. If the handoff is missing or contradictory, report
   the missing phase/owner; do not reconstruct it by reading every closed map and descendant.
5. Read canonical review/QA identity and disposition only when they change the selected route. Unresolved
   identity is an evidence handoff, never acceptance. Confirm a suggested skill from supplied capability
   metadata/bindings; load its full instructions and references when invoked, not merely to recommend it.

Prefer heading searches and bounded section reads. Aim to retrieve no more than about 24,000 characters
of routing evidence; stop with a precise unresolved input before exceeding that scope unless the user requests
a deeper audit. Do not read append-only task histories, other worktrees' entire tasks, general architecture,
or all receiving skills to produce a recommendation. Return TASK, WAYFINDER, and relevant PLANNING/HUMAN INPUT;
stop without invoking a workflow or changing files. Missing indexes are reported, not fabricated.

### Authored routing boundary

During authorized planning updates, keep current planning/decomposition handoffs source-linked and concise:
target, phase, pending decision/owner. The generator owns the Board `next` and Roadmap `execution` summaries.
Do not copy current TASK status, blockers or merge claims into authored routing prose. TASK records own
stage and evidence details. Land closes accepted TASKs/current docs during delivery;
no tracked delivery table, persistent merge queue or recurring post-merge planning chore remains.
Keep Wayfinder inventory/frontier pointers current. These are navigation aids, not another backlog or proof of
delivery. Preserve historical decisions in their owning records and label historical strategy/dependency prose.

Routing sources: [TASK Board](tasks/BOARD.md), [Wayfinder inventory](wayfinder/README.md), [Roadmap](ROADMAP.md).

Individual Markdown records own requirements, status, dependencies, and execution priority. Boards, indexes,
and Roadmap status/frontier tables are generated views. Authored strategy and decision narratives remain editable.

## Hierarchy and paths

| Level | Responsibility | Path and displayed ID |
|---|---|---|
| EPIC | Destination, business outcome, and boundaries | `planning/epics/00001-EPIC.md` · `EPIC-00001` |
| TICKET | Related use cases and requirements | `planning/tickets/00001-TICKET.md` · `TICKET-00001` |
| TASK | Bounded implementation, normally one PR | `planning/tasks/00001-TASK.md` · `TASK-00001` |
| SUBTASK | Dependency-ordered implementation assignment | Ignored `.runs/` material belonging to a TASK |

Each level has its own five-digit sequence. Preserve numbers and gaps; never reuse archived identities. Inspect
both live and archived records before allocating the next ID. The [migration map](MIGRATION.md) connects old PRD
and executable-ticket references to current records, including historical receipts. WF decision IDs are unchanged.

Every artifact directory keeps a copy-ready `_…_TEMPLATE.md`. Templates are not records and receive no ID. ADRs
remain in `adr/` with `NNNN-description.md` names; focused agent instructions remain in `agents/`.

Grilling writes the EPIC only. Decompose it into TICKETs, then TASKs before implementation. Record use cases,
commands, queries, events, expected side effects, validation, permissions, and observable acceptance evidence.
Explain concerns that are not applicable rather than silently omitting them.

A TASK normally delivers a complete use case. Layer-based SUBTASKs coordinate Domain, migrations, Application,
adapters, and UI according to dependencies. A substantial SUBTASK may have a separately planned PR; the parent
TASK owns complete acceptance and records the PR dependencies. Small bugs and chores may be standalone TASKs
with `kind: bug` or `kind: chore` and an empty `ticket` field. Do not reopen an archived parent for unrelated work.

## Metadata and lifecycle

```yaml
---
id: TASK-00103
ticket:
kind: chore
title: Adopt the EPIC, TICKET, and TASK planning surface
status: in-progress
order: 1
blocked_by:
pr:
---
```

TICKETs require an `epic: EPIC-NNNNN` parent. TASKs use `ticket: TICKET-NNNNN`, except standalone bugs/chores.
`blocked_by` holds comma-separated TASK IDs. Preserve edges after completion; unfinished blockers are derived.
`order` is an optional positive priority number, lower first. Unranked rows come last, with IDs breaking ties
only for deterministic display. `pr` is an optional full PR URL, not an assertion about live GitHub merge state.

### Publication closeout

Land closes the independently accepted TASK, eligible parents and applicable current Board/Roadmap/README/docs
before final publication. Record the verified `pr` URL as historical publication metadata, not a pending-merge
queue or live-state claim. Keep exact own-PR/repository/default/base/head/remote observations and required delivery
checks in the ignored receipt and actual PR under the
[workflow binding](agents/shared-workflows.md#delivery-pre-submit-and-final-handoff). Human review/merge stays
separate; preserve open-PR remote heads. No tracked marker/table, live planning-check/reconciliation mode,
recurring Work/planning intake scan or routine post-merge planning chore remains. This complete-removal amendment
under central Agent OS TASK-00542 supersedes the former retained-legacy mechanism, not its historical evidence.

For managed publication, Land follows the [shared retirement binding](agents/shared-workflows.md#integrated-delivery-and-resource-retirement).
The stock command takes down the selected Docker resources before removing the eligible checkout and local
branch. Preserve unpublished work, main, unrelated resources, external storage and evidence. Do not add
consumer, reader or unrelated-mount checks. Standalone teardown and historical recovery keep their original
commands and policies. Resume only missing authorized effects on the saved assignment; do not switch executors.

`./bin/planning-check` and `--write` stay offline: validation/view freshness and authorized parent rollup/view
refresh only. Routing, Review and QA remain read-only and do not query historical PRs. Preserve exact historical
acceptance/publication/reconciliation checkpoints and independent reports. An explicitly requested delivery
observation checks its exact PR, not a historical portfolio. CLOSED-unmerged, uncertain identity or missing
integration holds the affected action for its real decision/evidence owner; never infer acceptance or merge.

| Status | Meaning |
|---|---|
| `needs-triage` | Scope or ownership is unclassified |
| `needs-info` | A decision or required evidence is missing |
| `ready-for-agent` | Decision-complete and executable when dependencies permit |
| `ready-for-human` | Human judgment or an external action is next |
| `in-progress` | Implementation, revision or required independent Review/QA is underway |
| `done` | TASK implementation acceptance, required verification, independent Review acceptance and required QA are satisfied; parent completion follows terminal child statuses |
| `wontfix` | Intentionally closed without implementation |

Blocking is derived, not a stored status. Keep an implemented TASK `in-progress` while independent Review or
required QA is pending; name the current stage in its handoff. Use `ready-for-human` only for an actual human
judgment/external action. Mark `done` only after independent acceptance and satisfied QA, including justified
overall N/A, plus every required acceptance check. A green build alone is insufficient. Authorized Land normally
records this administrative closeout; Review/QA publish reports without changing planning. Record publication,
merge, release and deployment separately; done grants none of those authorities.

This prospective rule was approved in [TASK-00172](tasks/archive/00172-TASK.md). Preserve historical implementation-complete
statuses and reports under their original policy; do not mass-reopen or infer current acceptance from old `done`.
The [Delivery contract](../docs/engineering/standards/Delivery.md#acceptance-and-administrative-closeout) separates
accepted content from administrative metadata and any required final-head delivery checks.

## Automatic parent completion

When a TASK becomes `done` or `wontfix`, run `./bin/planning-check --write` in the same completion
operation. It closes eligible TICKETs first, then EPICs, and refreshes the generated views. Count both live
and archived children. A live, non-terminal parent with at least one child closes when every child is terminal:
use `wontfix` when every child is `wontfix`, otherwise `done`.

Parents without children or with any unfinished child stay open. Preserve already-terminal and archived
parents. Child acceptance and intentional `wontfix` decisions remain with the child records; parent completion
requires no separate assessment, independent review, QA, confirmation, or skill invocation. Parent status does
not assert review, merge, release, or deployment, and completion never archives records automatically.

## Board and generated views

`tasks/BOARD.md` shows Active Work, Ready Frontier, Waiting, Needs Info, Human Action, Needs Triage, and Recently
Closed. Every section shows Order, TASK ID, Title, Parent TICKET, Status, Blocked by, and PR. Parent cells show ID
and title. Artifact and blocker IDs are visible links. Archives have separate indexes.

The Board's `next` block and Roadmap's `execution` block share the Board's record-derived classification and
ordering. Both surface Human Action and Needs Info, then all Active Work or the first Ready Frontier row. If neither
exists they state no TASK is executable and show the first Needs Triage and Waiting rows when present. These
are generated summaries, not the [interactive routing procedure](#lightweight-work-routing). They do not select
workflow stages, infer independent acceptance or query PR state.

`ROADMAP.md` retains historical strategy and milestone narrative; its EPIC status table and separate Planning frontier are
generated. The frontier shows non-terminal EPICs without TICKETs and TICKETs without TASKs for decomposition,
counting live and archived children. [Automatic parent completion](#automatic-parent-completion) removes eligible
parents from unfinished planning work. Do not put decomposition in executable TASK Board rows. Parent
readiness and unresolved decisions still govern decomposition. Standalone chores appear on the Board without
inventing an EPIC. Live EPICs and TICKETs have generated child tables. Archived
progress prose remains historical completion evidence, not a live status source.

Generated sections use `<!-- planning:NAME -->` and `<!-- /planning:NAME -->`. After editing source records:

```bash
./bin/planning-check --write
./bin/planning-check
```

The first command validates records and links, closes eligible parents, then refreshes marked sections. The second
is read-only and fails on pending parent completion, stale views (including current TASK summaries), invalid
identifiers/parents, missing links and dependency cycles.
Validation errors prevent writes to parent records and generated views. `./bin/build` runs the read-only check
before expensive preparation and again after product/docs verification; neither check rewrites planning or queries
hosted PRs. A failure requires an explicit owner edit/regeneration followed by a fresh read-only check. Verify
documentation and tooling directly; do not add tests of Markdown, wrappers, configuration text, or planning
tooling to the product suite.

## Wayfinder

Maps describe uncertain planning destinations. Decision tickets remain `WF-NNN-description.md` under
`wayfinder/tickets/`; they are distinct from requirements TICKETs and implementation TASKs. Research remains
under `wayfinder/research/`.

Use `_MAP_TEMPLATE.md`: Active/Closed status, destination and done condition, notes, linked decision summaries,
decision table, blocking relationships, one Frontier, remaining fog, and exclusions. Decisions use
`_WAYFINDER_TICKET_TEMPLATE.md` with Map, Labels, Mode, Status, and Depends on links.

The generated map table includes every decision owned by that map, including closed decisions, with visible
WF IDs, title, type, mode, current status, and dependency IDs. Data comes from decision records. Authored Frontier
and decision summaries retain their meaning. A Closed map has no decision frontier and links to its implementation
handoff. Wayfinder indexes derive state from maps. Do not invent a frontier when all maps are closed.

## Map-wide planning order

For a selected Wayfinder map, finish its decisions and approved EPIC destinations first, then all accepted
TICKET decompositions, then all TASK decompositions, before recommending Board-based implementation selection.
Honor explicit human choices for a narrower slice or different order; do not invent dependencies or global
priority between maps. A Wayfinder decision may produce zero, one or several EPIC destinations; decision closure
or a grill-mode label does not itself invoke the EPIC-producing Grill skill. Grill creates one approved EPIC
per invocation, then returns to the map's remaining destinations.

Track decisions resolved, EPICs written/approved, TICKET decomposition accepted and TASK decomposition accepted
in the existing map/handoff and owning records. A child table or parent status does not prove complete planning.
Reuse live/archived records, preserve historical approvals and report uncertain scope instead of allocating
duplicates. A Closed map may still have a pending linked planning handoff without reopening decisions.

At useful stopping points give an explicit `Next:` command for the actual target and phase under the
[shared handoff rules](agents/shared-workflows.md#handoffs), or name the precise pending human decision.
Recommendations never invoke a workflow. The TASK Board still owns execution order and active work.

## Archive operation

Archive only on an explicit request, never as a completion side effect. Use the owning tool rather than moving
records by hand; inspect its dry run before applying it. Both modes use the same
[offline PHP runtime selection](../docs/engineering/LOCAL_TOOLING.md#offline-planning) as `planning-check`:

| Operation | Command shape | Destination |
|---|---|---|
| TASKs | `./bin/archive-planning tasks TASK-00001 … [--apply]` | `tasks/archive/` |
| TICKETs | `./bin/archive-planning tickets TICKET-00001 … [--apply]` | `tickets/archive/` |
| EPICs | `./bin/archive-planning epics EPIC-00001 … [--apply]` | `epics/archive/` |
| Wayfinder map | `./bin/archive-planning wayfinder map-name [--apply]` | Existing Wayfinder archive directories |

A selected TASK must be terminal. TICKETs additionally require all children terminal; EPICs require all TICKETs
terminal. A Wayfinder map must be Closed with all decisions Closed, no frontier, and a linked implementation
handoff. Apply checks the resulting planning tree before moving files, then rebases affected destinations in
tracked and unignored Markdown and refreshes affected views in the same PHP process. It preserves fragments
and uses the same text replacement as the Python command: matching examples in code or comments can change,
and titled links are not supported. See the [accepted matching rules](tasks/archive/00317-TASK.md#accepted-decision-markdown-replacement-follows-the-python-baseline).
Apply refuses writes to ignored untracked files or unrelated views. If a parent needs completion or an unrelated
view is stale, handle that separately with `./bin/planning-check --write`.

## Branches and completion

New TASK branches use `feature/task-NNNNN-<slug>` from `develop`, and PR titles use
`TASK-NNNNN — <TASK title>`. Preserve established branch/PR identities without retrospective renaming; release and
patch conventions remain unchanged. Never commit directly to `develop` or `main`. Select and verify the checkout
under [Delivery's checkout rule](../docs/engineering/standards/Delivery.md#worktree-and-resource-ownership).
Use the canonical base resolved through Git metadata and preserve existing registrations.
Ignored `.runs/notes/`, `.runs/handoffs/`, `.runs/reviews/`, and `.runs/archive/` hold local execution evidence. Use the prospective [evidence layout](agents/shared-workflows.md#ignored-evidence)
for Build coordination, task runs and canonical QA reports; do not migrate historical evidence implicitly.
[Review](../docs/engineering/standards/Review.md) and [QA](../docs/engineering/standards/QA.md) own their independent
base-worktree reports. Durable requirements and outcomes belong in planning records.

Before a commit or PR, record verified acceptance and outstanding review honestly, update the PR link if known,
refresh views, and satisfy the canonical `./bin/build` gate (or the verified documentation-only reuse rule in
[Testing](../docs/engineering/standards/Testing.md#reusing-a-full-gate-result-after-documentation-only-follow-ups)). Use focused checks during iteration. Surface warnings,
notices, and deprecations. Release certification, deployment, and runtime enrollment remain separate operations.
