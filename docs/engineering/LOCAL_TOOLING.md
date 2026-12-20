# Local Docker, worktrees and build evidence

Use these commands with Git, Docker with native Compose v2 `!override` support, and the normal dependency
access. Build, quality, docs, native runtime and release commands also need host PHP CLI 8.5 or
newer with `pcntl` and `posix`. The commands prefer compatible installed PHP. If it is unavailable, run `./bin/host-php --setup`
explicitly to prepare the checksum-verified PHP 8.5.8 fallback. This standalone pin is outside the image patch
and stays in place until [TASK-00344](../../planning/tasks/00344-TASK.md) removes the download. Ordinary commands
never download host PHP. Tests and Docs CI require runner PHP 8.5.14 or a later 8.5 patch; this does not raise
the local host tooling requirement.

`runtime check-consumers` and `runtime finish` use host PHP and native `lsof`. Guarded source removal also
needs Worktrunk with `remove --foreground --format=json --yes`; delivered cleanup needs the authenticated
GitHub CLI for read-only PR verification. Normal development commands do not require host Python. MkDocs and
Python-Markdown run in the docs image. For optional [historical run inventory and recovery](#historical-run-evidence),
`fight-run-cleanup` requires host Python 3.11+. The
[explicit fallback for a retired database receipt without a locator](#fallback-for-a-retired-creator-without-a-locator)
and [older 1.4 maintenance tooling](../maintenance-tooling.md) require host Python 3. Ordinary `down` and
PHP direct recovery do not use Python.

## Worktree layout support

New isolated source goes at `<main-parent>/.worktrees/<main-basename>/source/<slug>`. Resolve main using the
Git common directory and registered worktrees, even when starting in a linked subdirectory. Work, Build and Sync
reuse an explicit registration or the existing TASK/PR checkout before allocating. For a fresh Common checkout
use the target's `.config/fight-worktree-layout` (`sibling-v1`) and an exact, vacant, unaliased source slot.
Common's native `git worktree add` accepts that absolute path. Verify registration, branch and full revision
before recording the checkout in the existing run. A failed allocation never falls back to main.

Keep shared workflow records under the canonical main `.runs/` using the [shared evidence layout](../../planning/agents/shared-workflows.md#ignored-evidence).
Use project, TASK, run and revision to find evidence across sessions; host paths stay in local receipts. Land uses
the registered path or exact surviving locator for teardown, not the allocation default.

Each sibling checkout has a private `runtime/<compose-project>/` directory beside `source/`, with its locator,
Compose files and disposable Composer cache and gate reports under `output/`. Read its exact path with
`./bin/runtime inspect --worktree /absolute/checkout`. This directory and the source are never mounted through
main or through their shared parent. Composer dependencies and other checkout-local gate artifacts stay in the
isolated source; main's paths and data are unchanged.

Existing checkouts, locators and legacy `var/worktrees/<project>` and `.runs/compose/<project>` state stay where
they are. An alias, competing runtime locations or a mismatched locator holds the affected action. To roll back
new allocations, remove the declaration but keep both readers; do not move registrations, state or evidence.

## Historical run evidence

Inventory is optional maintenance, not part of Build, Land or normal library setup. If `fight-run-cleanup --help`
is unavailable, follow the [Agent OS Harness installation or update instructions](https://github.com/johnnickell/fight-agent-os/blob/develop/harness/pi/README.md#install-the-global-workspace-command).
An operator installs from a reviewed Agent OS checkout at a safe boundary after active work finishes, checks the
installation with `./bin/install-harness --check`, and starts a new Pi process to load it. Do not update the Harness
from an active Common run. The cleanup tool needs host Python 3.11+ and Git.

### Inventory without changing evidence

From a registered checkout, use the installed supplier for the canonical `.runs/` top level:

```sh
(
  unset GIT_LITERAL_PATHSPECS GIT_GLOB_PATHSPECS GIT_NOGLOB_PATHSPECS GIT_ICASE_PATHSPECS
  fight-run-cleanup -C "$(git rev-parse --show-toplevel)" inventory
)
```

Save exact paths and raw output in a private ignored TASK run, outside any candidate batch. If the tool is
unavailable, record that limit. Use `git worktree list --porcelain` and `git rev-parse --git-common-dir` to
identify and cross-check canonical main. There, use `ls -ld .runs` to check the root without following links;
if it is a real readable directory, use `ls -lA .runs` for its immediate entries. A missing root is empty;
a denied or partial listing, unknown registration or aliased root is unresolved, not empty. The fallback
is for reporting only. Do not scan transcript bodies or recurse across `.runs/`.

Distinguish loose TASK logs, direct TASK directories and the old Land tree by name and file type. Use known
handoffs, owner records and exact historical citations to trace them; if needed, list only immediate children
of the exact directory. Unclassified names and incomplete references stay in place. Report counts by
disposition and who owns each hold. These Common retention decisions supplement the supplier's defaults;
no inventory checks consumers or grants permission to move anything.

| Disposition | Owner and rule |
|---|---|
| Keep | The coordinator owns Build and locks; TASK run owners and handoff authors own Work/Land and shared handoffs. Review and QA each own their reports. Keep the old Land tree, cited direct TASK paths, notes, archive links, release evidence, database receipts and surviving locators with their existing owners. Git checkout and runtime retirement stay with their existing lifecycle tools. |
| Unresolved | The repository maintainer routes loose logs, uncited direct TASK directories, and other unknown entries to their actual owners. An active, shared, aliased, unowned or unreadable entry stays in place; age, branch state and a completed TASK are not evidence of inactivity. |
| Relocate or retire | An owner proposes exact inactive paths, documents every reader and reference, and obtains separate authorization for that batch. Relocation supplies a verified new locator; retirement parks a reversible copy, never purges it. |

### Find retained evidence from a fresh session

Start in a surviving registered Common checkout. Use the TASK ID and saved run ID or exact historical
citation to find the handoff under canonical main, not under retired source. Open only the known handoff or
receipt locally; do not feed it to a model or publish it. Use the original local archive and release pointers.
For MySQL and PostgreSQL, keep the original receipt and exact creator/locator and follow
[database recovery](#recover-a-historical-database-receipt); use its explicit fallback only when no locator survives.
Do not run recovery just to check that a reference resolves.

### Qualify and recover a selected batch

Record the installed revision and follow the [provider's batch procedure](https://github.com/johnnickell/fight-agent-os/blob/develop/harness/pi/RUN_CLEANUP.md).
Review the exact owner rules and keep the private manifest outside the selected paths. A preview grants no
permission to apply. Before apply or undo, the owner keeps the paths inactive and the supplier rechecks
ownership, host and Docker readers, Git registrations, locks, destination vacancy and the recorded hashes and
modes. For a peer's configured bind alias, require proof of separation from **both** endpoints. If proof is
missing or changes, retain the hold; do not stop peers, bypass checks or move registered source.

After interruption, retain the manifest and use `inspect`; retry the exact `apply` or `undo` only for the
verified remaining work. Use `resolve` for exact original references and verify bytes and modes after undo.
If the state cannot be qualified, stop and ask the owner; do not edit the manifest. Repeat inventory and
record what moved, what stayed, pending owner decisions, and completed timings separately from held attempts.
Without an authorized batch, stop at inventory and retention, and rehearse effects only on disposable data.

## Select the checkout

`bin/up` and `bin/down` without a selector always operate on the canonical main checkout. From an isolated
registered worktree, explicitly select it for lifecycle commands. Tooling, Composer and focused wrappers inside
that worktree select its project automatically. Do not set ambient `COMPOSE_FILE` or `COMPOSE_PROJECT_NAME` to
choose a target; the wrapper selects files, project and environment explicitly.

```sh
./bin/up                                      # Main stack
./bin/down                                    # Main down, named data volumes retained
./bin/up --worktree /absolute/registered/path  # One isolated stack
./bin/down --worktree /absolute/registered/path
```

Git registrations resolve paths, branches and unambiguous short names. Ambiguity fails before effects. Each
worktree's project hashes the canonical repository and exact checkout path, so branches may change without
renaming its resources. Worktree ports bind dynamically on loopback; inspect the actual published port with
`./bin/runtime docker compose ps`. To select a checkout explicitly, put `--worktree SELECTOR` before or after
`compose ps`. Put `--` before the native command to stop parsing wrapper options. Inside the native command,
`--` and everything after it go to Docker unchanged. Compose health is not proof of an application/browser journey. No shared
ingress, custom DNS, certificate enrollment, database migrations or imported main data is implicit.

From the selected isolated checkout prepare dependencies/runtime with:

```sh
./bin/up --worktree "$PWD"
./bin/composer update --no-interaction --prefer-dist --no-progress
./bin/build
./bin/build --force                           # Deliberate fresh application gate
./bin/exec php --version
./bin/runtime inspect
```

`bin/up --worktree PATH --build-only` builds service images without starting the stack. Use `./bin/build --force`
to refresh stale service and docs images and run the full gate; both image builds pull the current PHP 8.5 base
and reject anything older than 8.5.14. This repository's tooling
service is `php`. On a cache miss, `./bin/build` runs the same `php scripts/quality.php` gate as
`./bin/quality` in that service. Static checks run first and stop on failure. The test phase runs two
lanes: Unit and exact coverage in one; Integration then Functional in the other. Only the second lane uses
MySQL and PostgreSQL. The lanes have separate temporary directories and PHPUnit caches, and only Unit writes
coverage. The build waits for both exits, reports each lane's result and fails if either fails or takes more
than 20 minutes. The Linux supervisors in the PHP image adopt orphaned fixture processes, including those that
change sessions. On a lane timeout or supervisor HUP, INT, or TERM, they stop and reap owned descendants before
returning; the outer supervisor removes run scratch after all descendants exit.
Run `./bin/quality` from the checkout you want to check. Its only option, `--serial`, runs the same PHP checks
and suites without overlap for diagnosis. Neither form is a full build receipt. The full gate prepares the
selected docs image, then uses it for the validators and strict MkDocs in one disposable container.
Standalone `./bin/docs validate` prepares its own image and runs the same validation. The host PHP runtime
selects the checkout and dispatches Docker. Inside the docs image, the identity tools and the README and
site validators use PHP CLI with DOM (and zlib for identity). The README validator checks HTML from the
installed Python-Markdown renderer. The site validator reads `site` after strict MkDocs and fails the command
if it finds a defect. The Pages workflow validator uses the same patched PHP CLI and code from Debian's
`php-symfony-yaml` package, without installing Debian's PHP executable. These checks need neither Composer nor a separate PHP service. MkDocs and the Markdown renderer
run in the docs image. Offline planning and receipt verification run on the host.

For the host tooling migration ([TASK-00319](../../planning/tasks/archive/00319-TASK.md)), keep the docs handoff:
`bin/docs --prepare-image` builds the selected docs image under the existing `docs-image` pending-marker
protocol before runtime fingerprinting. `bin/docs --validate-prepared` runs validation with that image and
no rebuild, through `--build-phase docs-validation` and `scripts/build-step.sh`, which preserves the exit
and clears the marker after the container finishes. Keep the checkout mount and image override intact.
The host owns preparation and locking; PHP, MkDocs and the Python-Markdown renderer run inside the docs image.
See the [Python tooling inventory](PYTHON_INVENTORY.md) for the remaining host and docs helpers.
Main and worktrees have separate images, networks, source mounts and generated output. The native Git common
directory is mounted read-only so linked-worktree locators function without a metadata copy.

## Offline planning

`./bin/planning-check` validates records and generated views without writing. Use `./bin/planning-check --write`
to close eligible parents and refresh views after validation. `./bin/archive-planning` previews eligible moves by default; inspect the preview before
explicitly requesting `--apply`. Both commands work without Python or Composer dependencies.

The shared selector prefers host PHP CLI 8.5 or later with `proc_open` and `proc_close`; with that PHP and Git, no
Docker access is needed. Otherwise it uses the running PHP service with the exact checkout mounted, or a
network-disabled disposable container from that checkout's prepared local PHP image. The disposable checkout
mount is read-only unless `--write` or `--apply` is requested. Linked worktrees also need their Git metadata mounted read-only.
Running services keep their existing user and mount permissions; validation does not ask for write access.

```text
planning-check / archive-planning
  |-- compatible host PHP -----------------------> run selected command
  |-- else, exact running service qualifies -----> run selected command
  |-- else, local image with exact mounts -------> run selected command
  `-- else --------------------------------------> explain setup
```

Once PHP starts the command, its exit is final. If neither container route is ready, explicitly prepare the image: `./bin/up --worktree "$(pwd -P)" --build-only`.
This container fallback applies to the two planning commands; `up` and `build` need the host PHP described above.
Build's read-only planning checks use the prepared host PHP pin if the PHP on PATH does not qualify.
Neither planning command starts Compose, builds or pulls images, or retries a command that has started.
Archive apply refreshes the views in the same PHP process. It still uses Git to check checkout scope.

## Two caches with different lifetimes

Docker's ordinary shared builder retains downloaded layers and build cache across worktrees. Lifecycle down
never runs a machine-wide prune, clears a shared builder or force-removes an immutable image ID. Isolated down
removes only reserved task image tags, project containers, private networks and disposable named volumes.
Main down preserves named data volumes. Unknown resource labels and foreign consumers, including stopped
containers, hold the affected teardown instead of being treated as disposable.

A normal `bin/build` first runs offline planning validation freshly and repeats it at the end of a full gate.
Both checks use compatible installed PHP or the verified host bootstrap, without changing standalone planning's
runtime order. The PHP migration changes the fingerprint
format: the first build cannot reuse an old Python receipt. The checkout-local `var/build.json` identifies
a full-gate receipt and log under ignored `.runs/build/`. A pointer to a pending receipt cannot qualify for reuse:
only replacing that receipt with its complete, digest-matching success record makes the pointer valid. Reuse
requires identical source, installed dependencies/lockfile, governing instructions, environment, actual image/container/runtime
identities and generated artifacts, plus unchanged original evidence. Ordinary planning record Markdown is
excluded from application inputs; planning conventions, agent instructions, ADRs, templates and executable
planning inputs remain covered. Symlink targets and bytes/modes are covered. Missing, changed or unreadable
evidence cannot qualify a hit. `./bin/build` and `./bin/quality` share a checkout lock, taken before
preparation can change containers, dependencies, or reports. During preparation or the full gate,
Ctrl-C waits for the entire current preparation or gate script to return, including any later commands
in that script. The scripts run outside the terminal's process group; a retry refuses the lock while
the first command drains. A standalone Quality run waits for its PHP command to return.

`var/build.pending` is written just before launching a Docker client that can change checkout resources.
A missing/stopped PHP service, an older PHP image without the required supervisor, or another preflight
failure does not leave a hold. Use `./bin/build` to prepare or upgrade the service. If the client
itself disconnects, the PHP supervisor clears the hold only after reaping the command and its descendants;
the docs container clears it after validation exits. If Docker never confirms completion, including an
uncertain image or service operation, the hold may remain. Do not delete it to force a retry: first confirm
that the named step and any Docker operations it started are no longer running in this checkout's
project. If necessary, use the documented checkout-scoped teardown with separate authority, then remove
the hold and retry. These protections cover builds and quality runs, not manual Compose, Composer or
focused test commands; do not run those against the same resources while a build is active.

After planning, a normal build checks for reuse before preparation. A hit may query Docker and probe
running services, but does not build images, start services, run Composer update, or rerun the gate.
Stopped or unavailable services cannot qualify. A miss reports its reason, then runs the usual preparation
and full gate. If initial source or runtime fingerprinting fails after preparation, the gate still runs.
The receipt keeps the gate's actual `exit`, records a safe `verification_error` and publishes no cache
pointer. If the gate passed, `verification_exit` and `./bin/build` still report failure because tested
content could not be verified. A nonzero gate exit keeps its original status. This receipt alone is not
verified evidence; see [Testing](standards/Testing.md#local-acceptance-and-hosted-delivery) for separately
established evidence. `--force` skips reuse and invalidates the pointer before fresh execution; failures never
publish a success. Runtime recreation invalidates reuse even when image layers are cached. Report fresh
planning separately from the named original application receipt. A cache hit is not independent Review or QA
acceptance and does not authorize publication or merge.

The selected runtime directory contains generated Compose configuration and a locator, not a second resource
inventory or a worker/PID admission ledger. Application boot never depends on `.runs/`.
Keep evidence while consumed; record final results in the existing work record/PR before retiring exact owned
scratch and generated output. Preserve unknown/unique data and unrelated sessions. No new TASK record is
required for this explicitly authorized rollout.

## Retire Docker before source

The `bin/runtime finish` command below first guards the outcome's location, then runs public
`bin/down --worktree PATH` before inspecting source for removal. Repeating it uses native Docker inventories;
unavailable inventory is an error. Preserve the locator until source retirement.
Do not delete source with raw Git/rm, force Worktrunk or bypass its hooks.

From a checkout outside the target, check for consumers before disposing of known ignored output:

```sh
./bin/runtime check-consumers --worktree /absolute/registered/path
```

Run the command after isolated teardown. Exit zero and `consumers_absent: true` identify the checkout
that was inspected. The guard inventories mounts, including stopped containers, before probing processes.
A missing unrelated bind does not hold removal if the guard can prove an absent component under a readable
ancestor and verify separation from source and runtime by path and filesystem identity. A dangling link,
unreadable ancestor or unresolved overlap still holds. For source and runtime alike, a direct bind holds disposal;
a parent bind qualifies only when the relative path is verified and its live container has complete process
visibility and no consumer. Host checks remain required. Keep the shared stack running. A pass is a point-in-time
observation. Run `finish` to recheck consumers and retire the delivered checkout with all ignored contents.

After required independent acceptance, exact publication verification and durable outcome recording, run from
the canonical safe checkout:

```sh
./bin/runtime finish --worktree /absolute/registered/path   --outcome /absolute/surviving/outcome.md --published-oid FULL_OID   --pr https://github.com/OWNER/REPOSITORY/pull/NUMBER
```

Save the outcome outside the disposable source, runtime (including `output/`) and legacy Compose scratch.
Pass the file's canonical absolute path, with no symlink components. A link into or through disposable output
can stop working during retirement, even if the file itself survives. After down, finish checks the exact live PR,
ref and published OID. The shared guarded remover then requires clean tracked/untracked source, no active source consumers and no filesystem protections.
All ignored files inside the delivered task checkout are disposable, including dependency installs and
build output. Save anything needed for delivery in the PR or surviving outcome before running finish. It rechecks effective
pre/post-remove hooks in both canonical and target contexts. Only absent hooks or the exact repository hook
in `.config/wt.toml` are admitted; unknown/user/changed hooks retain source without suppressing Docker down.
Native per-invocation consent never persists trust or skips a hook. A canonical checkout missing the supported
`bin/down` must adopt it through normal delivery before removal; do not patch an active main checkout to
circumvent that hold.

If teardown or source removal is interrupted, confirm the original command and its children have stopped.
Keep the surviving outcome, exact checkout path, ref, published OID, PR URL and runtime locator. Before retrying,
inspect the Git registration and source, and check the recorded project against current Docker containers (including
stopped ones), networks, volumes and task image tags. Confirm what remains; a timeout or exit code alone does
not establish retirement. Use the last progress line to distinguish teardown, consumer checks and Worktrunk removal.
On macOS the guard inspects file and directory ACLs in batches. Run the same `finish` command from the canonical
checkout with the original arguments. If a hold names missing or changed identity, keep the remaining resources
and evidence; do not recreate deleted source or stop a peer to get past the hold.

An interruption before the first sibling locator is published can leave a private `.<project>.locator.json.*`
file beside the project runtime directory. It is not a locator. If Git still registers the exact checkout,
retry with the original path; teardown rechecks native project ownership before writing a locator. Leave any
staging file whose ownership is uncertain alone. Unknown contents inside an unlocated runtime directory still
hold teardown.

An open PR qualifies once it is ready for review and its exact head is published. Check status
does not affect cleanup. A verified merged PR also qualifies.
Finish uses Worktrunk's ordinary source and branch removal checks, without force. The remote PR branch survives.
Verify source, registration, local ref, runtime and generated config separately. If Worktrunk reports
`retained_unmerged`, the exact unchanged local ref remains pending integration; source and runtime can still
retire. If interrupted after Git removes source, finish again from main with the same arguments and surviving
locator. If an interruption leaves only the exact empty runtime directory after locator removal, finish can
remove it after checking native absence, the filesystem and consumers. It will not delete nonempty unlocated
state or unknown legacy Compose scratch. After successful retirement, repeat using the original absolute path;
do not redirect through a surviving ref.

## Runtime-free qualification fixtures

Qualification code can call `Fight\Common\Tooling\LocalTooling\WorktreeRemoval::removeFixture($root, $path, $oid)`
from `scripts/LocalTooling/WorktreeRemoval.php` with the fixture's canonical primary, exact absolute linked
checkout path and full expected commit OID. This is a PHP helper, not a `finish` option. It is only for
generated local Git fixtures, and the caller must establish ownership. Load the `Native`, `Checkout`,
`Runtime`, `SourceProtection` and `WorktreeRemoval` classes from `scripts/LocalTooling`; Composer is not needed.
The guard requires absent remotes, application declarations, runtime settings and project Docker resources,
successful native inventories and absent effective removal hooks. The existing source, ancestry, consumer
and protection checks still apply. Retry only with the original absolute path. Published delivery and
application or QA environments use the Docker-first path above.

## Local QA

Use the isolated Docker environment and the focused or full project gate above for library QA.
Common's PHP, MySQL and PostgreSQL stack has no browser application or ingress route.
For a browser check, start the consuming application's isolated environment using its own runbook,
confirm its ingress maps the worktree hostname to that environment, then open its reported HTTPS URL
and exercise the intended action. Tear down the application's route and stack with its own tools.
For Common alone, finish with `./bin/down --worktree "$PWD"` from the isolated checkout.

## Maintainer ownership

`etc/local-tooling.json` binds the local service set, gate, artifact paths and runtime probes. Update it whenever
those contracts change. `scripts/LocalTooling` owns host build, native runtime and guarded worktree removal.
[TASK-00320](../../planning/tasks/archive/00320-TASK.md) ports the guarded removal checks originally adopted from
Fight Agent OS `scripts/resource_lifecycle` at `cbdf91562b2a5a8afb1c67cb83f24891f52015c5`.
`bin/release` uses the exported candidate's host PHP helper for workspace setup and guarded cleanup, and the
original checkout's host PHP helper for handoff placement. See [release recovery](../../release/README.md#recover-from-incomplete-cleanup).
No private-path dependency, symlink or automatic synchronization is installed.
Validate these tools directly with native Compose/Worktrunk and normal gates, outside product test suites.

Common starts its owned MySQL/PostgreSQL test services in the same project, with disposable tmpfs data and no host database ports. Cache qualification includes both actual database dumps. `bin/phpunit --fast` still excludes `server-database`; the complete path uses this worktree’s databases. Build preparation uses `composer update`, including the release certifier’s fresh build of the exported candidate. `FIGHT_COMMON_DOCS_PYTHON_IMAGE` remains an explicit docs-image override whose actual image identity is covered. Development PHP images are selected per project; certification uses its exported candidate's project for the full build. Historical per-run database receipts retain their original format and recorded creator when recovered in PHP.

Local development builds set native `BUILDX_NO_DEFAULT_ATTESTATIONS=1` for the build command so cached executable layers retain a stable immutable image identity instead of a timestamped attestation index. Release/publication commands retain their own policy. Layers and actual image IDs remain verified; this does not permit publishing local images.

The installed CodeIgniter dependency’s native `vendor/codeigniter4/framework/writable/logs` tree is generated test output. Its final bytes are verified as artifacts before reuse; tracked files in output trees remain source inputs.

The PHP image installs `local.ini` with explicit readable permissions. A restrictive checkout umask must not
prevent the non-root gate user from loading its coverage mode and 512 MiB PHP memory limit.

### Recover a historical database receipt

`./bin/down` looks in the canonical checkout's ignored `.runs/database-runs/` directory. It handles
receipts in filename order, only for the exact selected creator checkout, and stops historical recovery
at the first hold. A historical hold cannot suppress independently qualified native Compose teardown.
The public `down` command still returns nonzero and names the receipt that held.

To resume a known receipt without scanning other receipts or running Compose teardown:

```sh
./bin/recover-database --receipt /absolute/path/to/receipt.json
```

Run this from its recorded creator checkout, or add `--worktree /absolute/path/to/creator` from a checkout
with the PHP tool. For a retired checkout, direct recovery requires a non-symlink runtime locator matching
its exact checkout path and project; a missing or mismatched locator stops recovery before the receipt is
changed. The receipt must be a private regular file owned by the caller. Its parent directory may be
aliased, but the receipt itself must not be a link. Use `--docker` only for an executable that addresses
the original qualified Docker endpoint. The receipt's `source` still names the historical Python script;
do not edit it to match the PHP command.

Inspect the latest `attempts` entry for specific holds. Changed identity, failed inspection, shared or stopped
consumers and uncertain allocation all hold affected cleanup. Missing mount evidence can be completed only
while the exact recorded creator still exists. Resolve those holds and retry with the same receipt. Never
replay creation or discard the receipt to bypass a hold. Preserve receipts through review and delivery.

#### Fallback for a retired creator without a locator

PHP handles direct recovery for registered checkouts and retired checkouts with an exact locator. If the
original checkout is gone, no longer registered, and never had a locator or none survives, run the retained
Python 3 reader explicitly from a surviving registered checkout of this repository:

```sh
python3 -B bin/.disposable-database-lifecycle.py cleanup \
  --worktree /absolute/physical/path/to/retired-creator \
  --receipt /absolute/path/to/receipt.json
```

Use only a known, owned receipt and the original Docker endpoint. The existing receipt must be a private
regular file owned by you, and its `source` must exactly name `bin/.disposable-database-lifecycle.py` under
that retired checkout. Use the physical path recorded at creation; do not substitute another checkout,
edit the receipt, or manufacture a locator. If a locator exists, use PHP with a matching locator; if the
locator is contradictory or a link, stop and resolve the evidence rather than using the fallback.

This command uses the original cleanup and journal logic under the same receipt lock. It handles one
receipt, cannot start the old databases, and neither scans receipts nor runs Compose. `down` and PHP direct
recovery never call it automatically. A hold still returns nonzero; preserve the receipt and resolve the
original ownership or consumer evidence before retrying.

Use `./bin/runtime docker ps` to list all selected-checkout containers and their published ports, including plain-run tool previews. `docker compose ps` lists Compose services only.
