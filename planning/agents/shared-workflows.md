# Shared workflow binding

Use when an installed shared skill operates on Fight Common, including every fresh Build role. Start with
[AGENTS.md](../../AGENTS.md). Ordinary contributors need no shared automation. Resolve the skill and its relative
resources from the actual installed provider; no implicit installation, copies, symlinks or global settings changes.
Verify the run's target and authority; provider records, checkouts and receipts are not Common evidence.

## Common substitutions

| Concern | Common authority |
|---|---|
| Resolve work, state and handoffs | [Planning Conventions](../CONVENTIONS.md), [Board](../tasks/BOARD.md), selected Common records, and [handoffs](#handoffs) |
| Package and engineering rules | [Profile](project-profile.md), [standards](../../docs/engineering/STANDARDS.md) and accepted Common ADRs |
| Verification and hosted checks | `./bin/build`, actual Common `./bin/*`, and [Testing](../../docs/engineering/standards/Testing.md), including evidence reuse |
| Checkout, Git, authority and reconciliation | [Delivery](../../docs/engineering/standards/Delivery.md); use Common's merge-commit GitFlow, not provider rebase/force-push examples |
| Assessment and reports | [Review](../../docs/engineering/standards/Review.md), [QA](../../docs/engineering/standards/QA.md) and [QA template](../../docs/engineering/QA_REPORT_TEMPLATE.md) |
| Publication | [Common PR template](../../.github/pull_request_template.md), [live Land checkpoints](#delivery-pre-submit-and-final-handoff) and [guarded retirement](#integrated-delivery-and-resource-retirement) |
| Release | [Release guide](../../release/README.md) and [ADR 0028](../adr/0028-clear-package-release-decisions.md) |

Apply Common namespaces, ordinary library dependency resolution, exact Unit coverage and package/framework
promises. Do not import application runtime/Compose, locked dependencies, browser/frontend gates or deployment
machinery. No custom workspace, Runner, HTTP enrollment or provider qualification is a library prerequisite.
[TASK-00172](../tasks/archive/00172-TASK.md#accepted-decisions) records the original adoption's verification scope.

## Entry points and authority

[Delivery](../../docs/engineering/standards/Delivery.md#git-and-pr-identity) owns permissions. Resolve actual
capabilities from installed metadata before recommending or invoking them. `/skill:next` recommends only;
`/skill:work TASK-NNNNN` implements, verifies and commits only; explicit `/skill:build TASK-NNNNN` delegates
through authorized PR publication, including applicable evidence uploads, not approval, merge, release or deploy.
For a TICKET with one eligible TASK, recommend that exact Build invocation and stop; otherwise ask which work to select.

Use the installed provider's Build role mechanics, trusted stage binding, model pins, revision ledger and shared
repair accounting. If a needed capability is unavailable, hold that stage rather than substituting one. Keep the
resolved Common context (checkout/base, authority, commands, records and substitutions) with the coordinator ledger;
fresh roles verify it against the live assignment and read this binding. Selection labels grant no authority.

## Handoffs

End with `Next:` and the actual target/command or missing decision/prerequisite. Recommendations do not execute.

- Verified committed Work → independent Review, then applicable independent QA after Review accepts.
- Confirmed Review/QA defect → Work, then renewed Review and affected QA. Missing evidence or QA INCOMPLETE → its owner.
- Current acceptance and satisfied QA (including justified overall N/A) → authorized Land or the missing authority.
- Completed Land → human review/merge of the exact verified OPEN PR and stop. For tracked state and planning
  routing use [Conventions](../CONVENTIONS.md#publication-closeout) and [map-wide order](../CONVENTIONS.md#map-wide-planning-order).

## Delivery pre-submit and final handoff

These live checks supplement offline planning and local acceptance for every Land, including resumed closeout.
[Planning Conventions](../CONVENTIONS.md#publication-closeout) owns tracked state and replaces provider delivery
markers, tables and intake/retirement scans. Offline planning does not prove live PR identity or merge state.

1. At intake run offline `./bin/planning-check`. At intake, immediately before publication and at final handoff,
   bind the live repository and default branch with the installed provider's
   `bin/bind-land-target --root <selected-Common-checkout> --policy develop`. Use that repository-only form even
   for an existing PR: `--pr` makes a separate PR lookup without the title. Never use stale `origin/HEAD`, silently
   retarget on conflict, or delete an open PR's remote head.
2. Resolve unique ownership at intake and immediately before creation/publication under
   [Delivery](../../docs/engineering/standards/Delivery.md#git-and-pr-identity). Before first creation, prove no
   matching PR exists; ambiguity is not absence. For an existing or newly created PR, bind the exact subject with
   one lookup per checkpoint, bounded to 15 seconds, such as
   `gh pr view <actual-PR-URL> --repo github.com/johnnickell/fight-common --json url,number,state,isDraft,title,headRefName,headRefOid,headRepository,headRepositoryOwner,baseRefName,mergedAt,mergeCommit`.
   Check repository, exact URL/number and TASK/title, state and readiness, head branch and source repository, base against the
   bound default, and full remote head against the expected OID for that checkpoint and its provenance. Repeat
   these exact checks after creation, before any metadata push, and after final publication/metadata delivery;
   reuse the observation when checkpoints coincide. No second PR lookup for missing fields, history scan or retry loop.
3. Apply [administrative closeout](../../docs/engineering/standards/Delivery.md#acceptance-and-administrative-closeout),
   including applicable current docs, verified PR history, `./bin/planning-check --write`, a read-only recheck,
   and inspection of the administrative diff. Save live commands, results and observation times in the ignored
   Land receipt. Mismatched, unavailable or failed evidence holds the affected action and successful handoff.
4. Return human review/merge only for the verified OPEN PR. A concurrent MERGED, already-`done`, integrated
   subject resolves with exact head/merge/time/ancestry evidence and no tracked update. CLOSED without merge,
   nonterminal scope, missing integration or uncertainty goes to the relevant owner; do not reopen or reimplement.

## Integrated delivery and resource retirement

For authority see [Delivery](../../docs/engineering/standards/Delivery.md#worktree-and-resource-ownership); use
[local tooling](../../docs/engineering/LOCAL_TOOLING.md#retire-docker-before-source) for Common operations and the
installed provider's `docs/engineering/LANDING.md` for cleanup-only intake, inventory, all-consumer qualification,
retirement and resume. Publication, document synchronization and eligible retirement are separate obligations; a
hold is incomplete cleanup. Verified merged cleanup-only needs no metadata PR or repeated product gate.

Discover orphan stacks independently of worktrees and corroborate paths, topology and source/data ownership, not
names or labels alone. Preserve active, dirty, shared or durable resources, credentials and evidence. A qualified
read-only Docker VM share needs all-container (even stopped), parent-mount, host cwd/writer and stable manifest
checks; ambiguous readers hold cleanup, never stop the shared VM. If the owned worker has exited, resume only
missing effects from a verified safe checkout under the original ledger/model/scope; preserve active coordinators
and verify postconditions. No background cleanup after stopping.

## Ignored evidence

Use the Git-metadata-resolved canonical base, not the current directory. Keep existing evidence in place.

| Location beneath the canonical base | Owner |
|---|---|
| `.runs/build/` | Build context, coordination, locks, ledgers and attempts |
| `.runs/tasks/<TASK-ID>/runs/<run-id>/` | Work and Land handoffs, task checks, logs and probes |
| `.runs/reviews/<TASK-ID>/review.md` | Independent Review; preserve historical reports |
| `.runs/qa/<TASK-ID>/qa.md` | Independent QA; preserve unique reports and captures |
| `.runs/handoffs/`, `.runs/notes/`, `.runs/archive/` | Cross-task/release handoffs, existing notes and explicitly archived evidence |

Start new runs with a new ID; resume the same run, verified checkout, tested revision and runtime locator. Keep
required evidence in the canonical run before source retirement; the [native cache](../../docs/engineering/LOCAL_TOOLING.md#two-caches-with-different-lifetimes)
keeps its original checkout-local receipt/log. Use [historical evidence guidance](../../docs/engineering/LOCAL_TOOLING.md#historical-run-evidence)
for legacy paths. Only independent assessors write canonical verdicts. Runtime does not depend on `.runs`.
