Fight Common provides portable contracts for event-sourced aggregates and event
storage. The framework-free baseline is explicit construction: the consuming
application owns its domain events and aggregate, registers durable names with
an `EventMapper`, and composes an `EventStore` with an
`EventSourcedRepository`.

## Upgrade compatibility

Event Sourcing is additive. Existing CQRS event triggering and dispatch remain
supported without adopting Event Store mappings. Only events stored in the
Event Store need mapper registration; dispatch-only events do not.

Metadata getter isolation is a signature-compatible behavioral change. Message
method signatures remain unchanged, but callers receive metadata copies from
`meta()` and derived same-ID envelopes from `withMeta()` or `mergeMeta()`. Code
that previously mutated the value returned by `meta()` and expected the original
message to change must instead retain and use the envelope returned by
`withMeta()` or `mergeMeta()`.

### StreamId minor-upgrade notice

`StreamId` now implements `Identifier`. This deliberately changes existing collection and native JSON behavior:
equal tuples deduplicate in `HashSet`, find/remove each other, and replace the value for an equivalent `HashTable`
key. Previously separate instances occupied separate hash entries. Native `json_encode()` now emits the canonical
string instead of `{}`, including when nested in another JSON value. Generic Equatable/Comparable/Stringable-aware
code can also select different behavior. Custom sorted comparators still own their comparison policy.

The maintainer explicitly approved this change for minor delivery, reporting no external StreamId adopters;
this is a scoped exception, **not a claim of backward compatibility**. Audit instance-sensitive collections,
JSON consumers and generic value dispatch before upgrading. Use a list, `SplObjectStorage` or an explicit
consumer-owned identity/key policy when separate instances must remain distinct. Rebuild any serialized hash
collections containing StreamId keys/items: their cached object-identity buckets are not tuple-value buckets.
Do not expect old `{}` JSON to reconstruct identity—it never contained either component.

Constructor parameter names, component getters, nonempty rejection and stored stream selection are unchanged.
No schema migration or event rewrite is needed. Explicit SQL, logging and publication-failure fields still use
`aggregate_name` and `aggregate_identifier`, not the canonical string. The existing two-private-property PHP
serialized StreamId representation remains readable; exact PHP serialized bytes are not a new public promise,
and untrusted PHP serialized input is not an accepted construction boundary.

## Stream identity values

Contract: `fight-common.behavior.stream-id-tuple`.

`Domain\EventSourcing\StreamId` is a final readonly tuple value, not a UUID-specific identifier.
`new StreamId($aggregateName, $identifier)` accepts any two nonempty byte strings. It does not trim, fold case,
coerce numbers, normalize Unicode or reject control/invalid-UTF-8 bytes. Local byte support does not promise
that a particular database, collation or provider can store every byte string.

Two StreamIds are equal exactly when both component byte strings match. Equal tuples have equal `hashValue()`
and `FastHasher` results; finite digests may collide, and hash collections still check equality within buckets.
Equality with another type returns false. `compareTo()` orders by aggregate-name bytes, then identifier bytes;
it is not numeric or locale ordering, and its sign (not magnitude) is meaningful. Zero agrees with equality.
A wrong comparison type raises `DomainException`, even with assertions disabled.

`toString()`, string casts and `jsonSerialize()` expose `stream:v1:<name>:<id>`, where each component is standard
RFC 4648 Base64 with canonical padding and zero unused pad bits. For example, `('Order', '123')` becomes
`stream:v1:T3JkZXI=:MTIz`, and native JSON is `"stream:v1:T3JkZXI=:MTIz"`. This is a byte-preserving representation,
not a database key replacement, URI, secret hash or redaction; its content is recoverable.

`StreamId::fromString()` accepts only that exact case-sensitive four-part frame. It rejects unsupported versions,
extra/missing parts, empty decoded components, invalid encodings, omitted/extra padding, nonzero pad bits, URL-safe
alphabet substitutions and frame/encoding whitespace with `DomainException`. Whitespace and control bytes **inside
decoded components** remain valid. Canonical reconstruction recovers both components exactly, including delimiters
and binary bytes. Identity confers no authorization, stream existence or routing authority.

## Persist and reload an aggregate

An aggregate extends `AggregateRoot`, records new events, replays stored events
when it is reconstituted, and routes every supported event explicitly. Event
payloads implement `Event`, including the `toArray()` and `fromArray()` methods
inherited from the payload contract.

The following example defines an order without depending on a framework:

The aggregate persistence path, one bounded projection poll, and one bounded
publication poll form an executable example in the repository documentation
tests. They run against an in-memory SQLite database through the same public
contracts shown below, so signature or behavior drift in that bounded journey
fails the documentation suite. The remaining operational and Symfony snippets
come from named regions in that same parsed and statically analyzed fixture.

```php-inline
--8<-- "tests/Documentation/EventSourcingGuideExample.php:aggregate-types"
```

The mapping namespace and local names combine into the stable event names
`orders.placed` and `orders.renamed`. Keep those storage identities stable even
if the PHP event classes move. Likewise, `orders` below is the stable aggregate name
used in stream identity; it is deliberately separate from `Order::class`.

New DBAL event rows preserve whole-valued floats in the payload and metadata: `1.0` reads back as a
float, and `1` reads back as an integer. Existing rows are not rewritten; values already stored as
integers still read as integers.

Install the reference DBAL event-store schema once for the connection, then
construct the mapper, store, and repository directly:

```php-inline
--8<-- "tests/Documentation/EventSourcingGuideExample.php:event-store-composition"
```

Saving releases the aggregate's pending events and appends them with the
aggregate's previous version as the optimistic-concurrency expectation.
`find()` reads the ordered stream, gives the aggregate plain event payloads for
replay, and returns `null` when no stream exists:

```php-inline
--8<-- "tests/Documentation/EventSourcingGuideExample.php:persist-reload"
```

Reconstitution receives a single-pass iterable. Replay it in order during the call rather than retaining it
or assuming it is an array. If replay throws, `find()` reads and validates the rest without replaying it.
A read or hydration failure takes precedence; otherwise `find()` rethrows the original replay error.
DBAL reads and hydrates stream rows as needed, but a database driver may buffer rows, and an aggregate may
retain history in its own state. If you read directly from `readStream()`
and stop early, discard any reference to the iterator to release the DBAL result. On drivers with an unbuffered
result, finish or release it before issuing another query on that connection.

After a successful save, the released batch is no longer pending on that
instance. Reconstitution replays history without recording it again, so the
reloaded aggregate has the restored version and no pending events.

An append is an exact retry only when the same message IDs occupy the intended
consecutive stream positions immediately after the supplied expected version.
That retry succeeds without writing again, mapping the batch, or comparing
payload or metadata content. A partial match, a misplaced or reordered ID, an ID
owned by another stream, or a stale expected version without an exact retry
raises `OptimisticConcurrencyException` before mapping. If mapping a new batch
fails, no events are appended and the position allocator does not advance.

On MySQL, append checks current rows while holding the position allocator lock,
even if the caller's transaction has an older snapshot. This does not change
what `readStream()` sees or finish the caller's transaction.

Both stream and global reads use the store's complete `EventMapper`. They retain
the persisted schema version, apply the complete sequential upcaster chain in
memory, and hydrate the current `EventMessage` payload class without rewriting
history. An unknown stable event name, unsupported or newer schema version, or
invalid or incomplete mapping raises `EventMappingException`; reads never guess,
skip, downcast, or best-effort hydrate stored history.

## Seed an in-memory event store

`InMemoryEventStore` accepts history with distinct global positions and distinct versions within each stream,
even when the records arrive out of order or have gaps. `readAllAfter()` orders events by global position,
and `readStream()` orders them by stream version. New appends leave gaps intact and allocate positions after
both the highest global position and the highest version in the target stream. Use that stream's highest
version as the expected version for a new append, or zero for an empty stream. If a new batch would exceed
`PHP_INT_MAX` in either sequence, the store throws `OverflowException` without writing any events. Exact
retries still succeed without writing, even at the limit.

## Configure physical Event Store tables

Default construction still uses `event_store_events` and `event_store_global_position`.
To select other tables, explicitly share one
`Fight\Common\Adapter\EventSourcing\Dbal\DbalEventStoreTables` between the schema installer and runtime store:

```php-inline
--8<-- "tests/Documentation/EventSourcingGuideExample.php:configured-event-storage"
```

The `eventTable` and `globalPositionTable` arguments are independent. Supplying only `eventTable`
retains `event_store_global_position`; supplying only `globalPositionTable` retains `event_store_events`.
Omitting `tables` on either adapter retains its defaults, **not** another instance's selections: wire the same
selection into both. No environment variables or global registry are consulted. The existing `connection`
and `eventMapper` named arguments remain supported.

Names must match `[A-Za-z_][A-Za-z0-9_]{0,62}`: 1–63 ASCII characters, beginning with a letter or underscore.
Case is preserved and names are quoted for the actual platform in DDL and every runtime operation.
Reserved words are supported; whitespace, punctuation, prequoted identifiers, Unicode and qualified names
such as `reporting.events` reject with `InvalidArgumentException` during configuration, never as SQL fragments
or default fallback. Connection configuration still selects the database/schema. The two selected names must
be distinct even ignoring ASCII case, for portable MySQL composition. Consumers must also avoid collisions
with unrelated tables and respect the server's table-casing settings. Custom event tables get DBAL-generated
index names to coexist with the original table; default event index names and all unique keys are retained.

Configuration itself performs no SQL. `install()` explicitly creates missing selected tables and initializes
a missing singleton at position zero; repeated installation leaves existing tables/state intact. As before,
it does not validate or repair existing event-column definitions, infer a sequence from history, rename,
copy, migrate or rewrite data. Missing selected tables raise the existing DBAL errors when accessed.
If the selected position table exists but its singleton is missing, `append()` throws `LogicException`
before reading or writing events. Appending does not recreate the singleton or infer a position from history.
Incompatible selected sequence storage fails initialization, while incompatible existing event storage may
fail only when used. Overridden logical tables never fall back to populated defaults.

A changed name selects **different storage**, not migrated history. For a partial override, intentionally
retained tables remain shared: event-only replacement continues the retained sequence, while sequence-only
replacement still reads existing events. A new zero-valued sequence beside populated events is not automatically
synchronized; consumers own stopping writers, consistent initialization/reuse of sequence state and any data
operations before resuming. Do not treat a configuration change as resolution of an uncertain commit.
All append identity/version checks, rollback/error boundaries and prefix-stable committed ordering remain
unchanged. Consumers retain database privileges, deployment sequencing and application permissions.

The global feed (`readAllAfter()`) requires a non-negative batch size. Both built-in stores throw
`InvalidArgumentException` on iteration for a negative size, before reading events. Projection and publication
then run no handlers and leave their checkpoint or cursor unchanged. A zero size returns an empty batch under
the usual polling requirements; a positive size bounds the batch.

For committed-only DBAL polling, use an auto-commit connection outside a
transaction and manage transactions through DBAL's APIs. Use a separate reader or poll after commit.
MySQL-compatible readers need session isolation of `READ COMMITTED` or stronger. SQLite readers must keep
`PRAGMA read_uncommitted` off. PostgreSQL does not allow dirty reads at any isolation level.

On iteration, the feed checks DBAL's transaction state and auto-commit mode, plus live MySQL-compatible
session defaults or SQLite's read pragma. If a check fails, it throws `LogicException` before querying events.
Publication and projection then run no handlers and do not advance their progress. The feed does not change
connection settings or finish a caller's transaction.

Raw SQL that changes transaction state or overrides isolation for the next transaction is outside the
committed-read guarantee. These changes can go undetected. For example, a MySQL one-transaction override
can allow a dirty read without changing the session default the feed checks. Appends inside a caller's
transaction and stream reads are unchanged.

### Reusable Adapter seam

`Adapter\Persistence\Doctrine\DbalTableName` validates an ordinary name at construction. `name()` returns the
exact logical name, `schemaName()` returns DBAL's portable explicitly quoted schema-asset form, and
`quoted(AbstractPlatform)` returns an SQL identifier for that platform. Values still use parameter binding.
This is an Adapter/composition helper, not a Domain value, connection router or settings registry. The Event Store
selection adds its own two-table collision rule; checkpoint storage uses the same identifier helper with its
own default and explicit schema/runtime composition below. Publication cursors use the same helper; the
publication-failure pair adds the same case-insensitive collision rule as the Event Store pair.

## Upgrade MySQL stream and worker identity columns

The DBAL event store, publication cursor, publication failure recorder, and projection checkpoint schemas require
**Oracle MySQL 8.4 or later** on Oracle MySQL. MariaDB and other backends keep their existing database comparisons.
The MySQL identity columns remain `VARCHAR(255)` and use `utf8mb4_0900_bin` to distinguish case, accents, and
trailing spaces. For the two failure tables, also follow the [foreign-key upgrade](#upgrade-mysql-publication-failure-keys).
The older `utf8mb4_bin` collation ignores trailing spaces and is not a substitute.

- **Recommended for new tables:** Call `install($connection)`. It rejects older Oracle MySQL servers before
  issuing DDL and creates only missing tables. It does not upgrade existing columns. Use an accurate DBAL server
  version if you set one.
- **Manage your own migrations:** Use `schema($platform)` with the target connection's platform (or
  `MySQL84Platform` for offline Oracle MySQL 8.4+ generation). This uses native DBAL column metadata and needs
  no type registration. To generate SQL, call `schema($platform)->toSql($platform)`.
- **Publication failure recorder:** On Oracle MySQL, change any `schema()->toSql($platform)` call to the explicit
  platform form. Without the platform, the builder uses plain `VARCHAR` and the database can compare names using
  its default collation. On other backends, the no-argument form still works with a separate standard type registry.
- **Other three builders:** The event store, publication cursor and projection checkpoint still support
  `schema()->toSql($platform)` with Doctrine's shared registry. For that form with a separate registry, register
  the type below in your platform's registry. Without registration, the call fails instead of generating SQL
  with the wrong comparison rules. Older Oracle MySQL platforms are rejected before SQL is returned.

```php
use Fight\Common\Adapter\EventSourcing\Dbal\DbalEventIdentityType;

$registry->register(DbalEventIdentityType::NAME, new DbalEventIdentityType());
```

Register the type for SQL generation only. Do not map database `VARCHAR` to this type. These three builders'
no-argument schemas resolve the text declaration at SQL generation time; use the platform-specific schema
for migration diffs.

For existing Oracle MySQL tables, stop event writers and publication/projection workers before checking or changing
storage. Confirm `SELECT VERSION()` reports Oracle MySQL 8.4 or later before applying these changes, then run
`SHOW COLLATION LIKE 'utf8mb4_0900_bin'`:
expect character set `utf8mb4` and `NO PAD`. Check the actual columns, not the database default. Substitute your
configured physical names for the defaults in these statements:

```sql
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, CHARACTER_SET_NAME, COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND ((TABLE_NAME = 'event_store_events' AND COLUMN_NAME IN ('aggregate_name', 'aggregate_identifier'))
    OR (TABLE_NAME = 'publication_cursors' AND COLUMN_NAME = 'publication_name')
    OR (TABLE_NAME = 'projection_checkpoints' AND COLUMN_NAME = 'projector_name'));
```

Before altering anything, take a verified backup of the selected storage, including the event position allocator
and both progress tables. Check exact saved keys (use `HEX(column)` to reveal spaces and other byte differences),
stream versions, and saved positions against trusted source records, worker configuration, and operational history.
Rows alone cannot prove that an old collation never combined two identities: a worker's cursor may have overwritten
another's without leaving a second row. If you find or suspect mixed histories or shared progress, keep the affected
work stopped for operator reconciliation. Do not split a stream or copy a cursor by guessing from the surviving data.

For the reference `utf8mb4` `VARCHAR(255) NOT NULL` columns that lack the target collation, run the applicable
changes below in a maintenance window. Check `SHOW CREATE TABLE` first; adapt the DDL to preserve any custom
attributes and indexes. Review any non-`utf8mb4` definitions as a separate character-set conversion before proceeding.
MySQL DDL commits implicitly; don't rely on a transaction to roll back these changes.

```sql
ALTER TABLE `event_store_events`
    MODIFY `aggregate_name` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL,
    MODIFY `aggregate_identifier` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL;
ALTER TABLE `publication_cursors`
    MODIFY `publication_name` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL;
ALTER TABLE `projection_checkpoints`
    MODIFY `projector_name` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL;
```

Recheck column and index definitions, exact stored keys and event versions, global positions (including the
allocator), and both sets of saved worker positions against the backup before restarting. If any check fails,
leave writers and workers stopped and resolve the discrepancy with the backup. This changes comparison and
indexing only; it does not replay events, rewrite history, or reset progress.

## Upgrade MySQL publication failure keys

Both diagnostic tables use the publication cursor's exact comparison for `publication_name`. Upgrade them together:
`publication_handler_failures` references `publication_failures` on `(publication_name, global_position)`.
`install()` does not migrate existing tables. This procedure applies only to Oracle MySQL 8.4 or later.

1. Stop all writers to both failure tables, including publication workers. Take and verify a backup of both tables
   with their definitions and full rows. Use `SHOW CREATE TABLE` to identify the actual table names, column attributes,
   indexes and foreign-key name and actions. The example assumes the shipped `utf8mb4` definitions and only the
   shipped foreign key. Review a character-set conversion or custom dependencies separately before proceeding.
2. Compare the saved diagnostic keys (`HEX(publication_name)` and `global_position`) with configured publication names,
   cursor positions and incident records. A case-insensitive key could block a second diagnostic at the same position;
   surviving rows cannot prove that no record was missed. If diagnostics may be missing, keep affected workers stopped
   for operator reconciliation. The migration cannot recreate a diagnostic that was never stored.
3. Run the query below with your actual table names. It must return no rows. An older foreign key may have accepted
   a handler linked to a parent with different name bytes. If the query finds any, stop and resolve those links with
   trusted records before changing the schema; do not lower-case names, delete rows or guess the intended links.

```sql
SELECT HEX(handler.publication_name), handler.global_position, handler.handler_position
FROM `publication_handler_failures` AS handler
LEFT JOIN `publication_failures` AS failure
  ON CAST(handler.publication_name AS BINARY) = CAST(failure.publication_name AS BINARY)
  AND handler.global_position = failure.global_position
WHERE failure.publication_name IS NULL;
```

In the maintenance window, replace the example `existing_fk_name` with the name from `SHOW CREATE TABLE`, and
use the configured table names. Drop the foreign key, modify both columns, then restore the same foreign key
with its original actions (`ON DELETE CASCADE` in the shipped schema). Leave foreign-key checks enabled.

```sql
ALTER TABLE `publication_handler_failures` DROP FOREIGN KEY `existing_fk_name`;
ALTER TABLE `publication_failures`
    MODIFY `publication_name` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL;
ALTER TABLE `publication_handler_failures`
    MODIFY `publication_name` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL;
ALTER TABLE `publication_handler_failures`
    ADD CONSTRAINT `existing_fk_name` FOREIGN KEY (`publication_name`, `global_position`)
    REFERENCES `publication_failures` (`publication_name`, `global_position`) ON DELETE CASCADE;
```

Before resuming writes, compare all saved event and handler rows with the backup, including exact name bytes,
positions and diagnostic text. Confirm both collations, primary keys and the restored foreign key and delete rule
with `SHOW CREATE TABLE`, and rerun the exact-link query. MySQL DDL commits implicitly. If a step or check fails,
keep writes stopped; resolve the discrepancy or restore both tables from the verified backup before resuming.
After new writes, do not blindly restore or revert the collation: that can discard new diagnostics or collide with
newly distinct keys.

## Migrate durable names and event schemas

Choose durable names before writing the first production event. The stable
aggregate name identifies streams, stable event names identify stored payloads,
the stable projector name identifies its checkpoint, and the stable publication
name identifies its cursor and failure records. Treat all four as storage or
operational identities rather than PHP class names or display labels.

A PHP aggregate class refactor updates the current class in its
`AggregateDefinition`. A PHP event class refactor updates the current class in
its existing `EventMapping`. A projector or publication worker class refactor
keeps its existing configured name. When the durable identity and stored
payload schema have not changed, the class refactor
does not require an alias change or an upcaster.

A payload schema change is different. Increment the mapping's current schema
version and provide one sequential upcaster per version: version 1 to 2, then 2
to 3, and so on. Upcasters transform stored payload data in memory before the
current event class is hydrated; they do not rewrite history. Keep the stable
event name unchanged. Missing, duplicate, or skipping steps fail mapper
registration rather than allowing a partial migration.

Message envelopes isolate metadata at their boundary. Construction copies the
provided `Meta`, `meta()` returns a copy, and `withMeta()` or `mergeMeta()`
creates a same-ID envelope with a derived snapshot. Build the final envelope
before append. One successful append persists one metadata snapshot and
preserves it in append-only history; later mutations of a separate `Meta` value
or later derived envelopes do not change the stored record.

Repository save releases pending events before it calls `EventStore::append()`.
If that append fails, discard the released aggregate instance: do not retry
`save()` or make further decisions with it. Resolve the failure, then
load a fresh aggregate from the repository and repeat the command decision
against its current state. Event Store adapters may perform safe internal transient retries
while they still own the released messages.

When a migration changes read-model logic or adds an event class to
`eventClasses()`, rebuild that model using the projection sequence already
documented below: Stop the projection worker. Clear or recreate the read model.
Run `$projectionCheckpointStore->reset('orders.order-summary');`. Restart the projection
worker. Do not apply that checkpoint procedure to publication cursors, which
have no reset operation in 1.2.

## Optionally collect mapping providers with Symfony

Manual provider construction is the portable baseline, and
manual construction remains supported with or without Symfony:

```php-inline
--8<-- "tests/Documentation/EventSourcingGuideExample.php:manual-mapper"
```

Applications using Symfony's DependencyInjection component may instead opt in
to `Fight\Common\Adapter\ServiceContainer\Symfony\EventMappingProviderCompilerPass`. Register autoconfiguration for the
portable provider interface, define an initially empty mapper, and add the
compiler pass:

```php-inline
--8<-- "tests/Documentation/EventSourcingGuideExample.php:symfony-container"
```

The configured `EventMapper` should be referenced by the application's
`EventStore` definition (or another consuming service), just as in the manual
composition. It does not need to be fetched directly from the container.

Autoconfiguration adds the `common.event_mapping_provider` tag to each service
implementing `EventMappingProvider`. During compilation, the compiler pass
collects those tagged service IDs and adds provider references to the configured
mapper definition, equivalent to this method-call wiring for each provider:

```php-inline
--8<-- "tests/Documentation/EventSourcingGuideExample.php:symfony-provider-reference"
```

Providers may remain private services and may themselves be dependency-injected;
the compiler pass neither instantiates nor reflects over them. Symfony resolves
the provider references and calls `EventMapper::registerProvider()`
when the mapper is resolved,
so the portable mapper validation remains authoritative.
Duplicate aliases, duplicate event classes, invalid durable names, and invalid
upcaster chains therefore raise `EventMappingException` through the same path as
manual registration. The mapper needs to be public only if application code
fetches it directly from the container; normal private dependency injection does
not require that.

## Project and rebuild read models

Run projections in a worker that is separate from the command or request that
appends events. A `Projector` owns one stable name, declares the current event
payload classes it handles, and performs an idempotent read-model update for
each delivered `StoredEvent`. A checkpoint records progress; it does not claim work.
Run one active poller per projector name, or coordinate pollers in the application.

The read-model storage remains application-owned. For example, this writer's
`upsertIfNewer()` operation must atomically update an order only when the
supplied global position is newer than the position already stored. Repeating
the same event therefore has no further effect:

```php-inline
--8<-- "tests/Documentation/EventSourcingGuideExample.php:projection-types"
```

Keep `orders.order-summary` stable across PHP class refactors because it is the
durable checkpoint identity. The values returned by `eventClasses()` are the
current, hydrated payload classes from the `EventMapper`, not stored event aliases.
The runner ignores iterable keys, including repeated keys, and matches exact payload classes.

Install the checkpoint schema independently from the event-store schema as an
application deployment step, then compose the public worker contracts:

```php-inline
--8<-- "tests/Documentation/EventSourcingGuideExample.php:default-checkpoint-storage"
--8<-- "tests/Documentation/EventSourcingGuideExample.php:projection-composition"
```

### Configure the checkpoint table

Omitting `table` preserves exactly `projection_checkpoints`. To override it, explicitly pass the same
`Adapter\Persistence\Doctrine\DbalTableName` to the schema and runtime store:

```php-inline
--8<-- "tests/Documentation/EventSourcingGuideExample.php:configured-checkpoints"
```

The existing `new DbalProjectionCheckpointStore(connection: $connection)` and zero-argument schema construction
remain supported. Selecting `table` on one instance does not configure another instance; independent worker
connections must receive the same selection. No environment variables or global registry are consulted.

The shared naming limits above apply: `[A-Za-z_][A-Za-z0-9_]{0,62}`, case preserved, platform-quoted identifiers
including reserved words, and `InvalidArgumentException` for unsupported/unsafe/qualified names. All projector
identities and positions remain bound values. Consumers avoid collisions with unrelated tables and respect server
casing settings. Physical naming never changes a stable projector identity or stored fields.

Configuration and `schema()` perform no SQL. Explicit `install()` creates only a missing selected table and is
idempotent for an existing selection; as before, it does not validate or repair existing column definitions.
Missing or incompatible selected storage raises existing DBAL errors when used, never falls back to a populated
default table and never creates storage implicitly. Changing the selection does not rename, copy, migrate, clear
or reset old checkpoints. A missing row in the new table means position zero there, not a migrated/rebuilt read
model. Consumers own deployment privileges, existing-data operations and coherent worker composition.

Load, first/equal/monotonic saves, duplicate-key recovery and reset all use the selected table. Backward saves
reject with `InvalidArgumentException`. Within a caller-owned DBAL transaction, `save()` isolates insert attempts
with a savepoint and does not commit or roll back the outer transaction. An unrelated uniqueness conflict is not
reported as saved progress. Reset affects only that table's named projector; the stop-worker, read-model cleanup
and restart responsibilities below are unchanged. Selecting a different table is not a reset or recovery
procedure, and configuration grants no administrative authority.

### Poll and rebuild

One poll reads a bounded batch. A long-running worker can repeat that bounded
operation and back off when the named checkpoint does not advance:

```php-inline
--8<-- "tests/Documentation/EventSourcingGuideExample.php:projection-worker"
```

`ProjectionRunner` loads the named checkpoint and asks the `EventStore` for at
most the supplied limit strictly after that global position. It processes the
committed events in ascending global order. An event whose current payload
class is not declared by the projector is a successful skip: the projector is
not called, but that event's position is checkpointed so polling can continue.

Global polling is prefix-stable: once position N is visible, no event at a lower
position can become visible later. Durable stores serialize global-position
allocation inside the append transaction. MySQL and PostgreSQL hold a
transactional sequence-row lock through commit; SQLite relies on serialized
writer behavior. On MySQL, an event-table auto-increment key is not a safe
substitute because allocation order does not guarantee commit order.

For a declared event, `project()` runs before the checkpoint advances. If the
read-model update throws, the exception stops the batch, the failed position is
not checkpointed, and no later position in that batch is attempted. The next
poll starts strictly after the last successful checkpoint and retries the
failed event.

Projection delivery is at-least-once, not exactly-once. If the read-model write
succeeds and the worker crashes before the checkpoint advances, or checkpoint
storage itself fails, the same `StoredEvent` is delivered again. Make every
`project()` operation idempotent with an atomic conditional update such as the
global-position guard above, or with an application-owned event-message
deduplication record committed with the read-model write.

To rebuild one read model from all available history, perform these
administrative steps in order:

1. Stop the projection worker.
2. Clear or recreate the read model.
3. Reset only its stable named checkpoint:

   ```php
   --8<-- "tests/Documentation/EventSourcingGuideExample.php:projection-reset"
   ```

4. Restart the projection worker.

`reset()` is an idempotent administrative operation that returns the named
checkpoint to zero. Stopping the worker first prevents a concurrent poll from
advancing the checkpoint while the read model is being replaced. Other named
projectors and their checkpoints are unaffected.

## Publish and diagnose committed events

Publish committed stored events from a worker that is separate from command
handling and from projection workers. Give each subscriber pipeline an
explicit stable publication name. Its `PublicationCursorStore` and failure
records use that name as durable identity, so independent pipelines can read
the same `EventStore` without sharing progress. A cursor records progress; it does
not claim work. Run one active poller per publication name, or coordinate
pollers in the application. Keep subscriber effects safe to repeat when duplicate
delivery would matter.

Install the cursor and failure schemas independently as deployment steps. The
logging recorder is composable: it logs a portable failure snapshot first,
then delegates the same snapshot to the durable DBAL recorder.

```php-inline
--8<-- "tests/Documentation/EventSourcingGuideExample.php:default-cursor-storage"
--8<-- "tests/Documentation/EventSourcingGuideExample.php:default-failure-storage"
--8<-- "tests/Documentation/EventSourcingGuideExample.php:publication-composition"
```

Here, `$eventStore` is the same store used by the repository, and
`$eventDispatcher` is an already configured `SynchronousEventDispatcher` such
as `SimpleEventDispatcher` or `ServiceAwareEventDispatcher`. An asynchronous
dispatcher cannot provide the completed subscriber-execution boundary this
runner requires.

### Configure publication storage and all six tables

Publication storage has three independent selections:

| Responsibility | Explicit selection | Omitted default |
| --- | --- | --- |
| Completed fan-out cursor | `DbalPublicationCursorStore` / `DbalPublicationCursorStoreSchema` `table: DbalTableName` | `publication_cursors` |
| Aggregated failure | `DbalPublicationFailureTables(failureTable: ...)` | `publication_failures` |
| Failed handler snapshots | `DbalPublicationFailureTables(handlerFailureTable: ...)` | `publication_handler_failures` |

Pass the same cursor `table` to its schema and runtime store, and the same failure `tables` to
`DbalPublicationFailureRecorderSchema` and `DbalPublicationFailureRecorder`. Existing positional construction,
`connection: $connection` and zero-argument schemas remain supported. Omitted selections retain exactly their
own defaults, not another instance's choices. For example, `new DbalPublicationFailureTables(failureTable:
'orders_errors')` intentionally retains `publication_handler_failures`; selecting only `handlerFailureTable`
retains `publication_failures`. Configuring the cursor alone does not configure either failure table.

This complete executable composition uses all six selected tables with the existing aggregate, projection and
publication operations above. The functional journey runs both this variant and the unchanged default variant:

```php-inline
--8<-- "tests/Documentation/EventSourcingGuideExample.php:configured-six-table-composition"
```

Import these selections from `Fight\Common\Adapter\EventSourcing\Dbal` and `DbalTableName` from
`Fight\Common\Adapter\Persistence\Doctrine`. The connection and complete mapper are composed as above. Each
independent worker connection must receive the same relevant selections explicitly; no implicit environment or
global configuration is read. Consumers own names, privileges, database/schema choice and deployment sequencing.

The shared `[A-Za-z_][A-Za-z0-9_]{0,62}` limits apply to each name. Reserved words and mixed case are quoted
through the actual platform, while unsafe, prequoted or qualified names raise `InvalidArgumentException` at
configuration. The failure pair rejects names equal ignoring ASCII case. Consumers also avoid cross-capability
and unrelated-table collisions and respect server casing settings. All publication identities, positions and
snapshot fields remain bound data. DBAL generates table-specific primary/index/foreign-key names; the selected
handler table's composite foreign key references the selected failure table with the existing delete cascade.

Configuration and `schema()` do no SQL. Explicit `install()` creates only missing selected tables (parent before
handler), without validating, repairing or replacing existing columns or foreign keys. In particular, a partial
rename beside an existing handler table does **not** retarget its old foreign key. Consumers must prepare a
coherent schema themselves before changing a live selection; naming is not a migration tool. Missing/incompatible
selected storage raises existing DBAL errors on use, without implicit installation or fallback to populated
defaults. Installation never renames, migrates or copies old cursor/failure data. A missing cursor row in newly
selected storage means zero there, not recovered publication progress: switching storage can redispatch history.

Cursor loads, monotonic saves and duplicate-key recovery all use the selected cursor table. Like checkpoint
saves, cursor saves isolate insert attempts in a savepoint when the caller owns the DBAL transaction and do not
report an unrelated uniqueness conflict as saved progress. Parent and ordered handler snapshots are recorded
atomically under their selected names; recording failure rolls back the attempt, and retries retain the first
evidence per publication name/global position. On Oracle MySQL, both diagnostic
columns compare publication names exactly, like the cursor. See [the upgrade steps](#upgrade-mysql-publication-failure-keys)
for existing tables. Stored columns, bounded diagnostics and delivery semantics below are unchanged. There is
no new reset, automatic replay, exactly-once guarantee or public query.

### Poll and diagnose

A worker can invoke one bounded poll at a time:

```php-inline
--8<-- "tests/Documentation/EventSourcingGuideExample.php:publication-run"
```

For each stored event, synchronous dispatch invokes event-specific handlers in
descending priority order, followed by `AllEvents` handlers in descending
priority order. If a subscriber throws, dispatch
continues through every handler in both phases. Once fan-out is complete, all
handler failures are reported in invocation order by one `EventDispatchFailed`
exception.

The runner catches only that completed-fan-out failure, converts it to one
portable `EventPublicationFailure`, records it, and advances the publication
cursor after the failure is recorded. A subscriber failure therefore does not
automatically retry that event. An exception raised while resolving or
preparing handlers is not proof of completed fan-out; it propagates without
cursor advancement.

Delivery can still be duplicated. If the process crashes after successful
dispatch, or after failure recording, but before the cursor is saved, the next
poll dispatches the stored event again. A cursor-store failure has the same
effect. Subscribers should therefore tolerate duplicate delivery when their
side effects require it. Unlike a projection checkpoint, a publication cursor
has no reset operation in 1.2 because subscribers are not required to be
idempotent.

The logging decorator logs before delegation.
A logger or recorder infrastructure failure propagates and blocks cursor
advancement; a retry can therefore produce a duplicate log. The DBAL recorder
keeps the first evidence for a stable publication name and global position.
After a uniqueness failure, it accepts the retry only if it can confirm
a committed parent row and at least one matching handler row for that key.
The application connection needs write access to its selected diagnostic tables
and read access to `publication_name` and `global_position` on both tables for
this check. It does not need to read the other diagnostic columns. If those
reads are denied, the retry fails and the cursor stays unchanged.

Manage transactions through DBAL. Call the recorder on an idle connection with
DBAL auto-commit enabled. It rejects an active caller transaction or disabled
auto-commit before writing diagnostics, leaving the caller's transaction untouched
and preventing the runner from advancing its cursor. After a uniqueness failure,
the recorder still refuses to count evidence while a transaction is active.
Keep SQLite's `PRAGMA read_uncommitted` off; otherwise the recorder refuses to
confirm a retry. PostgreSQL does not permit dirty reads, even at `READ UNCOMMITTED`.
On MySQL-compatible transactional storage, the retry check uses a shared locking
read on both rows, so it can wait for a concurrent write to finish rather than
count its uncommitted data. A lock timeout or any other failed proof blocks cursor
advancement.
The record is durable operational evidence.
It has no public query API in Fight Common 1.2.

Failure evidence includes handler identity, exception class, an integer code, and a
control-safe, valid UTF-8 diagnostic limited to 4 KiB. String codes such as PDO
SQLSTATEs are recorded as integer `0`, not converted to numbers. A SQLSTATE already
in the exception message can still appear in the diagnostic. Apart from normalization
and the size limit, consumer exception messages are persisted and logged
verbatim: Fight Common does not detect or redact secrets. Make every exception
message safe to persist and log. Payloads, message metadata, stack traces, and
the original throwable are not retained in the portable record.

Fight Common 1.2 provides no automatic or targeted replay of publication
failures. Whole-stream or failed-handler replay, including any interpretation
of historical handler identities after refactors, remains application-owned.

## Six-table schema and SQL-path inventory

This inventory covers TICKET-00053's complete DBAL Event Sourcing boundary. Physical defaults below occur only
in explicit default selections (and the Event Store's retained default index-name choice); runtime paths use the
selected, platform-quoted identifier. `database/` contains no alternative Event Sourcing SQL definitions.

| Default / selection owner | Schema and explicit installation | Every runtime SQL responsibility |
| --- | --- | --- |
| `event_store_events` / `DbalEventStoreTables::eventTable()` | [DbalEventStoreSchema](https://github.com/johnnickell/fight-common/blob/develop/src/Adapter/EventSourcing/Dbal/DbalEventStoreSchema.php) `schema()` creates columns, primary and stream/message unique keys; `install()` checks selected existence and creates missing storage | [DbalEventStore](https://github.com/johnnickell/fight-common/blob/develop/src/Adapter/EventSourcing/Dbal/DbalEventStore.php) `append()` stream count, message-identity lookup and insert; `readStream()`; `readAllAfter()`; post-rollback `isExactRetry()`, `streamVersion()` and `hasExistingMessageId()` |
| `event_store_global_position` / `DbalEventStoreTables::globalPositionTable()` | Same schema defines singleton/position; installer checks/initializes the selected singleton at zero | Same store `append()` SQLite writer-reservation update, sequence read (server `FOR UPDATE`) and sequence update in the append transaction |
| `projection_checkpoints` / explicit `DbalTableName` | [DbalProjectionCheckpointStoreSchema](https://github.com/johnnickell/fight-common/blob/develop/src/Adapter/EventSourcing/Dbal/DbalProjectionCheckpointStoreSchema.php) `schema()` defines selected table/key; `install()` checks/creates selected storage | [DbalProjectionCheckpointStore](https://github.com/johnnickell/fight-common/blob/develop/src/Adapter/EventSourcing/Dbal/DbalProjectionCheckpointStore.php) `load()`, `save()` conditional `advance()`/isolated insert/duplicate recovery that verifies progress by key, and `reset()` update/insert/duplicate recovery |
| `publication_cursors` / explicit `DbalTableName` | [DbalPublicationCursorStoreSchema](https://github.com/johnnickell/fight-common/blob/develop/src/Adapter/EventSourcing/Dbal/DbalPublicationCursorStoreSchema.php) `schema()` defines selected table/key; `install()` checks/creates selected storage | [DbalPublicationCursorStore](https://github.com/johnnickell/fight-common/blob/develop/src/Adapter/EventSourcing/Dbal/DbalPublicationCursorStore.php) `load()`, `save()` conditional `advance()`/isolated insert/duplicate recovery that verifies progress by key; no reset |
| `publication_failures` / `DbalPublicationFailureTables::failureTable()` | [DbalPublicationFailureRecorderSchema](https://github.com/johnnickell/fight-common/blob/develop/src/Adapter/EventSourcing/Dbal/DbalPublicationFailureRecorderSchema.php) `schema()` defines parent/key; `install()` checks/creates selected parent first | [DbalPublicationFailureRecorder](https://github.com/johnnickell/fight-common/blob/develop/src/Adapter/EventSourcing/Dbal/DbalPublicationFailureRecorder.php) `record()` selected parent insert inside the shared parent/handler transaction; after a uniqueness rollback, checks for a committed selected parent and at least one committed handler snapshot for the same key |
| `publication_handler_failures` / `DbalPublicationFailureTables::handlerFailureTable()` | Same schema defines handler columns/key and selected-parent composite FK/cascade; installer checks/creates selected handler after parent | Same recorder `record()` inserts ordered snapshots into the selected handler table inside that transaction |

Aggregate repositories, `ProjectionRunner` and `EventPublicationRunner` use inward ports, not separate SQL.
Schema objects derive from selected assets; parameter binding still governs values. The default/configured
functional journey consumes the actual Event Store, checkpoint, cursor and recorder adapters. Three-platform
conformance owns durable/retry/concurrency and atomicity evidence; the combined SQLite journey does not replace it.
