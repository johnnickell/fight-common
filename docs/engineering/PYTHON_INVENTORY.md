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

These paths operate where checkout bytes, native Docker/Compose, Git registrations and receipts are visible. A PHP container or Docker socket mount is not a replacement for this boundary. Evaluate thin host wrappers and removal of obsolete entry points before considering a language change that would add a host prerequisite.

| Tracked file | Entry point or caller | Runtime and disposition |
| --- | --- | --- |
| `scripts/build.py`, `scripts/runtime.py` | Former launchers for `bin/build` and `bin/runtime`. | **Remove.** The wrappers use `python3 -B -m` from the checkout root, avoiding a second Python launcher or a `PYTHONPATH` override. |
| `scripts/__init__.py`, `scripts/local_tooling/__init__.py` | Direct module entry points, relative imports and release cleanup's direct `local_tooling` import. | **Keep package markers.** The outer marker anchors module lookup to the checkout rather than an installed `scripts` package. Keeping the inner package avoids changing release cleanup's import layout. Neither marker runs tooling. |
| `scripts/local_tooling/build_cache.py` | `bin/build` and its CI and release callers. | **Retain.** The fingerprint combines file modes and bytes, symlink targets, native identities and database probes. Shell needs portable equivalents for structured hashing and private JSON writes. Container PHP cannot replace the pre-image host planning/environment boundary. |
| `scripts/local_tooling/build_lock.py` | `bin/build`, `bin/quality`, `bin/docs` image preparation, and the runtime adapter. | **Retain.** The host lock prevents overlapping builds. The pending marker starts at Docker dispatch, not at preflight. An unconfirmed client exit keeps the hold until Docker work is known to have stopped. |
| `scripts/local_tooling/runtime.py` | `bin/runtime`, build cache and release cleanup. | **Retain.** Compose JSON drives checkout-specific ports, mounts and image tags. Compose alone does not check stopped consumers, bind ownership or source-free retirement. A shell rewrite would still need a JSON parser and the same ownership checks. |
| `scripts/local_tooling/preparation.py` | Runtime selection and guarded Worktrunk removal. | **Retain.** Git registrations plus canonical paths resolve exact and ambiguous locators. Git and Compose alone cannot recover a removed checkout from its private locator; a replacement would need identical path and identity checks. |
| `scripts/local_tooling/resources.py` | Runtime, build cache, removal guards and release cleanup. | **Retain.** Shared helpers treat failed native queries as errors, parse structured inventories and atomically write private state. Shell substitutions alone cannot preserve that contract; do not duplicate this in release or Compose-specific scripts. |
| `scripts/local_tooling/publication.py` | `runtime finish` delivery guard. | **Retain.** `gh` and Git report PR and ref facts but do not bind them to the checkout and exact published object. Shell would still have to parse and compare them. No publication executed for this TASK. |
| `scripts/local_tooling/source.py` | Guarded Worktrunk removal. | **Retain.** Clean Git status does not rule out private files, live mounts and host consumers, or filesystem protections. Keep the adopted host guard rather than approximating it with raw Git or shell. |
| `scripts/local_tooling/worktrunk.py` | `runtime finish` and the documented runtime-free fixture path. | **Retain.** Native Worktrunk performs non-force removal but does not supply the adapter's checks for effective hooks, exact ancestry, Docker absence and retained refs. |
| `scripts/retire-legacy-databases.py` | Runtime `down`, via `legacy_down` in `etc/local-tooling.json`. | **Retain.** The adapter selects receipts by exact recorded creator and calls the original owner. Compose labels cannot resolve old per-run liabilities; even a shell loop needs fail-closed JSON parsing. |
| `bin/.disposable-database-lifecycle.py` | Legacy adapter and direct `cleanup --receipt` recovery in [local tooling](LOCAL_TOOLING.md#maintainer-ownership). | **Retain.** Historical JSON receipts hold exact native IDs and partial lifecycle state. Their original reader checks objects and consumers before effects. Compose teardown cannot substitute for it; no receipt conversion or liability retirement was authorized. |
| `bin/database-runtime` | One-off locator `check` and `down` on 1.4. | **Remove from develop only.** No develop wrapper calls it. The same executable remains in `v1.4.2` and `origin/1.4`, where the one-off wrapper calls both actions. [Maintenance tooling](../maintenance-tooling.md) names the correct checkout. Develop's receipt recovery is unchanged. |
| `scripts/qualify_phpcs_enforcement.py` | Standalone command in [coding standard](../coding-standard.md), not a default build or release stage. | **Retain.** It checks native Docker status, JSON diagnostic identifiers and byte-exact fixer output through a read-only checkout mount with per-call timeouts. A shell rewrite needs JSON and timeout tools; container PHP would require a new assertion/process harness and no longer exercise the same host-to-Docker boundary. |

[The TASK record](../../planning/tasks/archive/00223-TASK.md#completion-notes) links wrapper, runtime and receipt evidence. Removal and receipt policy are unchanged.

## Docs, identity and image trust — TASK-00224

The docs image (`etc/docker/python/Dockerfile`, `requirements.txt`) supplies pinned Python, MkDocs and validator dependencies. The Docs workflow calls `bin/docs validate`, which prepares the image and runs validation in one disposable container. The full gate runs the same validation using the image built by `bin/.build-prepare`. `bin/docs preview` and `build` invoke third-party MkDocs, which is outside the migration scope. The PHP tooling image no longer installs Python for its OS trust check.

[TASK-00322](../../planning/tasks/00322-TASK.md) replaces the three Python identity helpers with the PHP
generator, validator and shared geometry under `scripts/`. Its docs-image PHP path is shared by standalone
and prepared validation; see the [maintainer commands](../identity.md#reproduction). The checks below still
use Python.

| Tracked file or embedded path | Entry point or caller | Runtime and disposition |
| --- | --- | --- |
| `scripts/validate_readme.py` | `bin/docs validate` checks the repository README and mirrored site inputs. | **Retain.** It renders with the installed Python-Markdown engine before checking image variants, raw HTML, links and fragments. A text scanner misses rendered semantics; PHP DOM can inspect HTML but can't produce equivalent Markdown HTML itself. A separate PHP Markdown engine would need a parity suite for link, anchor, HTML and local preview behavior. |
| `scripts/validate_docs_artifact.py` | `bin/docs validate` checks generated `site` after MkDocs. | **Retain.** It checks routes and internal links, HTML elements and metadata, font hashes, SVG and CSS rules including contrast. PHP DOM and URL helpers cover some parsing, not the current HTML-parser events and path normalization or the CSS contracts. A future port can reuse the docs-image PHP path and the same site output; grep cannot replace route and structure checks. |
| `scripts/validate_docs_workflow.py` | `bin/docs validate` checks `.github/workflows/docs.yml`. | **Retain.** The existing PyYAML dependency handles structured YAML with a local resolver that keeps unquoted `on` as a key and `false` as a boolean. The default PyYAML loader does not preserve that key. Shell text matching would miss semantic changes. Porting to the docs-image PHP path still requires a parser with qualified resolver behavior. |
| `etc/docker/python/Dockerfile` | `bin/docs` and build preparation. | **Retain the two embedded assertions.** The pre-install command imports pip's vendored certifi to get its actual version and inspects Python's loaded OS roots; the post-install command imports installed certifi separately. `pip show certifi` cannot identify pip's vendored copy. Shell path or metadata guesses would not verify the modules pip and Python actually load. An OpenSSL CLI bundle scan could replace only the OS portion; it would not remove either Python call and would no longer exercise Python's default SSL context. |
| `etc/docker/php/Dockerfile` | `bin/up`, build preparation and release certifier image preparation. | **Replace.** Use the base PHP CLI's OpenSSL support to parse certificate subjects in the same default OS bundle. No Composer packages, extension build or Python install is needed. The helper rejects unreadable, empty and malformed bundles as well as the affected common name. |
| `docs/contributing.md` image audit | Manual network-disabled checks of the PHP and docs images. | **Split.** Use the PHP image's own bundle helper and Debian package metadata for that image. Retain Python only in the docs image, where actual import paths distinguish installed certifi from pip-vendored certifi and `ssl` loads each bundle independently. `openssl` and `sha256sum` could report bundle contents and hashes but cannot identify those modules or their bundle paths without Python. Missing certifi imports now fail the docs-image audit instead of silently omitting a store. |

[The TASK record](../../planning/tasks/archive/00224-TASK.md#completion-notes) records generated-byte, controlled-failure and image evidence.

## Release — TASK-00225

| Tracked file or embedded path | Entry point or caller | Runtime and disposition |
| --- | --- | --- |
| `bin/release` lane setup heredoc | `bin/release certify`, before running default/latest/lowest dependency lanes; documented in `release/README.md`. | **Retain.** Before a certifier image is prepared, the host resolves each exported lane's physical path, reads and writes its JSON without changing other settings, and emits the path and project as a tab-separated locator. The project is `fight-common-release-` plus the first 16 SHA-256 hex digits of that physical path. Shell and a host hash tool can produce the suffix but cannot safely rewrite structured JSON without a parser. `jq` or host PHP could do the JSON work but neither is a supported host prerequisite. Container PHP would require moving image preparation before lane identity is recorded or depending on another image. |
| `bin/release` lane cleanup heredoc | Release cleanup, after the lane's guarded `bin/down`; imports the lane's own `local_tooling`. | **Retain.** The lane is a standalone exported repository, so `bin/down` treats it as canonical and does not retire its named volumes and image tags as it would for a registered worktree. The host snippet rechecks the hash-derived identity, runs the candidate's ownership/consumer guard before the sweep and before each removal, and confirms native absence before allowing source deletion. Compose alone does not provide those checks; a shell or PHP port would have to duplicate them or call back into the same candidate-owned Python modules retained in TASK-00223. A container would also need host Docker access and the original checkout identity. |

Both snippets use the host Python 3 already required by `bin/up`, `bin/build` and `bin/down`; moving just the snippets would not remove that prerequisite. Moving the cleanup into a new shared command would relocate release-specific policy without removing Python. Keep both snippets together with their caller and leave the candidate, archive and installed-consumer steps unchanged. See the [TASK evidence](../../planning/tasks/archive/00225-TASK.md#completion-notes) for the bounded checks and their limits.

## Inventory boundary

Checked the tracked tree for `*.py`, interpreter shebangs, Python commands/imports, heredocs and documented invocations, then followed the scripts, wrappers, local/CI configs and release guide. The baseline has 21 tracked `.py` files and one extensionless Python executable (`bin/database-runtime`). Historical planning examples (including the older TASK-00174 image audit) are evidence, not additional live entry points. Generated `vendor`, bytecode, output and local evidence are not owned sources. Package dependencies and MkDocs plugins are not migration targets; the pinned image definition, Python calls in wrappers and trust probes above are owned.
