# Contributing

Use this guide when changing Fight Common itself. Consumer installation, component adoption, and framework
composition belong in their respective guides; this route covers repository workflow, verification, and release
evidence for maintainers.

Read the repository-local `AGENTS.md`, `planning/agents/project-profile.md`, and the applicable documents in
`docs/engineering/standards/`. These committed instructions are self-contained; they require no private skills
or external checkout. `docs/engineering/STANDARDS.md` records the adopted baseline and update policy.

## Choose the change boundary

Start with the smallest owned boundary that can deliver the requested behavior:

- **Domain** contains framework-free business rules and value objects.
- **Application** coordinates use cases and may depend on Domain, PHP internals, PSR contracts, and the
  allowlisted scheduler expression contract.
- **Adapter** integrates frameworks and infrastructure through Application or Domain contracts.
- **Standards** publishes the orthogonal coding standard and has no runtime dependants.

The enforced dependency direction is `Adapter -> Application -> Domain`. Keep public behavior backwards
compatible: a deprecated public API remains supported for at least one released minor and is removed only in the
next major.

Before editing, read the relevant task, its parent TICKET, and any accepted ADR named by the task. The live
[Board](https://github.com/johnnickell/fight-common/blob/develop/planning/tasks/BOARD.md) is the execution
frontier; `planning/CONVENTIONS.md` defines status, ordering, and completion updates. The Roadmap has a separate
planning frontier for undecomposed parents. Close eligible parents in the same child-completion operation under
[Automatic parent completion](https://github.com/johnnickell/fight-common/blob/develop/planning/CONVENTIONS.md#automatic-parent-completion), counting live and archived children.
Common owns reusable package promises; consumer applications own policy, permissions, routes and composition
unless an explicit package contract says otherwise. Use public package contracts directly without behaviorless
wrappers; preserve required compatibility aliases and framework integrations.

## Create an isolated branch

Choose the main checkout or an isolated worktree with the maintainer. New TASK branches use
`feature/task-NNNNN-<slug>` from `develop`, never from `main`; do not commit directly to either protected branch.
Preserve established branch/PR identities and existing release/patch conventions.

```bash
git switch develop
git pull --ff-only
git switch -c feature/task-NNNNN-short-description
```

For coordinated or concurrent work, follow the
[local worktree layout](https://github.com/johnnickell/fight-common/blob/develop/docs/engineering/LOCAL_TOOLING.md#worktree-layout-support).
Reuse the TASK's exact registered checkout if it has one. Otherwise allocate a sibling worktree outside the
main checkout. Leave existing legacy worktrees in place until normal retirement.

Run every command from the selected checkout. Keep investigation notes in `.runs/notes/`, reusable local handoffs
in `.runs/handoffs/`, canonical independent reports in the base worktree's `.runs/reviews/<TASK-ID>/review.md`,
and retired scratch in `.runs/archive/`. Those paths are local evidence and must not be
staged. Removing a worktree or other run material is a separate cleanup action.

## Implement and verify

Use Git, Docker with Compose v2 and compatible host PHP. The
[local tooling guide](https://github.com/johnnickell/fight-common/blob/develop/docs/engineering/LOCAL_TOOLING.md)
lists the exact PHP requirements and the explicit bootstrap if your PHP does not qualify. Do not install host
Python for normal develop commands. MkDocs and Python-Markdown run in the docs image; the
[Python inventory](https://github.com/johnnickell/fight-common/blob/develop/docs/engineering/PYTHON_INVENTORY.md)
explains the manual legacy receipt exception.

Production tests cover owned production code and meaningful behavior. Every PHPUnit class extends
`Fight\Test\Common\TestCase\UnitTestCase` and carries explicit coverage metadata. Direct unit tests use
`#[CoversClass]`; `#[CoversNothing]` is reserved for qualifying integration or product-journey tests and cannot
hide missing direct coverage.

Documentation, generated files, wrappers, build orchestration, configuration text, and tooling are checked with
their owning commands and human inspection. Do not add tests that merely inspect those surfaces. Preserve existing
release tests and probes without adding packaging or release-process tests in any suite or renamed harness. The
project profile inventories retained checks; do not recreate a removed suite. Meaningful runtime, shipped coding
standard and framework integration tests remain product contracts.

Use a non-interactive container command for focused feedback:

```bash
docker container run --rm -v "$PWD:/app:delegated" -w /app fight-common \
  php vendor/bin/phpunit tests/Domain/Specification/AndSpecificationTest.php
```

Focused PHPStan uses the same explicit 512M per-process budget as the full gate and interactive wrapper:

```bash
docker container run --rm -v "$PWD:/app:delegated" -w /app fight-common \
  php vendor/bin/phpstan analyse --memory-limit=512M
```

This is a limit for each PHPStan process, including parallel workers, not a total container memory allocation.
Existing concurrency and analysis findings remain unchanged.

Useful interactive wrappers include:

```bash
./bin/phpunit --filter test_method_name
./bin/phpstan
./bin/deptrac
./bin/rector process src/ --dry-run
./bin/docs validate
```

The canonical pre-submit gate is:

```bash
./bin/build
```

It validates planning freshly on every invocation. It prepares dependencies with `composer update` on a
cache miss, not on a verified application receipt hit. Reuse requires matching source, dependencies,
instructions, runtime, fixture data, artifacts and original evidence. Use `./bin/build --force` for deliberate
fresh execution. See the local tooling guide for startup and guarded teardown.

On a cache miss the complete gate validates the documentation artifact and runs Composer validation, syntax
checks, PHPCS, PHPStan, Deptrac, Rector's dry run, direct unit tests with exact statement coverage, integration
tests and functional tests against this checkout's disposable MySQL/PostgreSQL services. This library ignores
`composer.lock`; preparation resolves its supported constraints instead of reusing a stale local lock. Focused
checks provide iteration feedback; report fresh planning separately from any reused application receipt.

Tests CI runs the same `./bin/build` command in the runner's Docker environment. Tests and Docs CI verify the
runner's selected PHP before starting. The Tests result is separate hosted
delivery evidence for the checked-out SHA, not a second dependency or quality lane. The workflow is **work → local
verification → independent Review → independent QA → authorized Land → human merge**. Local evidence permits
technical acceptance without a PR or hosted run, including in this public repository. QA challenges applicable
behavior, including libraries and executable instructions; it is not replaced by a green build. Authorized Land
owns the later push and PR creation. Installed shared skills use the repository's
`planning/agents/shared-workflows.md` binding; automation is optional for contributors.

Run the gate explicitly before committing. This checkout no longer ships a tracked pre-commit hook.
If you have an existing local hook, let it complete; do not bypass it because the gate is slow or interrupted.

## Refresh build runtimes and TLS trust

The build and docs images pull the current stable PHP 8.5 base and reject anything older than 8.5.14.
For a stale checkout, run `./bin/build --force` to rebuild the images and run the gate, then check the actual
CLI with `./bin/exec php --version`. Docs validation prints the CLI version it uses inside the docs image.
The standalone host fallback still downloads PHP 8.5.8 with its existing checksum checks; this image patch
leaves that download in place until TASK-00344 removes it. Do not count it as patched runtime evidence.

This does not change the library's public support floor or Composer's simulated platform. A Composer update
cannot patch a consumer's web-serving PHP: its operator must urgently upgrade the interpreter using the
[PHP security guidance](https://www.php.net/archive/2026.php) and restart the affected serving processes.
Common's CLI verification is not a consumer deployment or proof of web-runtime safety.

The documentation base is deliberately digest-pinned. `--pull` retrieves that digest; it **cannot** advance the
pin. When maintaining trust inputs, inspect the official Python 3.13 image manifest and update both its version
and digest in `etc/docker/python/Dockerfile`. `bin/docs` gets its default image tag from the selected checkout's
runtime, not the Python version. Update the version in the manual example tags below when moving the pin.
Check the actual OS bundle and pip-vendored certifi before using that base to retrieve packages. For the
[emSign incident](https://discuss.python.org/t/information-for-python-users-regarding-emudhra-emsign-ca-certificate-security-incident/109576),
certifi must be at least 2026.10.19 and pip at least 26.2.2; updating top-level certifi does not repair pip's
separate vendor bundle. Keep unrelated documentation dependencies pinned.

From the selected checkout, force package-install layers to run as well as pulling bases:

```bash
set -euo pipefail
docker build --pull --no-cache -t fight-common ./etc/docker/php/
docker build --pull --no-cache -t fight-common-docs-python-3.13.17 ./etc/docker/python/
docker image inspect fight-common fight-common-docs-python-3.13.17 \
  --format '{{.RepoTags}} {{.Id}} {{json .RepoDigests}}'
docker run --rm --pull=never --network=none --read-only fight-common php -v
docker run --rm --pull=never --network=none --read-only fight-common-docs-python-3.13.17 php -v
```

Inspect each trust store separately; the affected `emSign ECC Root CA - G3` root must be absent. This diagnostic
prints bundle identities and rejects that root without contacting an untrusted TLS endpoint:

```bash
set -euo pipefail
docker run --rm --pull=never --network=none --read-only fight-common \
  dpkg-query -W ca-certificates
docker run --rm --pull=never --network=none --read-only fight-common \
  php /usr/local/share/fight-common/check-ca-bundle.php

docker run --rm --pull=never --network=none --read-only fight-common-docs-python-3.13.17 \
  dpkg-query -W ca-certificates
docker run --rm -i --pull=never --network=none --read-only fight-common-docs-python-3.13.17 python3 - <<'PY'
import hashlib
import importlib.metadata
import ssl
import sys

import certifi
from pip._vendor import certifi as vendored_certifi

print("python", sys.version.split()[0])
print("pip", importlib.metadata.version("pip"))
print("certifi", certifi.__version__)
print("pip._vendor.certifi", vendored_certifi.__version__)
paths = {
    "os": "/etc/ssl/certs/ca-certificates.crt",
    "certifi": certifi.where(),
    "pip._vendor.certifi": vendored_certifi.where(),
}
for name, path in paths.items():
    with open(path, "rb") as bundle:
        print(name, path, hashlib.sha256(bundle.read()).hexdigest())
    context = ssl.SSLContext(ssl.PROTOCOL_TLS_CLIENT)
    context.load_verify_locations(cafile=path)
    assert not any(value == "emSign ECC Root CA - G3"
                   for cert in context.get_ca_certs()
                   for rdn in cert["subject"]
                   for key, value in rdn if key == "commonName"), name
PY
```

Record image IDs, actual interpreter/certifi/pip versions, OS `ca-certificates` package provenance, bundle
hashes, commands and exit results with the TASK evidence. The Dockerfiles reject known-affected inputs; do not
remove those checks, disable TLS verification, or reuse an old image after a failed refresh. Unavailable fixed
inputs or uncertain vendor backports are prerequisites to resolve, not successful maintenance. After the focused
checks, run `./bin/docs validate` and the complete `./bin/build`; retain their exact results and warnings.

## Prepare the pull request

Before the final commit or pull request:

1. Verify every acceptance criterion with current evidence.
2. Keep implementation awaiting independent Review or required QA non-terminal, with its next stage explicit.
   Mark `done` only after independent acceptance and satisfied required QA (or justified overall N/A), plus required
   verification. Authorized Land normally records that closeout. Preserve historical completion meanings and
   record publication, merge, release and deployment separately.
3. Update the TASK metadata and PR link, preserving dependency edges as history.
4. Run `./bin/planning-check --write` to refresh Board, parent, index, and Roadmap tables.
5. Run the read-only `./bin/planning-check`, inspect the complete diff, and satisfy `./bin/build` or Testing's
   documented input-equivalence rule for documentation-only follow-ups.

Independent review follows the Spec/Standards accept/revise contract in `docs/engineering/standards/Review.md`:
one independent reviewer may do both passes, material contributors cannot accept, and any failed or unverified
criterion requires revise. Review does not repair, change status, publish or merge. Moving revisions retain
acceptance only through the proven mechanical-reconciliation bridge in Delivery; semantic or uncertain changes
need renewed independent review.

Independent QA follows `docs/engineering/standards/QA.md` and writes the canonical base-worktree report at
`.runs/qa/<TASK-ID>/qa.md`. PASS, FAIL, INCOMPLETE and justified N/A have distinct meanings; missing prerequisites
are not a pass, and no UI does not mean no QA. Confirmed defects return to Work, then fresh Review and affected QA.

After independent acceptance and satisfied QA, authorized Land opens the feature pull request against `develop`
with title `TASK-NNNNN — <TASK title>` and the Common PR body template; preserve an established PR identity.
The hosted Tests workflow runs the complete pre-submit gate; the documentation workflow validates the generated
site. Their results are advisory unless an accepted TASK or actual host rule requires them. Disclose failed,
missing or skipped jobs and their cause without calling them passed. A demonstrated product defect still requires
repair; required delivery proof retains resources when pending. The repository's
`planning/agents/project-profile.md` owns these requirements. Human review/merge remains separate.

Commit, push, pull-request creation, merge, deployment, and cleanup are distinct effects. Perform only the effects
that have been explicitly authorized.

## Certify a release candidate

A successful `./bin/build` proves the checkout's submit gate; it does not certify or publish a release.
Certification requires a clean, committed candidate:

```bash
./bin/release certify <version>
```

It binds evidence to the exact `HEAD`, runs the complete product gate once with the ordinary `composer update`
resolution, builds a pristine archive, and probes a separate production installation. The result under
`.runs/handoffs/` covers the recorded versions, not minimum versions. A pre-existing root lockfile is not required. See the
[release module guide](https://github.com/johnnickell/fight-common/blob/develop/release/README.md) for the full contract.

Certification does not merge, tag, push, create a GitHub release, publish to Packagist, or deploy documentation.
Promotion from `develop` to `main`, tagging, publication, rollback, and maintenance-branch work each require their
own accepted plan and authorization. Do not infer a hotfix or backport route from urgency alone.

## Documentation workflow

Use the pinned documentation runtime:

```bash
./bin/docs preview
./bin/docs build
./bin/docs validate
```

`preview` allocates a loopback port by default; set `FIGHT_COMMON_DOCS_PORT` for an explicit port and inspect the selected project with `./bin/runtime docker ps`. `build` creates the disposable, ignored `site/` artifact.
`validate` renders the site in strict mode and checks the site artifact, README, identity assets, and Pages
workflow. It runs `php scripts/validate_docs_workflow.php .github/workflows/docs.yml` in the docs image to
check that validation must succeed before upload. Review changed routes in the supported viewport and
color-scheme combinations before treating the documentation as accepted.

Pull requests validate documentation but do not deploy it. The hosted workflow deploys only after a push to
`main`; a local artifact, successful build, or uploaded workflow artifact is not production publication evidence.

## Related maintenance routes

- Adopt or configure the package's optional [Coding Standard](../coding-standard/index.md).
- Review the consumer-facing [Architecture](../../architecture/index.md) before changing layer ownership.
- Check [Framework Support](../../frameworks/framework-support/index.md) before changing adapter or provider claims.
- Use the [Quick Start](../../quick-start/index.md) as the representative portable consumer journey.
