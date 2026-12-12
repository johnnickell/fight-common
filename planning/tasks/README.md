# TASK Index

Generated from individual records. Preserve IDs and history; archive only on an explicit request.

<!-- planning:records -->
| ID | Title | Status | Parent |
|---|---|---|---|
| [TASK-00233](00233-TASK.md) | Recommend Common security patches by maintained release line | done | — |
| [TASK-00234](00234-TASK.md) | Align signed request body integrity checks in Common | done | — |
| [TASK-00235](00235-TASK.md) | Prepare Common v1.0.1 | done | — |
| [TASK-00236](00236-TASK.md) | Reconcile the Common 1.1 maintenance base | done | — |
| [TASK-00237](00237-TASK.md) | Prepare Common v1.1.1 | done | — |
| [TASK-00238](00238-TASK.md) | Prepare Common v1.2.1 | done | — |
| [TASK-00239](00239-TASK.md) | Prepare Common v1.3.1 | done | — |
| [TASK-00240](00240-TASK.md) | Prepare Common v1.4.3 | done | — |
| [TASK-00241](00241-TASK.md) | Prepare Common v1.5.2 | done | — |
| [TASK-00242](00242-TASK.md) | Let Composer derive the Common 1.0 package version from Git tags | done | — |
| [TASK-00243](00243-TASK.md) | Restore the Common 1.3 default build | done | — |
| [TASK-00244](00244-TASK.md) | Build the Common 1.3 release archive from clean source | done | — |
| [TASK-00245](00245-TASK.md) | Run docs validation in one container | done | — |
| [TASK-00246](00246-TASK.md) | Skip build preparation when the existing receipt still qualifies | done | — |
| [TASK-00247](00247-TASK.md) | Install resolved dependencies once per release lane | wontfix | — |
| [TASK-00248](00248-TASK.md) | Recover from interrupted build and Docker configuration writes | done | — |
| [TASK-00249](00249-TASK.md) | Certify the dependency versions selected by composer update | done | — |
| [TASK-00250](00250-TASK.md) | Make Common 1.5 release certification fail closed | done | — |
| [TASK-00251](00251-TASK.md) | Forward-port v1.5.3's flaky HTTP test fixes to develop | done | — |
| [TASK-00252](00252-TASK.md) | Release SQLite locks after a failed subscription commit | done | — |
| [TASK-00253](00253-TASK.md) | Prevent same-location file transfers from destroying data | done | — |
| [TASK-00254](00254-TASK.md) | Verify signed request digests for empty bodies | done | — |
| [TASK-00255](00255-TASK.md) | Keep uncommitted events out of publication and projection feeds | done | — |
| [TASK-00256](00256-TASK.md) | Release SQLite writer locks after failed commits in the shared unit of work | done | — |
| [TASK-00257](00257-TASK.md) | Use UTC for Doctrine replay-record expiry | done | — |
| [TASK-00258](00258-TASK.md) | Reject auto-commit-off connections for subscription writes | done | — |
| [TASK-00259](00259-TASK.md) | Retain in-memory nonces through the final accepted second | done | — |
| [TASK-00260](00260-TASK.md) | Preserve whole-valued floats in stored events and Symfony queue messages | done | — |
| [TASK-00261](00261-TASK.md) | Run named scheduler callables as PHP, not shell commands | done | — |
| [TASK-00262](00262-TASK.md) | Isolate release exports from local Git attributes | done | — |
| [TASK-00263](00263-TASK.md) | Bind build receipts to the runtime that ran the gate | done | — |
| [TASK-00264](00264-TASK.md) | Separate docs PR validation from the production deployment queue | done | — |
| [TASK-00265](00265-TASK.md) | Return the documented OAuth challenge for unsupported schemes | done | — |
| [TASK-00266](00266-TASK.md) | Preserve explicit null service-container parameters | done | — |
| [TASK-00267](00267-TASK.md) | Prevent data loss when two storage paths resolve to the same file | wontfix | — |
| [TASK-00268](00268-TASK.md) | Keep distinct MySQL event streams and worker progress separate | done | — |
| [TASK-00269](00269-TASK.md) | Keep scheduled commands inside their own locks after a timeout | done | — |
| [TASK-00270](00270-TASK.md) | Preserve exact numbers in Durable Task storage and retries | done | — |
| [TASK-00271](00271-TASK.md) | Preserve numeric types in CodeIgniter Queue messages | done | — |
| [TASK-00272](00272-TASK.md) | Reject negative event-feed batch sizes | done | — |
| [TASK-00273](00273-TASK.md) | Don’t let an unlocked stale file block a scheduled job | done | — |
| [TASK-00274](00274-TASK.md) | Reject invalid one-off scheduler dates and times | done | — |
| [TASK-00275](00275-TASK.md) | Read the latest stream version without counting its history | done | — |
| [TASK-00276](00276-TASK.md) | Index subscriber inspection in scan order | done | — |
| [TASK-00277](00277-TASK.md) | Open live subscriptions without reading discarded notice history | done | — |
| [TASK-00278](00278-TASK.md) | Harden v2.0 security contracts | done | — |
| [TASK-00279](00279-TASK.md) | Shorten the full build by running independent tests in parallel and reducing repeated journeys | done | — |
| [TASK-00280](00280-TASK.md) | Carry forward the release certification checkout safeguards | done | — |
| [TASK-00281](00281-TASK.md) | Complete the v2 upgrade guide against v1.5.3 | done | — |
| [TASK-00282](00282-TASK.md) | Require a real commit from Doctrine ORM unit of work | done | — |
| [TASK-00283](00283-TASK.md) | Preserve validation rules after match | done | — |
| [TASK-00284](00284-TASK.md) | Isolate PHP template blocks between renders | done | — |
| [TASK-00285](00285-TASK.md) | Render the verified Laravel Blade file | done | — |
| [TASK-00286](00286-TASK.md) | Keep metrics failures from changing bus outcomes | done | — |
| [TASK-00287](00287-TASK.md) | Classify Event Store retries and conflicts before mapping | done | — |
| [TASK-00288](00288-TASK.md) | Require recorded diagnostics before advancing publication | done | — |
| [TASK-00289](00289-TASK.md) | Reject negative scheduler process concurrency | done | — |
| [TASK-00290](00290-TASK.md) | Recheck mixed subscription grants before acknowledgment | done | — |
| [TASK-00291](00291-TASK.md) | Preserve Task numeric results on the wire | done | — |
| [TASK-00292](00292-TASK.md) | Check the selected schema version on committed Task reads | done | — |
| [TASK-00293](00293-TASK.md) | Return valid HTTP error responses from PSR-18 | done | — |
| [TASK-00294](00294-TASK.md) | Preserve text-only mail through Laravel | done | — |
| [TASK-00295](00295-TASK.md) | Report cache mutation failures | done | — |
| [TASK-00296](00296-TASK.md) | Close FTP connections after buffered listings | done | — |
| [TASK-00297](00297-TASK.md) | Keep mixed PHP templates valid when fixing strict-types diagnostics | done | — |
| [TASK-00298](00298-TASK.md) | Keep hash traversal independent of lookups | done | — |
| [TASK-00299](00299-TASK.md) | Register Symfony validation once under autoconfiguration | done | — |
| [TASK-00300](00300-TASK.md) | Place generated URL query parameters before fragments | done | — |
| [TASK-00301](00301-TASK.md) | Cache shared container results even when null | done | — |
| [TASK-00302](00302-TASK.md) | Preserve same-named Symfony Messenger stamps | done | — |
| [TASK-00303](00303-TASK.md) | Match the exact JSON media type in both middleware adapters | done | — |
| [TASK-00304](00304-TASK.md) | Track every concurrent process attempt through exit | done | — |
| [TASK-00305](00305-TASK.md) | Isolate nested command and query dispatch | done | — |
| [TASK-00306](00306-TASK.md) | Keep distinct MySQL publication failure records separate | done | — |
| [TASK-00307](00307-TASK.md) | Check MCP Task acknowledgments before committing mutations | done | — |
| [TASK-00308](00308-TASK.md) | Keep Doctrine audit page rows and totals consistent | done | — |
| [TASK-00309](00309-TASK.md) | Publish each certification handoff only once | done | — |
| [TASK-00310](00310-TASK.md) | Replay event streams without holding two full copies | done | — |
| [TASK-00311](00311-TASK.md) | Mark build evidence incomplete when input fingerprinting fails | done | — |
| [TASK-00312](00312-TASK.md) | Require docs validation to block Pages artifact upload | done | — |
| [TASK-00313](00313-TASK.md) | Document and verify replayable bodies for signed MCP requests | done | — |
| [TASK-00314](00314-TASK.md) | Reject dependency cycles in Wayfinder decisions | done | — |
| [TASK-00315](00315-TASK.md) | Remove only the final slash from default OAuth metadata paths | done | — |
| [TASK-00316](00316-TASK.md) | Run planning-check in PHP with offline runtime fallback | done | [TICKET-00061](../tickets/00061-TICKET.md) |
| [TASK-00317](00317-TASK.md) | Run archive-planning in PHP and retire the planning Python scripts | done | [TICKET-00061](../tickets/00061-TICKET.md) |
| [TASK-00318](00318-TASK.md) | Run coding-standard qualification on host PHP with explicit setup | done | [TICKET-00062](../tickets/00062-TICKET.md) |
| [TASK-00319](00319-TASK.md) | Run builds and native checkout runtimes on PHP | done | [TICKET-00062](../tickets/00062-TICKET.md) |
| [TASK-00320](00320-TASK.md) | Guard delivered worktree removal in PHP | done | [TICKET-00062](../tickets/00062-TICKET.md) |
| [TASK-00321](00321-TASK.md) | Recover historical database receipts in PHP | done | [TICKET-00062](../tickets/00062-TICKET.md) |
| [TASK-00322](00322-TASK.md) | Generate and validate identity assets in PHP | done | [TICKET-00063](../tickets/00063-TICKET.md) |
| [TASK-00323](00323-TASK.md) | Validate the rendered README in PHP | done | [TICKET-00063](../tickets/00063-TICKET.md) |
| [TASK-00324](00324-TASK.md) | Validate the generated MkDocs site in PHP | done | [TICKET-00063](../tickets/00063-TICKET.md) |
| [TASK-00325](00325-TASK.md) | Validate the Pages workflow in PHP | done | [TICKET-00063](../tickets/00063-TICKET.md) |
| [TASK-00326](00326-TASK.md) | Move release workspace setup and cleanup to host PHP | done | [TICKET-00064](../tickets/00064-TICKET.md) |
| [TASK-00327](00327-TASK.md) | Verify the Python cutover across maintainer tooling | done | [TICKET-00064](../tickets/00064-TICKET.md) |
| [TASK-00328](00328-TASK.md) | Make Fight Common PHP conventions reproducible for consumers | done | — |
| [TASK-00329](00329-TASK.md) | Integrate the published v1.5.3 baseline into develop | done | — |
| [TASK-00330](00330-TASK.md) | Commit publication diagnostics before advancing the cursor | done | — |
| [TASK-00331](00331-TASK.md) | Check Durable Task input expiry at one decision time | done | — |
| [TASK-00332](00332-TASK.md) | Validate retained Task input independent of worker precision | done | — |
| [TASK-00333](00333-TASK.md) | Finalize release handoff without host Python or premature success | done | [TICKET-00064](../tickets/00064-TICKET.md) |
| [TASK-00334](00334-TASK.md) | Replace flaky SQLite MCP subscription checks with deterministic tests | done | — |
| [TASK-00335](00335-TASK.md) | Retire isolated library builds outside the shared PHP mount | ready-for-agent | — |
| [TASK-00336](00336-TASK.md) | Record 2.0 support and establish its maintenance branch | ready-for-agent | — |
<!-- /planning:records -->
