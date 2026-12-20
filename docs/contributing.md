# Contributing

Use this guide when changing Fight Common itself. Start with the repository's
[`AGENTS.md`](https://github.com/johnnickell/fight-common/blob/develop/AGENTS.md), then read the TASK and any
parent or decision it links. [Delivery: worktree and resource ownership](https://github.com/johnnickell/fight-common/blob/develop/docs/engineering/standards/Delivery.md#worktree-and-resource-ownership)
owns checkout selection. Run the commands below from that checkout.

## Implement and verify

Install Git, Docker with Compose v2, and compatible host PHP. See the
[local tooling prerequisites](https://github.com/johnnickell/fight-common/blob/develop/docs/engineering/LOCAL_TOOLING.md)
for the PHP requirements and explicit fallback. Normal development does not need host Python. Keep the change
in the smallest owned layer; see [Architecture](../../architecture/index.md) for dependency direction.

Use focused checks for quick feedback. Follow the [PHP setup commands](https://github.com/johnnickell/fight-common/blob/develop/docs/engineering/LOCAL_TOOLING.md#select-the-checkout)
to start the selected checkout's PHP service and install Composer dependencies before running the PHP examples.
Docs validation prepares its own image; it needs neither the PHP service nor Composer dependencies.

```bash
./bin/phpunit --filter AndSpec
./bin/phpstan
./bin/docs validate
```

PHPStan's wrapper sets 512 MiB per process, including workers. It is not a container memory limit.

Run the canonical `./bin/build` gate as required by [Testing](https://github.com/johnnickell/fight-common/blob/develop/docs/engineering/standards/Testing.md#gate-boundaries).
It checks planning freshly even when it reuses a verified application receipt. On a miss it prepares the
checkout, resolves dependencies with `composer update` and runs the full gate. Use `./bin/build --force`
only when you deliberately need a fresh application run. Report fresh, reused and focused results separately.

Keep task evidence in the [canonical ignored run directory](https://github.com/johnnickell/fight-common/blob/develop/planning/agents/shared-workflows.md#ignored-evidence)
so it survives retirement of the source checkout. Follow [Delivery: Git and PR identity](https://github.com/johnnickell/fight-common/blob/develop/docs/engineering/standards/Delivery.md#git-and-pr-identity)
for independent assessment, Land authorization and the handoff to human merge.

## Documentation workflow

Use `./bin/docs preview` to browse locally or `./bin/docs validate` to render and check the site. Preview binds
on loopback; use `./bin/runtime docker ps` to find its assigned port. `./bin/docs build` writes the ignored
`site/` artifact without running all validators. Preview and validation use Python inside the docs image;
see the [Python inventory](https://github.com/johnnickell/fight-common/blob/develop/docs/engineering/PYTHON_INVENTORY.md)
for the optional host tools. Local output is not deployment evidence.

## Release certification

A passing build does not certify a release. Certification checks an exact committed candidate; it does not
publish it. Use the [release guide](https://github.com/johnnickell/fight-common/blob/develop/release/README.md)
for prerequisites, evidence and the separate publication decision.

## Maintenance and recovery (only when needed)

- [Qualify build runtimes and TLS trust](https://github.com/johnnickell/fight-common/blob/develop/docs/engineering/LOCAL_TOOLING.md#qualify-build-runtimes-and-tls-trust)
  when updating the images or investigating their trust inputs.
- [Find or recover historical run evidence](https://github.com/johnnickell/fight-common/blob/develop/docs/engineering/LOCAL_TOOLING.md#historical-run-evidence)
  when a saved reference points into older ignored run paths.
- [Recover a historical database receipt](https://github.com/johnnickell/fight-common/blob/develop/docs/engineering/LOCAL_TOOLING.md#recover-a-historical-database-receipt)
  when you have a known receipt from the old database tooling.
- [Retire Docker before source](https://github.com/johnnickell/fight-common/blob/develop/docs/engineering/LOCAL_TOOLING.md#retire-docker-before-source)
  for separately authorized checkout retirement.

## Related guides

- [Coding Standard](../coding-standard/index.md) for adopting or configuring the package's optional rules.
- [Framework Support](../../frameworks/framework-support/index.md) for adapter and provider contracts.
- [Quick Start](../../quick-start/index.md) for the portable consumer setup.
