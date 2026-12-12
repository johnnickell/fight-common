# Release Certification

This directory contains Fight Common's small, maintainer-only release certifier. It is development tooling,
autoloaded only through Composer's root `autoload-dev`; `Fight\Release\` is not a consumer runtime API.

For an actual package release, read [ADR 0028](../planning/adr/0028-clear-package-release-decisions.md): it owns the change/risk summary, informed ship decision, human signing, publication checks and applicable housekeeping. Certification below remains verification-only, not publication permission or a complete compatibility verdict.

## Entry point

The only release command is:

```bash
./bin/release certify <version>
```

Git must confirm a clean checkout and verify `HEAD` as a commit at intake and immediately before finalizing
the handoff. If a check fails or the final `HEAD` differs from the recorded commit, the command stops without
finalizing the handoff. These checks are snapshots: they do not lock the checkout or detect changes reverted
between checks. Certification creates one Git archive from the recorded commit using only attributes committed
in that candidate, not local repository, user, or system attributes.
If the isolated export fails, certification stops before the product gate or packaging. The certifier extracts
the same archive into separate product and package staging directories. The certifier uses host PHP to set the
product export's private Compose project before preparing images or dependencies. It verifies that the project's
native resources are gone before removing temporary source. Use compatible host PHP or the explicitly prepared
[bootstrap](../docs/engineering/LOCAL_TOOLING.md). Handoff placement also uses host PHP; certification does not
require host Python.
In the product export the certifier runs the complete product gate once with `./bin/build --force`. The build's ordinary `composer update`
resolves and installs the root dependencies, including development packages, for the candidate's constraints
and PHP platform. The library checkout does not need a root lockfile. The certificate covers only the recorded
resolution: it supplies no minimum-version test result or proof for consumers pinned to other versions.

After the product gate, only the pristine package staging directory's Composer manifest receives the requested
version annotation; no dependencies are installed and no build runs there. The certifier uses the product build's development
autoloader to run its manifest helper without adding `vendor/` to the archive staging directory. Composer archives
this pristine content without installed dependencies, the generated lockfile or build output. It then
resolves and installs that archive with `--no-dev` into an isolated consumer with its own dependencies, exercises
one installed-consumer behavior probe, and compares the installed package surface with
`compatibility/manifest.json`.

The certifier saves the archive, `certification.json`, `composer.lock`, and `product-gate.log` beneath
`.runs/handoffs/release-<version>-<full-commit>/`. The record includes the candidate commit, command outcomes
and output digests, the lockfile digest and exact resolved package versions (including development packages),
the archive digest, installed-consumer and package-surface results, and the immutable starter-receipt references
accepted by T-00075. If two runs reach final placement for the same version and commit, only one can
install the handoff. The other stops without changing the existing handoff or reporting success. The certifier
prints `Certified` and exits zero only after both placement and cleanup succeed.

### Recover from incomplete cleanup

If the command reports `handoff saved` and `cleanup incomplete`, it exits nonzero. Inspect the reported
`certification.json` in the saved handoff and confirm its version, commit, and evidence before relying on it.
Keep the handoff in place. Use the reported workspace path and its `build-project.tsv`, if still present, to
identify the disposable export and its exact Compose project. Reconcile the remaining files, resources, and
any consumers before retrying. Retire only resources whose ownership and cleanup safety you can prove; if
that is unclear, retain them and resolve the hold with the maintainer. Do not rerun certification to clean up:
it will reject the existing handoff rather than replace it.

### Record compatibility

The `fight-common.release-certification/v3` record stores one resolution under `dependency_versions`, with
`lock_sha256` and `packages`. Earlier three-lane records remain readable as issued: `dependency_versions`
contains maps named `default` (or `locked` in older records), `latest`, and `lowest`, each with its own digest
and versions. No migration is needed.

The command performs no merge, tag, push, GitHub, Packagist, or deployment action.

## Stable release badge checklist

These are read-only checks, not certification or permission to publish. Both the README badge and its link use
GitHub’s latest published stable release, not the most recently pushed tag. A draft or prerelease is not latest.

- [ ] **Before shipping:** Run `./bin/docs validate` to check the README markup. Open
  [GitHub’s latest release notes](https://github.com/johnnickell/fight-common/releases/latest) and record the tag
  and final notes URL. Compare the tag with the README’s Stable release badge. If the publication is an older-line
  patch, keep this tag as the expected latest and ensure the authorized publication marks the patch **not latest**
  (GitHub’s `make_latest: false`).
- [ ] **After authorized publication:** Check the published README badge and follow its link again. For a new
  latest stable release, both should show the new tag and the link should open its notes. For an older-line patch,
  both should still show the tag recorded before shipping. Record the observed badge version and notes URL.
  Badge and GitHub image caches can lag. If the badge or notes are unavailable or disagree, record **unverified**
  with what you observed and recheck after the cache has refreshed. Do not mark a mismatch as passed.

## Layout and verification

- `src/` contains only code used directly by certification.
- `scripts/certify.php` is the internal helper used by `bin/release`; `scripts/functions.php` owns its pure function declarations.
- `consumer/probe.php` is the single installed-package public behavior probe; `consumer/functions.php` declares its probe function.
- `starter-receipts.json` records the immutable identities already accepted by T-00075; certification cites them
  without rerunning unchanged starter journeys.

Do not add release-process PHPUnit tests. Everyday PHPUnit and exact coverage protect only consumer-runtime code
under `src/`. Release PHP still passes syntax, PHPCS, PHPStan, Rector, and Deptrac checks through `./bin/build`, and
the expensive workflow is verified by running the real certification command for a clean committed candidate.

Do not add release declarations beneath production `src/`, map `Fight\Release\` in production autoloading, or add
another release executable.
