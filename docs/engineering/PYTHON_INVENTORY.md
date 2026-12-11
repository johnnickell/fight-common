# Python tooling inventory

The quality runner moved from Bash to PHP without removing Python. This inventory records decisions for the remaining Python tooling and identifies alternatives to evaluate for open items. Those alternatives do not authorize new prerequisites.

## Offline planning — TASK-00222

| Tracked file | Entry point or caller | Runtime and disposition |
| --- | --- | --- |
| `scripts/planning_portfolio.py` | Retained for archive apply and parity. Build preflight and final validation call the PHP `bin/planning-check` wrapper read-only. | **Retain until TASK-00317.** See [offline planning setup](LOCAL_TOOLING.md#offline-planning) for the PHP runtime choices. |
| `scripts/archive_planning.py` | `bin/archive-planning` (dry run or explicit `--apply`); apply invokes `scripts/planning_portfolio.py --write` using the same Python interpreter. | **Retain.** The Python 3 standard library handles terminal-state checks, filesystem moves and relative Markdown links. Apply includes tracked and unignored Markdown, preserves link anchors and refreshes views without PHP or Docker. |

TASK-00316 moved `bin/planning-check` to PHP. TASK-00317 owns the archive cutover and removal of the retained Python planner. The public wrapper names and ordinary read-only check are unchanged.

[The original TASK record](../../planning/tasks/archive/00222-TASK.md#completion-notes) summarizes the offline command comparisons, including refused writes, byte-equivalent generated views and archive apply on synthetic records only.

## Host build, runtime and databases — TASK-00223

These paths operate where checkout bytes, native Docker/Compose, Git registrations and receipts are visible. TASK-00319 moves build evidence, admission and native runtime dispatch to host PHP in `scripts/LocalTooling`. It does not mount the Docker socket or move native effects into a container.

| Tracked file | Entry point or caller | Runtime and disposition |
| --- | --- | --- |
| `scripts/build.py`, `scripts/runtime.py` | Former launchers for `bin/build` and `bin/runtime`. | **Removed.** The wrappers now use `bin/host-php`. |
| `scripts/__init__.py`, former `scripts/local_tooling/__init__.py` | Python package markers. | **Retain the outer marker.** TASK-00326 removes the inner marker with its release-only modules. |
| `scripts/local_tooling/build_cache.py`, `scripts/local_tooling/build_lock.py` | Former host build evidence, admission and pending-marker modules. | **Migrated to host PHP.** The original receipt paths, lock and marker remain; the fingerprint format changes. |
| Former `scripts/local_tooling/{runtime,preparation,resources}.py` | Release cleanup's project identity and native inventories. | **Removed by TASK-00326.** Release cleanup uses the exported candidate's host PHP runtime guards. |
| Former `scripts/local_tooling/{source,publication,worktrunk}.py` and guarded actions in `runtime.py` | `bin/runtime check-consumers`, `bin/runtime finish` and runtime-free fixture removal. | **Migrated to host PHP.** `scripts/LocalTooling` owns the consumer, filesystem, publication and Worktrunk checks. See [Local tooling](LOCAL_TOOLING.md#retire-docker-before-source). |
| `scripts/retire-legacy-databases.py` | Runtime `down`, via `legacy_down` in `etc/local-tooling.json`, when historical receipts exist. | **Retain.** The adapter selects receipts by exact recorded creator and calls the original owner. Compose labels cannot resolve old per-run liabilities; even a shell loop needs fail-closed JSON parsing. |
| `bin/.disposable-database-lifecycle.py` | Legacy adapter and direct `cleanup --receipt` recovery in [local tooling](LOCAL_TOOLING.md#maintainer-ownership). | **Retain.** Historical JSON receipts hold exact native IDs and partial lifecycle state. Their original reader checks objects and consumers before effects. Compose teardown cannot substitute for it; no receipt conversion or liability retirement was authorized. |
| `bin/database-runtime` | One-off locator `check` and `down` on 1.4. | **Remove from develop only.** No develop wrapper calls it. The same executable remains in `v1.4.2` and `origin/1.4`, where the one-off wrapper calls both actions. [Maintenance tooling](../maintenance-tooling.md) names the correct checkout. Develop's receipt recovery is unchanged. |
| `scripts/qualify_phpcs_enforcement.py` (removed) | Replaced by `bin/qualify-phpcs-enforcement` in [coding standard](../coding-standard.md), not a default build or release stage. | **Migrated to host PHP.** Native Docker status, diagnostic identifiers, fixer bytes, the read-only mount and per-call timeouts remain checked. `bin/host-php` selects compatible host PHP or an explicitly prepared, checksum-verified fallback. |

[The TASK record](../../planning/tasks/archive/00223-TASK.md#completion-notes) links wrapper, runtime and receipt evidence. Removal and receipt policy are unchanged.

## Docs, identity and image trust — TASK-00224

The docs image (`etc/docker/python/Dockerfile`, `requirements.txt`) supplies pinned Python, MkDocs and validator dependencies. The Docs workflow calls `bin/docs validate`, which prepares the image and runs validation in one disposable container. The full gate runs the same validation using the image built by `bin/.build-prepare`. `bin/docs preview` and `build` invoke third-party MkDocs, which is outside the migration scope. The PHP tooling image no longer installs Python for its OS trust check.

[TASK-00322](../../planning/tasks/00322-TASK.md) replaces the three Python identity helpers with the PHP
generator, validator and shared geometry under `scripts/`. Its docs-image PHP path is shared by standalone
and prepared validation; see the [maintainer commands](../identity.md#reproduction).
[TASK-00324](../../planning/tasks/00324-TASK.md) replaces the generated site validator with PHP. After strict
MkDocs generation, `scripts/validate_docs_artifact.php` reads `site` and checks routes and links, parsed HTML
and metadata, font and license hashes, identity SVGs, and CSS rules and contrast.
[TASK-00325](../../planning/tasks/00325-TASK.md) replaces the Python workflow validator. Standalone and prepared
validation call `php scripts/validate_docs_workflow.php .github/workflows/docs.yml` in the docs image. Debian's
Symfony YAML package preserves the unquoted `on` key and distinguishes Boolean `false` from the string `'false'`.
PyYAML and `pyyaml_env_tag` remain pinned for MkDocs configuration, not for the PHP validator.
The checks below still use Python.

| Tracked file or embedded path | Entry point or caller | Runtime and disposition |
| --- | --- | --- |
| `scripts/validate_readme.py` | `bin/docs validate` checks the repository README and mirrored site inputs. | **Retain.** It renders with the installed Python-Markdown engine before checking image variants, raw HTML, links and fragments. A text scanner misses rendered semantics; PHP DOM can inspect HTML but can't produce equivalent Markdown HTML itself. A separate PHP Markdown engine would need a parity suite for link, anchor, HTML and local preview behavior. |
| `etc/docker/python/Dockerfile` | `bin/docs` and build preparation. | **Retain the two embedded assertions.** The pre-install command imports pip's vendored certifi to get its actual version and inspects Python's loaded OS roots; the post-install command imports installed certifi separately. `pip show certifi` cannot identify pip's vendored copy. Shell path or metadata guesses would not verify the modules pip and Python actually load. An OpenSSL CLI bundle scan could replace only the OS portion; it would not remove either Python call and would no longer exercise Python's default SSL context. |
| `etc/docker/php/Dockerfile` | `bin/up`, build preparation and release certifier image preparation. | **Replace.** Use the base PHP CLI's OpenSSL support to parse certificate subjects in the same default OS bundle. No Composer packages, extension build or Python install is needed. The helper rejects unreadable, empty and malformed bundles as well as the affected common name. |
| `docs/contributing.md` image audit | Manual network-disabled checks of the PHP and docs images. | **Split.** Use the PHP image's own bundle helper and Debian package metadata for that image. Retain Python only in the docs image, where actual import paths distinguish installed certifi from pip-vendored certifi and `ssl` loads each bundle independently. `openssl` and `sha256sum` could report bundle contents and hashes but cannot identify those modules or their bundle paths without Python. Missing certifi imports now fail the docs-image audit instead of silently omitting a store. |

[The TASK record](../../planning/tasks/archive/00224-TASK.md#completion-notes) records generated-byte, controlled-failure and image evidence.

## Release — TASK-00225

[TASK-00326](../../planning/tasks/00326-TASK.md) moved the two workspace helpers retained by
[TASK-00225](../../planning/tasks/archive/00225-TASK.md#completion-notes) to host PHP. Before preparing an
image, the candidate's setup helper derives the existing project identity from the physical export path.
Cleanup verifies that identity, runs the exported candidate's `bin/down`, then uses its native ownership
and consumer guards before removing any remaining project volumes and reserved image tags. The source stays
in place if native absence cannot be verified. Exact-candidate, archive and installed-consumer checks are unchanged.

Host Python 3 still runs the separate handoff placement lock and atomic rename in `bin/release` from
[TASK-00309](../../planning/tasks/00309-TASK.md). TASK-00326 did not change finalization.

## Inventory boundary

Checked the tracked tree for `*.py`, interpreter shebangs, Python commands/imports, heredocs and documented invocations, then followed the scripts, wrappers, local/CI configs and release guide. The original inventory baseline had 21 tracked `.py` files and one extensionless Python executable (`bin/database-runtime`). Historical planning examples (including the older TASK-00174 image audit) are evidence, not additional live entry points. Generated `vendor`, bytecode, output and local evidence are not owned sources. Package dependencies and MkDocs plugins are not migration targets; the pinned image definition, Python calls in wrappers and trust probes above are owned.
