# ADR 0025: Thin Release Certification

- Status: accepted
- Date: 2026-09-08
- Supersedes: ADR 0014 release-command, run-state, fake-boundary, and test-framework decisions

## Decision

Fight Common retains one repository-owned release operation: `./bin/release certify <version>`. It is a
verification-only command for a clean checkout and binds its result to the exact `HEAD` commit. Release planning,
preparation, packaging state machines, effect ledgers, fake Git/GitHub/Packagist/signing boundaries, crash controls,
and fixture-driven simulated outcomes are retired.

[TASK-00249](../tasks/archive/00249-TASK.md) replaces the original baseline, latest-compatible, and lowest-compatible
product gates with one full build in a clean export of the candidate commit. The build's ordinary
`composer update` resolves and installs dependencies once from the candidate's constraints and PHP platform.
Fight Common does not commit a root `composer.lock`. The certificate covers the recorded resolution only;
it supplies no minimum-version test result and does not change the supported constraints.
It then creates a Composer archive, resolves and installs that archive in a clean `--no-dev` consumer, executes one
representative public behavior probe, proves `Fight\Release\` is absent from consumer autoloading, and compares the
installed package surface with `compatibility/manifest.json`. It cites the five immutable TASK-00075 starter receipt
identities without rerunning unchanged starter journeys.

A compact JSON record, the certified archive, the root lockfile and the full build log are written beneath
`.runs/handoffs/release-<version>-<full-commit>/`. The record includes command results and output digests, the
lockfile digest and exact dependency versions (including development packages), commit and archive identities,
package-surface and consumer results, and cited receipt coordinates. Previously issued three-lane records
remain readable under their original schema. Certification performs no merge, tag, push, GitHub, Packagist, or deployment effect.

Everyday PHPUnit and exact statement coverage include only consumer-runtime code under `src/`. The remaining
maintainer-only release PHP stays in syntax, PHPCS, PHPStan, Rector, and Deptrac checks. Release-process PHPUnit tests
are prohibited; the release seam is verified by running the real command for an exact committed candidate.

## Consequences

Product behavior remains protected by the normal suite while expensive packaging and compatibility evidence moves
to the release boundary. A successful local build is not release certification, and certification is not
publication. Publication and Packagist verification remain separate human-authorized outcomes described by
TASK-00035 and TASK-00041.

ADRs 0013 and 0016 remain useful compatibility and publication context where they do not require the retired
framework. ADR 0014 remains the historical record for TASK-00032 through TASK-00034 and TASK-00040, but this decision is the
current authority when the two conflict. Maintenance automation and operator-layer tasks TASK-00036 through TASK-00039
and TASK-00042 through TASK-00043 close `wontfix`; a future need starts from a fresh decision instead of restoring the
simulation framework.

## Rejected Alternatives

Keeping the 418-method release suite was rejected because it mainly certified simulated infrastructure and made
ordinary product coverage pay for release orchestration. Removing all release tooling was rejected because an exact
archive, dependency resolution, installed-consumer, and manifest check remains valuable immediately before publication.
Combining publication with certification was rejected because local verification cannot authorize external effects.
