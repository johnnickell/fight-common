# Fight Common project profile

Read only the section needed for the task. [AGENTS.md](../../AGENTS.md) routes to local standards; the
[glossary](../../GLOSSARY.md), component docs and accepted ADRs explain package concepts and contracts.

## Identity and architecture

Library: `johnnickell/fight-common`. Source: `Fight\Common\`; tests: `Fight\Test\Common\`, mirroring source;
release tooling: `Fight\Release\` (check Composer's autoload map). `deptrac.php` and `deptrac.runtime.php` enforce:

| Path | Boundary |
|---|---|
| `src/Domain/` | Pure business logic; no Application or framework dependencies |
| `src/Application/` | Domain, PHP internals, PSR contracts and the exact `Cron\CronExpression` allowance; no Adapter dependency |
| `src/Adapter/` | Framework/infrastructure implementations depending inward; durable DBAL event storage lives here |
| `src/Standards/` | Orthogonal coding standard with no runtime dependents |

Follow [package ownership](../../docs/engineering/standards/Architecture.md#package-and-consumer-ownership) and
[aggregate placement](../../docs/engineering/standards/Architecture.md#aggregate-ownership-and-namespaces).
Preserve public compatibility aliases, Application-owned MCP/JSend semantics, the portable container,
capability-first adapters, existing transaction contracts, extensible public bases, and framework-required
entity mutability/proxies. No application-only namespace or blanket external-effect transaction rule applies.
Use the [MCP map](../../docs/mcp-namespaces.md) and [value inventory](../../docs/maintenance/evidence-domain-values.md)
for current placement, not exceptions. [Descriptive naming](../../docs/engineering/standards/Naming.md#variables-properties-and-parameters)
protects released named parameters; [TASK-00183](../tasks/archive/00183-TASK.md#coordination) records the correction.

Value objects are immutable and validate construction. Use named factories such as `fromString()`/`fromArray()`
and DomainException as appropriate to the contract. Specifications extend CompositeSpecification and compose
`isSatisfiedBy(mixed $candidate): bool` with `and()`/`or()`/`not()`. Use `ArrayList::of()` and `HashTable::of()` by their actual signatures.
CQRS uses `CommandBus::execute()`, `QueryBus::fetch()` and `EventDispatcher::trigger()`; see [message contracts](../../docs/messaging.md#message-metadata-isolation).

Event-sourced aggregates and storage contracts stay framework-free. Aggregate `apply(Event $event)` routes
explicitly to semantic `when*()` methods without reflection; see [aggregate replay](../../docs/event-sourcing.md#persist-and-reload-an-aggregate).
Stored events use [stable aliases and integer schema versions](../adr/0001-event-sourcing-contract.md); projectors
must be [idempotent under at-least-once delivery](../adr/0002-projection-delivery.md).

Tagged releases, not development snapshots, define compatibility. Revise never-released APIs, payloads and
schemas directly, without compatibility aliases, deprecations or migrations for earlier development commits;
preserve integrity checks and released guarantees. See [John's correction in TASK-00148](../tasks/archive/00148-TASK.md#current-correction--user-amendment-after-publication).
Deprecated public APIs remain supported for at least one released minor before removal in the next major.

## Commands and verification

`./bin/build` runs the complete local gate (Composer validation, syntax, PHPCS, Deptrac, PHPStan, Rector dry
run, Unit with exact coverage, Integration, Functional, docs and offline planning). Use normal builds for
qualified reuse and `./bin/build --force` for deliberate fresh execution. [Testing](../../docs/engineering/standards/Testing.md)
owns proofs, receipts and reuse. The library ignores `composer.lock`; ordinary preparation and release
certification use `composer update`. Use the selected checkout's [non-interactive tooling](../../docs/engineering/LOCAL_TOOLING.md#select-the-checkout),
not interactive wrappers from an agent. For example: `./bin/phpunit tests/Domain/Specification/AndSpecificationTest.php`,
`./bin/phpstan` (512 MiB per process, including workers, not a container limit), or `./bin/rector`.

`src/Standards/Phpcs/ruleset.xml` and root `phpcs.xml` govern style: keep multiline docblocks and declaration
docblock alignment. PHPCS suppression annotations are ignored; fix violations instead of adding exclusions,
suppressing warnings or reducing severity or scan scope. [ADR 0004](../adr/0004-coding-standard-compatibility.md)
protects published consumer defaults. PHPUnit classes carry explicit coverage metadata: direct Unit tests use
`#[CoversClass(Target::class)]`; qualifying integration/journey tests may use `#[CoversNothing]` without masking a
Unit gap. Follow the suite's base class, UnitTestCase/Mockery helpers (`$this->mock()`), `test_that_<subject>_<condition>()`
and `self::assert...`. [Testing](../../docs/engineering/standards/Testing.md#test-quality-and-suite-balance) owns exact
Unit statement coverage, Unit-only line coverage and suite balance.

### Local-first acceptance and publication

[Testing](../../docs/engineering/standards/Testing.md#local-acceptance-and-hosted-delivery) owns the 2026-09-28
local-first rule and 2026-10-09 hosted CI correction. [Delivery](../../docs/engineering/standards/Delivery.md#acceptance-and-administrative-closeout)
separates accepted content from closeout. [TASK-00172](../tasks/archive/00172-TASK.md) supersedes TASK-00115's
implementation-complete `done` prospectively; historical evidence, including TASK-00109's recorded equivalence assessment, is unchanged.

### Retained release verification

No tracked release-process PHPUnit suite remains. Preserve these checks without adding packaging/release tests:

- `bin/release` and `release/scripts/{certify,functions}.php`: exact candidate/version, product gate, archive and installed consumer.
- `release/consumer/{probe,functions}.php`: active installed-package behavior probe.
- `release/src/Adapter/{PackageSurfaceInspector,PhpParserStructuralInventory}.php` and `release/src/Application/CertificationRecord.php`: public surface, autoload and bound evidence.
- `release/fixtures/ComposerConsumer/composer.json` and `release/fixtures/PublicApiConsumer/public-api-probe.php`: retained fixtures; the latter is a legacy probe, not part of the current certifier or a standalone PHPUnit suite.
- `release/starter-receipts.json`: historical starter evidence, not implicitly rerun.

The product gate checks release PHP syntax/style/static architecture without certification; Unit, Integration
and Functional product suites remain intact. Certification uses its own command and authority, not standards adoption.

### Approved DBAL schema compatibility exception

[TASK-00116](../tasks/archive/00116-TASK.md) retains DBAL 4.4 support before 2.0: four exact PHPStan `method.internal`
diagnostics for `Doctrine\DBAL\Schema\Schema::__construct()`, one per existing Event Sourcing DBAL schema builder.
The DBAL 4.5 public editor is absent in 4.4; the constructor still works in 4.5. Match exact message, identifier
and file in `phpstan.neon.dist`; missing matches are allowed on 4.4. Extra sites and other diagnostics remain reportable.
Preserve lower/current runtime and full-gate evidence. No other suppression or dependency-floor change is approved.
Reconsider only with an approved support-policy change; remove when the remaining supported range permits the replacement.

## Planning and Git

[Planning Conventions](../CONVENTIONS.md) owns records, generated views, blockers, status and parent rollup.
[Delivery](../../docs/engineering/standards/Delivery.md#git-and-pr-identity) owns merge-commit GitFlow and branch/PR identity.
Shared roles also read the [workflow binding](shared-workflows.md). Archive only on explicit request after inspecting
an `./bin/archive-planning` dry run.

## Runtime, runs and delivery

[Delivery](../../docs/engineering/standards/Delivery.md#worktree-and-resource-ownership) owns checkout selection.
[Local tooling](../../docs/engineering/LOCAL_TOOLING.md) owns runtime, cache and guarded removal; the
[binding](shared-workflows.md#ignored-evidence) locates canonical run evidence without moving old reports.
No persistent HTTP runtime, feature URL, LocalDevelopment enrollment or production-site deployment is assumed.
Any later HTTP integration requires the shared operator's documented enrollment and a recorded portable contract.

For release work only, read [release operations](../../release/README.md), `bin/release` help and
[ADR 0028](../adr/0028-clear-package-release-decisions.md). PR #192 (2026-10-05) approved one informed ship decision
for the unchanged certified candidate, not repeated approvals. The guide/ADR own exact certification, human signing,
publication and stop conditions. A passing build is not release certification. Use actual support authority, not
branch existence; detailed support-authority reconciliation remains separate work.
