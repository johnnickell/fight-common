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
| Ready Frontier | [TASK-00335](00335-TASK.md) | Retire isolated library builds outside the shared PHP mount | ready-for-agent | — |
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
| 1 | [TASK-00335](00335-TASK.md) | Retire isolated library builds outside the shared PHP mount | — (standalone chore) | ready-for-agent | — | — |
| — | [TASK-00336](00336-TASK.md) | Record 2.0 support and establish its maintenance branch | — (standalone chore) | ready-for-agent | — | — |

## Waiting

| Order | TASK ID | Title | Parent TICKET | Status | Blocked by | PR |
|---|---|---|---|---|---|---|
| None | — | — | — | — | — | — |

## Needs Info

| Order | TASK ID | Title | Parent TICKET | Status | Blocked by | PR |
|---|---|---|---|---|---|---|
| None | — | — | — | — | — | — |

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
| 1 | [TASK-00233](00233-TASK.md) | Recommend Common security patches by maintained release line | — (standalone chore) | done | — | [PR #340](https://github.com/johnnickell/fight-common/pull/340) |
| 1 | [TASK-00235](00235-TASK.md) | Prepare Common v1.0.1 | — (standalone bug) | done | — | [PR #341](https://github.com/johnnickell/fight-common/pull/341) |
| 1 | [TASK-00242](00242-TASK.md) | Let Composer derive the Common 1.0 package version from Git tags | — (standalone bug) | done | — | [PR #342](https://github.com/johnnickell/fight-common/pull/342) |
| 1 | [TASK-00243](00243-TASK.md) | Restore the Common 1.3 default build | — (standalone bug) | done | — | [PR #353](https://github.com/johnnickell/fight-common/pull/353) |
| 1 | [TASK-00244](00244-TASK.md) | Build the Common 1.3 release archive from clean source | — (standalone bug) | done | — | [PR #354](https://github.com/johnnickell/fight-common/pull/354) |
| 1 | [TASK-00253](00253-TASK.md) | Prevent same-location file transfers from destroying data | — (standalone bug) | done | — | [PR #384](https://github.com/johnnickell/fight-common/pull/384) |
| 1 | [TASK-00279](00279-TASK.md) | Shorten the full build by running independent tests in parallel and reducing repeated journeys | — (standalone chore) | done | — | [PR #415](https://github.com/johnnickell/fight-common/pull/415) |
| 1 | [TASK-00328](00328-TASK.md) | Make Fight Common PHP conventions reproducible for consumers | — (standalone chore) | done | — | [PR #443](https://github.com/johnnickell/fight-common/pull/443) |
| 2 | [TASK-00234](00234-TASK.md) | Align signed request body integrity checks in Common | — (standalone bug) | done | — | [PR #343](https://github.com/johnnickell/fight-common/pull/343) |
| 2 | [TASK-00254](00254-TASK.md) | Verify signed request digests for empty bodies | — (standalone bug) | done | — | [PR #383](https://github.com/johnnickell/fight-common/pull/383) |
| 2 | [TASK-00280](00280-TASK.md) | Carry forward the release certification checkout safeguards | — (standalone bug) | done | — | [PR #413](https://github.com/johnnickell/fight-common/pull/413) |
| 3 | [TASK-00236](00236-TASK.md) | Reconcile the Common 1.1 maintenance base | — (standalone chore) | done | — | [PR #346](https://github.com/johnnickell/fight-common/pull/346) |
| 3 | [TASK-00255](00255-TASK.md) | Keep uncommitted events out of publication and projection feeds | — (standalone bug) | done | — | [PR #385](https://github.com/johnnickell/fight-common/pull/385) |
| 3 | [TASK-00281](00281-TASK.md) | Complete the v2 upgrade guide against v1.5.3 | — (standalone chore) | done | — | [PR #414](https://github.com/johnnickell/fight-common/pull/414) |
| 4 | [TASK-00237](00237-TASK.md) | Prepare Common v1.1.1 | — (standalone bug) | done | — | [PR #348](https://github.com/johnnickell/fight-common/pull/348) |
| 4 | [TASK-00256](00256-TASK.md) | Release SQLite writer locks after failed commits in the shared unit of work | — (standalone bug) | done | — | [PR #386](https://github.com/johnnickell/fight-common/pull/386) |
| 4 | [TASK-00282](00282-TASK.md) | Require a real commit from Doctrine ORM unit of work | — (standalone bug) | done | — | [PR #412](https://github.com/johnnickell/fight-common/pull/412) |
| 5 | [TASK-00238](00238-TASK.md) | Prepare Common v1.2.1 | — (standalone bug) | done | — | [PR #350](https://github.com/johnnickell/fight-common/pull/350) |
| 5 | [TASK-00257](00257-TASK.md) | Use UTC for Doctrine replay-record expiry | — (standalone bug) | done | — | [PR #388](https://github.com/johnnickell/fight-common/pull/388) |
| 5 | [TASK-00283](00283-TASK.md) | Preserve validation rules after match | — (standalone bug) | done | — | [PR #423](https://github.com/johnnickell/fight-common/pull/423) |
| 6 | [TASK-00239](00239-TASK.md) | Prepare Common v1.3.1 | — (standalone bug) | done | — | [PR #352](https://github.com/johnnickell/fight-common/pull/352) |
| 6 | [TASK-00258](00258-TASK.md) | Reject auto-commit-off connections for subscription writes | — (standalone bug) | done | — | [PR #387](https://github.com/johnnickell/fight-common/pull/387) |
| 6 | [TASK-00284](00284-TASK.md) | Isolate PHP template blocks between renders | — (standalone bug) | done | — | [PR #416](https://github.com/johnnickell/fight-common/pull/416) |
| 7 | [TASK-00240](00240-TASK.md) | Prepare Common v1.4.3 | — (standalone bug) | done | — | [PR #359](https://github.com/johnnickell/fight-common/pull/359) |
| 7 | [TASK-00259](00259-TASK.md) | Retain in-memory nonces through the final accepted second | — (standalone bug) | done | — | [PR #391](https://github.com/johnnickell/fight-common/pull/391) |
| 7 | [TASK-00285](00285-TASK.md) | Render the verified Laravel Blade file | — (standalone bug) | done | — | [PR #418](https://github.com/johnnickell/fight-common/pull/418) |
| 8 | [TASK-00241](00241-TASK.md) | Prepare Common v1.5.2 | — (standalone bug) | done | — | [PR #363](https://github.com/johnnickell/fight-common/pull/363) |
| 8 | [TASK-00260](00260-TASK.md) | Preserve whole-valued floats in stored events and Symfony queue messages | — (standalone bug) | done | — | [PR #390](https://github.com/johnnickell/fight-common/pull/390) |
| 8 | [TASK-00286](00286-TASK.md) | Keep metrics failures from changing bus outcomes | — (standalone bug) | done | — | [PR #419](https://github.com/johnnickell/fight-common/pull/419) |
| 9 | [TASK-00261](00261-TASK.md) | Run named scheduler callables as PHP, not shell commands | — (standalone bug) | done | — | [PR #389](https://github.com/johnnickell/fight-common/pull/389) |
| 9 | [TASK-00287](00287-TASK.md) | Classify Event Store retries and conflicts before mapping | — (standalone bug) | done | — | [PR #421](https://github.com/johnnickell/fight-common/pull/421) |
| 10 | [TASK-00262](00262-TASK.md) | Isolate release exports from local Git attributes | — (standalone bug) | done | — | [PR #392](https://github.com/johnnickell/fight-common/pull/392) |
| 10 | [TASK-00288](00288-TASK.md) | Require recorded diagnostics before advancing publication | — (standalone bug) | done | — | [PR #422](https://github.com/johnnickell/fight-common/pull/422) |
| 11 | [TASK-00263](00263-TASK.md) | Bind build receipts to the runtime that ran the gate | — (standalone bug) | done | — | [PR #394](https://github.com/johnnickell/fight-common/pull/394) |
| 11 | [TASK-00289](00289-TASK.md) | Reject negative scheduler process concurrency | — (standalone bug) | done | — | [PR #426](https://github.com/johnnickell/fight-common/pull/426) |
| 12 | [TASK-00264](00264-TASK.md) | Separate docs PR validation from the production deployment queue | — (standalone bug) | done | — | [PR #393](https://github.com/johnnickell/fight-common/pull/393) |
| 12 | [TASK-00290](00290-TASK.md) | Recheck mixed subscription grants before acknowledgment | — (standalone bug) | done | — | [PR #425](https://github.com/johnnickell/fight-common/pull/425) |
| 13 | [TASK-00265](00265-TASK.md) | Return the documented OAuth challenge for unsupported schemes | — (standalone bug) | done | — | [PR #398](https://github.com/johnnickell/fight-common/pull/398) |
| 13 | [TASK-00291](00291-TASK.md) | Preserve Task numeric results on the wire | — (standalone bug) | done | — | [PR #424](https://github.com/johnnickell/fight-common/pull/424) |
| 14 | [TASK-00266](00266-TASK.md) | Preserve explicit null service-container parameters | — (standalone bug) | done | — | [PR #396](https://github.com/johnnickell/fight-common/pull/396) |
| 14 | [TASK-00292](00292-TASK.md) | Check the selected schema version on committed Task reads | — (standalone bug) | done | — | [PR #428](https://github.com/johnnickell/fight-common/pull/428) |
| 15 | [TASK-00293](00293-TASK.md) | Return valid HTTP error responses from PSR-18 | — (standalone bug) | done | — | [PR #427](https://github.com/johnnickell/fight-common/pull/427) |
| 16 | [TASK-00294](00294-TASK.md) | Preserve text-only mail through Laravel | — (standalone bug) | done | — | [PR #429](https://github.com/johnnickell/fight-common/pull/429) |
| 17 | [TASK-00295](00295-TASK.md) | Report cache mutation failures | — (standalone bug) | done | — | [PR #430](https://github.com/johnnickell/fight-common/pull/430) |
| 18 | [TASK-00296](00296-TASK.md) | Close FTP connections after buffered listings | — (standalone bug) | done | — | [PR #431](https://github.com/johnnickell/fight-common/pull/431) |
| 19 | [TASK-00297](00297-TASK.md) | Keep mixed PHP templates valid when fixing strict-types diagnostics | — (standalone bug) | done | — | [PR #433](https://github.com/johnnickell/fight-common/pull/433) |
| 20 | [TASK-00298](00298-TASK.md) | Keep hash traversal independent of lookups | — (standalone bug) | done | — | [PR #436](https://github.com/johnnickell/fight-common/pull/436) |
| 21 | [TASK-00299](00299-TASK.md) | Register Symfony validation once under autoconfiguration | — (standalone bug) | done | — | [PR #434](https://github.com/johnnickell/fight-common/pull/434) |
| 22 | [TASK-00300](00300-TASK.md) | Place generated URL query parameters before fragments | — (standalone bug) | done | — | [PR #435](https://github.com/johnnickell/fight-common/pull/435) |
| 23 | [TASK-00301](00301-TASK.md) | Cache shared container results even when null | — (standalone bug) | done | — | [PR #437](https://github.com/johnnickell/fight-common/pull/437) |
| 24 | [TASK-00302](00302-TASK.md) | Preserve same-named Symfony Messenger stamps | — (standalone bug) | done | — | [PR #438](https://github.com/johnnickell/fight-common/pull/438) |
| 25 | [TASK-00303](00303-TASK.md) | Match the exact JSON media type in both middleware adapters | — (standalone bug) | done | — | [PR #440](https://github.com/johnnickell/fight-common/pull/440) |
| 26 | [TASK-00304](00304-TASK.md) | Track every concurrent process attempt through exit | — (standalone bug) | done | — | [PR #439](https://github.com/johnnickell/fight-common/pull/439) |
| 27 | [TASK-00305](00305-TASK.md) | Isolate nested command and query dispatch | — (standalone bug) | done | — | [PR #442](https://github.com/johnnickell/fight-common/pull/442) |
| 28 | [TASK-00306](00306-TASK.md) | Keep distinct MySQL publication failure records separate | — (standalone bug) | done | — | [PR #445](https://github.com/johnnickell/fight-common/pull/445) |
| 29 | [TASK-00307](00307-TASK.md) | Check MCP Task acknowledgments before committing mutations | — (standalone bug) | done | — | [PR #444](https://github.com/johnnickell/fight-common/pull/444) |
| 30 | [TASK-00308](00308-TASK.md) | Keep Doctrine audit page rows and totals consistent | — (standalone bug) | done | — | [PR #446](https://github.com/johnnickell/fight-common/pull/446) |
| 31 | [TASK-00309](00309-TASK.md) | Publish each certification handoff only once | — (standalone bug) | done | — | [PR #447](https://github.com/johnnickell/fight-common/pull/447) |
| 32 | [TASK-00310](00310-TASK.md) | Replay event streams without holding two full copies | — (standalone chore) | done | — | [PR #449](https://github.com/johnnickell/fight-common/pull/449) |
| 33 | [TASK-00311](00311-TASK.md) | Mark build evidence incomplete when input fingerprinting fails | — (standalone bug) | done | — | [PR #448](https://github.com/johnnickell/fight-common/pull/448) |
| 34 | [TASK-00312](00312-TASK.md) | Require docs validation to block Pages artifact upload | — (standalone bug) | done | — | [PR #450](https://github.com/johnnickell/fight-common/pull/450) |
| 35 | [TASK-00313](00313-TASK.md) | Document and verify replayable bodies for signed MCP requests | — (standalone bug) | done | — | [PR #451](https://github.com/johnnickell/fight-common/pull/451) |
| 36 | [TASK-00314](00314-TASK.md) | Reject dependency cycles in Wayfinder decisions | — (standalone bug) | done | — | [PR #452](https://github.com/johnnickell/fight-common/pull/452) |
| 37 | [TASK-00315](00315-TASK.md) | Remove only the final slash from default OAuth metadata paths | — (standalone bug) | done | — | [PR #453](https://github.com/johnnickell/fight-common/pull/453) |
| — | [TASK-00245](00245-TASK.md) | Run docs validation in one container | — (standalone chore) | done | — | [PR #376](https://github.com/johnnickell/fight-common/pull/376) |
| — | [TASK-00246](00246-TASK.md) | Skip build preparation when the existing receipt still qualifies | — (standalone chore) | done | — | [PR #377](https://github.com/johnnickell/fight-common/pull/377) |
| — | [TASK-00247](00247-TASK.md) | Install resolved dependencies once per release lane | — (standalone chore) | wontfix | — | — |
| — | [TASK-00248](00248-TASK.md) | Recover from interrupted build and Docker configuration writes | — (standalone chore) | done | — | [PR #378](https://github.com/johnnickell/fight-common/pull/378) |
| — | [TASK-00249](00249-TASK.md) | Certify the dependency versions selected by composer update | — (standalone chore) | done | — | [PR #381](https://github.com/johnnickell/fight-common/pull/381) |
| — | [TASK-00250](00250-TASK.md) | Make Common 1.5 release certification fail closed | — (standalone bug) | done | — | [PR #375](https://github.com/johnnickell/fight-common/pull/375) |
| — | [TASK-00251](00251-TASK.md) | Forward-port v1.5.3's flaky HTTP test fixes to develop | — (standalone bug) | done | — | [PR #374](https://github.com/johnnickell/fight-common/pull/374) |
| — | [TASK-00252](00252-TASK.md) | Release SQLite locks after a failed subscription commit | — (standalone bug) | done | — | [PR #379](https://github.com/johnnickell/fight-common/pull/379) |
| — | [TASK-00267](00267-TASK.md) | Prevent data loss when two storage paths resolve to the same file | — (standalone bug) | wontfix | — | — |
| — | [TASK-00268](00268-TASK.md) | Keep distinct MySQL event streams and worker progress separate | — (standalone bug) | done | — | [PR #401](https://github.com/johnnickell/fight-common/pull/401) |
| — | [TASK-00269](00269-TASK.md) | Keep scheduled commands inside their own locks after a timeout | — (standalone bug) | done | — | [PR #407](https://github.com/johnnickell/fight-common/pull/407) |
| — | [TASK-00270](00270-TASK.md) | Preserve exact numbers in Durable Task storage and retries | — (standalone bug) | done | — | [PR #400](https://github.com/johnnickell/fight-common/pull/400) |
| — | [TASK-00271](00271-TASK.md) | Preserve numeric types in CodeIgniter Queue messages | — (standalone bug) | done | — | [PR #405](https://github.com/johnnickell/fight-common/pull/405) |
| — | [TASK-00272](00272-TASK.md) | Reject negative event-feed batch sizes | — (standalone bug) | done | — | [PR #402](https://github.com/johnnickell/fight-common/pull/402) |
| — | [TASK-00273](00273-TASK.md) | Don’t let an unlocked stale file block a scheduled job | — (standalone bug) | done | — | [PR #403](https://github.com/johnnickell/fight-common/pull/403) |
| — | [TASK-00274](00274-TASK.md) | Reject invalid one-off scheduler dates and times | — (standalone bug) | done | — | [PR #404](https://github.com/johnnickell/fight-common/pull/404) |
| — | [TASK-00275](00275-TASK.md) | Read the latest stream version without counting its history | — (standalone chore) | done | — | [PR #406](https://github.com/johnnickell/fight-common/pull/406) |
| — | [TASK-00276](00276-TASK.md) | Index subscriber inspection in scan order | — (standalone chore) | done | — | [PR #409](https://github.com/johnnickell/fight-common/pull/409) |
| — | [TASK-00277](00277-TASK.md) | Open live subscriptions without reading discarded notice history | — (standalone chore) | done | — | [PR #408](https://github.com/johnnickell/fight-common/pull/408) |
| — | [TASK-00278](00278-TASK.md) | Harden v2.0 security contracts | — (standalone chore) | done | — | [PR #410](https://github.com/johnnickell/fight-common/pull/410) |
| — | [TASK-00316](00316-TASK.md) | Run planning-check in PHP with offline runtime fallback | [TICKET-00061 — Run planning and archive offline in PHP](../tickets/00061-TICKET.md) | done | — | [PR #455](https://github.com/johnnickell/fight-common/pull/455) |
| — | [TASK-00317](00317-TASK.md) | Run archive-planning in PHP and retire the planning Python scripts | [TICKET-00061 — Run planning and archive offline in PHP](../tickets/00061-TICKET.md) | done | — | [PR #463](https://github.com/johnnickell/fight-common/pull/463) |
| — | [TASK-00318](00318-TASK.md) | Run coding-standard qualification on host PHP with explicit setup | [TICKET-00062 — Run builds and manage local runtimes without host Python](../tickets/00062-TICKET.md) | done | — | [PR #454](https://github.com/johnnickell/fight-common/pull/454) |
| — | [TASK-00319](00319-TASK.md) | Run builds and native checkout runtimes on PHP | [TICKET-00062 — Run builds and manage local runtimes without host Python](../tickets/00062-TICKET.md) | done | — | [PR #457](https://github.com/johnnickell/fight-common/pull/457) |
| — | [TASK-00320](00320-TASK.md) | Guard delivered worktree removal in PHP | [TICKET-00062 — Run builds and manage local runtimes without host Python](../tickets/00062-TICKET.md) | done | — | [PR #460](https://github.com/johnnickell/fight-common/pull/460) |
| — | [TASK-00321](00321-TASK.md) | Recover historical database receipts in PHP | [TICKET-00062 — Run builds and manage local runtimes without host Python](../tickets/00062-TICKET.md) | done | — | [PR #462](https://github.com/johnnickell/fight-common/pull/462) |
| — | [TASK-00322](00322-TASK.md) | Generate and validate identity assets in PHP | [TICKET-00063 — Validate docs and identity assets with PHP](../tickets/00063-TICKET.md) | done | — | [PR #456](https://github.com/johnnickell/fight-common/pull/456) |
| — | [TASK-00323](00323-TASK.md) | Validate the rendered README in PHP | [TICKET-00063 — Validate docs and identity assets with PHP](../tickets/00063-TICKET.md) | done | — | [PR #461](https://github.com/johnnickell/fight-common/pull/461) |
| — | [TASK-00324](00324-TASK.md) | Validate the generated MkDocs site in PHP | [TICKET-00063 — Validate docs and identity assets with PHP](../tickets/00063-TICKET.md) | done | — | [PR #458](https://github.com/johnnickell/fight-common/pull/458) |
| — | [TASK-00325](00325-TASK.md) | Validate the Pages workflow in PHP | [TICKET-00063 — Validate docs and identity assets with PHP](../tickets/00063-TICKET.md) | done | — | [PR #459](https://github.com/johnnickell/fight-common/pull/459) |
| — | [TASK-00326](00326-TASK.md) | Move release workspace setup and cleanup to host PHP | [TICKET-00064 — Preserve release certification while removing its host Python helpers](../tickets/00064-TICKET.md) | done | — | [PR #465](https://github.com/johnnickell/fight-common/pull/465) |
| — | [TASK-00327](00327-TASK.md) | Verify the Python cutover across maintainer tooling | [TICKET-00064 — Preserve release certification while removing its host Python helpers](../tickets/00064-TICKET.md) | done | — | [PR #468](https://github.com/johnnickell/fight-common/pull/468) |
| — | [TASK-00329](00329-TASK.md) | Integrate the published v1.5.3 baseline into develop | — (standalone chore) | done | — | [PR #467](https://github.com/johnnickell/fight-common/pull/467) |
| — | [TASK-00330](00330-TASK.md) | Commit publication diagnostics before advancing the cursor | — (standalone bug) | done | — | [PR #473](https://github.com/johnnickell/fight-common/pull/473) |
| — | [TASK-00331](00331-TASK.md) | Check Durable Task input expiry at one decision time | — (standalone bug) | done | — | [PR #471](https://github.com/johnnickell/fight-common/pull/471) |
| — | [TASK-00332](00332-TASK.md) | Validate retained Task input independent of worker precision | — (standalone bug) | done | — | [PR #472](https://github.com/johnnickell/fight-common/pull/472) |
| — | [TASK-00333](00333-TASK.md) | Finalize release handoff without host Python or premature success | [TICKET-00064 — Preserve release certification while removing its host Python helpers](../tickets/00064-TICKET.md) | done | — | [PR #466](https://github.com/johnnickell/fight-common/pull/466) |
| — | [TASK-00334](00334-TASK.md) | Replace flaky SQLite MCP subscription checks with deterministic tests | — (standalone bug) | done | — | [PR #470](https://github.com/johnnickell/fight-common/pull/470) |
<!-- /planning:board -->

## Wayfinder

Consult the [map index](../wayfinder/README.md) for current charting state. A map's authored Frontier identifies
the next decision; a closed map does not create a new implementation commitment.

## History

Completed planning remains in the [TASK archive](archive/README.md). The [migration map](../MIGRATION.md) resolves
old IDs and paths. Archive records only on an explicit request.
