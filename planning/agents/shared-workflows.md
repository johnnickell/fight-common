# Shared workflow binding

Use this binding when an installed shared skill operates on Fight Common, including every fresh role delegated
by Build. Fight Agent OS supplies skill mechanics; Fight Common owns its requirements, implementation rules,
verification and completion. A provider's TASK ID, checkout or successful receipt is never evidence for Common.
Ordinary contributors can follow the local standards without installing the shared automation.

## Resolve the target and provider

Start from the explicitly selected checkout, otherwise the invocation's Git root. Verify repository, branch,
Git common directory and registered worktrees. Reuse the user's checkout choice; ask before implementation if
none exists. Resolve the provider from the actual installed skill resource supplied by the harness/operator,
not an assumed sibling checkout or home-directory path. Keep skill scripts and provider-relative references
with that provider. Do not copy skills, create symlinks, install packages or change global settings implicitly.

For routing-only requests, use [lightweight routing](../CONVENTIONS.md#lightweight-work-routing), not full
execution orientation. For execution, read [AGENTS.md](../../AGENTS.md), the [profile](project-profile.md),
the [glossary](../../GLOSSARY.md) for vocabulary, selected record/accepted parents and applicable local standards and component contracts.

Apply these substitutions throughout provider instructions, including nested references:

| Provider concern | Fight Common authority |
|---|---|
| Project plans, Board, status and completion | [Conventions](../CONVENTIONS.md), [Board](../tasks/BOARD.md), selected Common records |
| Architecture, namespaces, dependency and package policy | [Profile](project-profile.md), [Architecture](../../docs/engineering/standards/Architecture.md), accepted Common ADRs |
| Engineering quality and verification | Applicable [local standards](../../docs/engineering/STANDARDS.md), especially [Testing](../../docs/engineering/standards/Testing.md) |
| Execution, branches, reconciliation, publication and cleanup | [Delivery](../../docs/engineering/standards/Delivery.md) and the profile |
| Review criteria and canonical report | [Review](../../docs/engineering/standards/Review.md); preserve its current catalog and legacy history |
| QA applicability, dispositions and report | [QA](../../docs/engineering/standards/QA.md) and its [template](../../docs/engineering/QA_REPORT_TEMPLATE.md) |
| Gate and runtime commands | Actual Common `./bin/*` and the profile; `./bin/build` is the complete local gate; Land also requires [delivery pre-submit](#delivery-pre-submit-and-final-handoff) |
| PR body | [Common PR template](../../.github/pull_request_template.md) |
| Handoffs and scratch | Sections below; retain existing evidence locations |
| Package release | [Release guide](../../release/README.md), [ADR 0028](../adr/0028-clear-package-release-decisions.md) and the profile |

Common retains exact 100% direct Unit statement coverage and the local [Unit-only line requirement](../../docs/engineering/standards/Testing.md), ordinary library dependency resolution and
published API/framework promises. Do not import the application's coverage denominator, locked-dependency
workflow, `App` namespace, Compose runtime, browser/frontend gates or deployment machinery. The local
[documentation-only reuse rule](../../docs/engineering/standards/Testing.md#reusing-a-full-gate-result-after-documentation-only-follow-ups)
also applies during shared work/review/land; a provider example calling the full gate repeatedly does not revoke it.
Hosted CI remains advisory unless a specific accepted requirement or actual host rule says otherwise. Preserve
Common's merge-commit GitFlow; shared reconciliation examples are not new rebase or force-push authority.

Build records a reusable private project-context file alongside its ledger: target/provider identities, resolved
absolute instruction paths, selected checkout and canonical base, selected Common records, substitutions,
commands, completion policy and original authority. Pass its path and the owning skill path to every fresh role.
Children verify their target identity and read this binding before applying provider references.
[Publication closeout](../CONVENTIONS.md#publication-closeout) replaces the entire tracked delivery mechanism,
including legacy-marker checks/reconciliation and routine Work/planning intake obligations. Keep verified PR URLs
as publication history and exact live subject evidence in Land's ignored receipt/actual PR, not a tracked queue
or recurring post-merge chore. This policy overrides stale provider marker examples. Planning checks stay offline;
routing, Review and QA remain read-only. Missing resources or unresolved evidence hold the affected action;
never fall back to provider plans or weaken Common rules.

## Integrated delivery and resource retirement

For TASK publication, resolve the live GitHub default branch against Common's `develop` policy and the existing
subject PR before reconciliation, immediately before publication and at final handoff. Use the resolved provider's
`bin/bind-land-target` with `--root` set to the selected Common checkout root and `--policy develop`. When a
subject PR exists, supply its exact URL with `--pr` and its intended branch with `--head`. Retain its observation; use that bound base throughout, never stale `origin/HEAD` or
a provider literal. A default/policy/PR conflict requires explicit owner disposition, not silent retargeting.

Consume the provider's `docs/engineering/LANDING.md` cleanup-only intake, inventory/preservation, live-consumer,
Git/Docker retirement and postcondition/resume sections (TASK-00534 plus qualified TASK-00537 contract). These
apply alongside Common gates, replacing no package/release guarantees. Publication, authored/generated handoff
synchronization and eligible local retirement are separate required obligations: a held resource means incomplete
cleanup. Cleanup-only after verified merge needs no metadata-correction PR or repeated implementation gate.
Discover orphan stacks independently of worktrees; corroborate paths/topology/source and data ownership, never
names/labels alone. After an owned worker exits, continue from a verified safe checkout with the original model/
ledger/authority; preserve a genuinely active coordinator. Positively qualify Docker VM read-only sharing against
all containers (including stopped), parent mounts, host cwd/writers and stable preserved manifests; ambiguous
readers remain held, never stop a shared VM. Preserve active/dirty/shared resources, reports, credentials and
durable data. Reobserve current consumers and resume only missing effects with exact postconditions/finite holds.

## Entry points and authority

Confirm skill availability through installed metadata/bindings. These commands describe supported shared
capabilities, not proof that they are installed in every checkout. Build and Next are explicit-only skills and
may be absent from automatic model-selection lists; resolve their actual installed resources before use.

| Invocation | Responsibility and stopping point |
|---|---|
| `/skill:next` | Recommend Board/Wayfinder/planning work; no mutation or automatic dispatch |
| `/skill:work TASK-NNNNN` | Implement, verify and commit owned work; stop before publication and independent verdicts |
| `/skill:review TASK-NNNNN` | Independently accept/revise; write only owned reports/evidence, not source or planning |
| `/skill:qa TASK-NNNNN` | Independently challenge reviewed behavior; report PASS/FAIL/INCOMPLETE/N/A, no repairs or publication |
| `/skill:land TASK-NNNNN` | Within explicit authority, reconcile, close out accepted/QA-satisfied work, publish the PR and clean proven owned resources; human merges |
| `/skill:build TASK-NNNNN` | Explicit delegation of Engineer → independent Review → QA → Land, including owned commits, non-force push, PR creation/update and applicable evidence uploads |

Use `./bin/build` to verify the checkout and `/skill:build TASK-NNNNN` to delegate delivery of one TASK.
For a TICKET with one eligible TASK, recommend the exact `/skill:build TASK-NNNNN` command and stop.
If there is no sole eligible TASK, ask the operator how to proceed. Dispatch requires explicit selection of that TASK.
Build stops before approval, merge, release or deployment. Individual stage invocations retain their narrower authority.

For a selected Build TASK, use the installed provider’s `fight_build_stage` for each fresh role, including
repairs and cleanup-only Land. If it is unavailable, report the missing capability and hold that stage.
Follow the provider’s `harness/pi/SUBAGENTS.md` for model resolution and keep the original revision ledger. Five repair
cycles are shared across Review and QA by default; a new session or QA failure does not reset them. Explicit
model choices and existing pins remain authoritative; missing provider/model prerequisites need resolution,
not silent substitution. Fresh role sessions separate context, not OS permissions or credentials. No model
selection or child launch follows from reading this binding.

## Handoffs

End useful completions with `Next:` and a supported command containing the actual target, or the precise missing
human decision/prerequisite. Never output placeholder IDs as runnable commands. Recommendations do not execute.

- New implementation or confirmed repairs: Next may recommend Build by default; an implementation-only request
  selects Work. Preserve an existing checkout, ledger and consumed repair allowance.
- Verified committed implementation: independent Review. Keep the TASK `in-progress` with that handoff explicit.
- Review accept: applicable QA; technical acceptance is not QA PASS.
- Review revise or QA FAIL with confirmed defects: Work, then fresh Review and affected QA.
- Missing evidence or QA INCOMPLETE: its evidence/prerequisite owner, not speculative source edits.
- Current independent acceptance plus satisfied QA or justified overall N/A: authorized Land; otherwise name
  the missing publication authority. Land owns administrative completion and delivery metadata, not new acceptance.
- Successful Land: complete [delivery pre-submit and final handoff](#delivery-pre-submit-and-final-handoff), then
  human review/merge of the exact verified PR and stop, without a tracked queue or recurring post-merge planning
  chore. Later routing stays offline; an explicitly requested PR observation checks only its exact live subject.
- Planning: follow [map-wide order](../CONVENTIONS.md#map-wide-planning-order). Use Wayfinder for an available
  decision, Grill for one approved EPIC destination, then To Tickets, To Tasks and finally Next. Required human
  acceptance remains a stopping point. TASK closure rolls eligible parents up in the same operation.

[Delivery](../../docs/engineering/standards/Delivery.md) owns `done`, acceptance-candidate reconciliation and
administrative closeout. Historical `done` records retain their earlier meaning; never infer current review/QA
from a terminal status alone. Report hosted checks on the published PR. Branch protection enforces the merge requirements.

## Delivery pre-submit and final handoff

These Common-specific steps apply to every Land invocation and delegated Land agent, including administrative
closeout resumed after acceptance. They supplement the provider's local planning/build checks; they do not change
technical acceptance, QA, optional hosted CI, or publication authority.

1. At Land intake run offline read-only `./bin/planning-check`. Close the independently accepted TASK/eligible
   parents and applicable current Board/Roadmap/README/docs during delivery; inspect the administrative diff,
   refresh with `--write` and validate read-only. No delivery markers/tables, live planner modes or recurring
   intake/post-merge bookkeeping remain. Offline checks cannot prove the owned PR's current identity/state.
   Bind the exact live default/base/head under [integrated delivery](#integrated-delivery-and-resource-retirement)
   at intake, immediately before publication and at final handoff; keep remote heads of open PRs.
2. Independently resolve the uniquely owned PR at intake and immediately before creation/publication under
   [Delivery](../../docs/engineering/standards/Delivery.md#git-and-pr-identity). For an existing PR, use a bounded
   exact lookup such as `gh pr view <actual-PR-URL> --repo johnnickell/fight-common --json url,number,state,title,headRefName,headRefOid,baseRefName,mergedAt,mergeCommit`.
   Bind the actual URL/number/repository, exact TASK/title, feature branch, `develop` base and full remote head
   to the intended candidate/provenance. Use at most one 15-second lookup per relevant PR per checkpoint, no
   retry/history scan. Before first creation establish absence of a uniquely matching existing PR; after creation
   and at final handoff the exact owned-PR lookup is mandatory.
3. After publication record the actual verified `pr` URL and historical acceptance/publication checkpoint only.
   Do **not** set `delivery: awaiting-merge`, substitute another tracked current merge note, or add a Board row.
   Refresh generated views and verify the administrative-only diff and applicable local checks. Before any metadata
   push and after final metadata/publication, verify the exact owned PR again, including full head against the final
   published candidate. Save commands, results and observation times in the ignored delivery receipt. Failed,
   unavailable or mismatched evidence blocks successful Land handoff, not an invitation to invent a marker.
4. Return human review/merge only for the exact verified OPEN PR. A concurrent MERGED, already-`done`, integrated
   subject resolves with exact head/merge/time/ancestry evidence, without a tracked post-merge update.
   CLOSED WITHOUT MERGE, non-terminal scope, missing integration or uncertain
   evidence holds the affected action for its real decision/evidence owner; do not reopen or implement it anew.
   Preserve historical acceptance/publication and independent reports. No post-merge Board cleanup request, new
   TASK/corrective PR, renamed metadata ceremony, background watcher or promised execution after stopping.
   Subsequent routing remains read-only and does not scan unmarked historical PRs. Qualified resource cleanup
   remains a separate Land obligation, not a merge-marker retirement chore.

The build remains network-independent for planning. Live Land checks use bounded exact-subject read-only GitHub
metadata, not hosted test success. Planning validation/view refresh stays offline; a check or routing never
runs `--write` or another mutation as a side effect. Resource retirement remains a separate Land obligation.

## Ignored evidence

Resolve canonical base paths through Git metadata, not the current directory. Keep `.runs` ignored. Use these
locations prospectively; do not relocate legacy evidence or rewrite historical receipt paths to match them.

| Location beneath the canonical base | Owner |
|---|---|
| `.runs/build/` | Build coordination, subject locks, project context, ledgers and stage attempts |
| `.runs/tasks/<TASK-ID>/runs/<run-id>/` | Work and Land handoffs, task-owned checks, logs and probes |
| `.runs/reviews/<TASK-ID>/review.md` | Current independent technical review; preserve prior reports |
| `.runs/qa/<TASK-ID>/qa.md` | Current independent QA; preserve unique run reports/captures |
| `.runs/handoffs/` | Cross-task handoffs and current package-release handoffs |
| `.runs/notes/`, `.runs/archive/` | Existing notes and explicitly archived evidence |
| [Registered worktree and runtime paths](../../docs/engineering/LOCAL_TOOLING.md#worktree-layout-support) | New sibling allocations and existing exact paths; not canonical evidence storage |

Start a fresh run with a new run ID. On resume, use the saved coordination record to find the original run ID,
source checkout, tested revision and, when prepared, exact runtime locator. Read the handoff in that same run,
even after the source is gone. Do not write new loose logs, top-level dated or direct TASK folders, or a separate
Land tree. Save required gate evidence in the canonical TASK run before source retirement; the native `./bin/build`
cache keeps its [original checkout-local receipt and log](../../docs/engineering/LOCAL_TOOLING.md#two-caches-with-different-lifetimes).
Engineer and coordinator may read independent reports, never write their verdicts. Application startup does not
depend on `.runs`. For existing paths and safe inventory, see [historical run evidence](../../docs/engineering/LOCAL_TOOLING.md#historical-run-evidence).

## Harness and optional facilities

Harness extension installation and skill discovery are separate operator setup. Use an existing trusted
installation; inspect the installed provider's instructions for setup or recovery instead of embedding machine
paths in this repository. A tested Pi version is evidence, not a version pin or future compatibility guarantee.

Check the native workflow selection through `fight_workflow_status` or `/fight-workflow`.
Build reports `skill: build`, `effect: coordination` and `phase: qa`. Verify the selected TASK and checkout.
Workflow metadata describes the selection. Native tools retain the operator’s OS permissions.

Do not make the custom split-pane workspace, managed Runner/database integration, HTTP runtime enrollment or
provider qualification a prerequisite for library work. Those are separate optional capabilities. This adoption
requires no upstream workflow trials; its approved verification boundary is recorded in
[TASK-00172](../tasks/archive/00172-TASK.md#accepted-decisions).
