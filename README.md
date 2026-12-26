<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/assets/identity/fight-common-readme-dark.svg">
  <img src="docs/assets/identity/fight-common-readme-light.svg" alt="Fight Common: the Inward Port mark beside the Fight Common wordmark" width="720">
</picture>

# Fight Common

[![Tests](https://github.com/johnnickell/fight-common/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/johnnickell/fight-common/actions/workflows/tests.yml)
[![PHP 8.5+](https://img.shields.io/badge/php-8.5%2B-8892BF.svg?logo=php&logoColor=white)](https://www.php.net/)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
[![Stable release](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fapi.github.com%2Frepos%2Fjohnnickell%2Ffight-common%2Freleases%2Flatest&query=%24.tag_name&label=Stable%20release)](https://github.com/johnnickell/fight-common/releases/latest)

Fight Common is a PHP library for tasks like checking input, handling commands and events, and sending email.
Use the parts you need. You can keep your business rules separate from the framework and services you use.

Install with [Composer](https://getcomposer.org/), PHP's package manager. You need PHP 8.5 or later.

```bash
composer require johnnickell/fight-common
```

## Choose a capability

- [Quick Start](https://johnnickell.github.io/fight-common/quick-start/) — Run an order example without a framework.
- [Components](https://johnnickell.github.io/fight-common/#component-atlas) — Find a guide for the part you need.
- [Frameworks](https://johnnickell.github.io/fight-common/frameworks/framework-support/) — Check support and find setup guides.

## Inward architecture

The [Architecture guide](https://johnnickell.github.io/fight-common/architecture/) explains the dependency rule:
**Adapter → Application → Domain**. Adapters connect to tools such as databases and frameworks. Application code
runs use cases. The domain holds the business rules and does not depend on the other two layers.

## JSend response compatibility

The framework-neutral JSend response format is unchanged. Use the typed response API; the old raw Symfony
response and unsafe exception presenters have been removed. See the
[Validation guide](https://johnnickell.github.io/fight-common/components/validation/) for response behavior.

## Upgrade to 2.0

Start with the [upgrade guide](UPGRADE.md) and [removal inventory](docs/maintenance/v2-removal-inventory.md).
For MCP, [migrate foundation imports, literal service IDs and trusted saved PHP objects](docs/maintenance/v2-removal-inventory.md#mcp-foundation-declaration-moves).
`McpResponder` and `McpDiagnostics` stay at root. See the [v1.5 alias map](docs/maintenance/mcp-foundation-namespaces.md)
and the separate [aggregate namespace map](docs/mcp-namespaces.md#approved-aggregate-alignment-target).

## Project routes

[Contributing](https://johnnickell.github.io/fight-common/maintenance/contributing/) ·
[Repository](https://github.com/johnnickell/fight-common) ·
[Source](https://github.com/johnnickell/fight-common/tree/main/src) ·
[Changelog](CHANGELOG.md) · [MIT License](LICENSE) ·
[Glossary](GLOSSARY.md) · [Local tooling](docs/engineering/LOCAL_TOOLING.md)

Copyright © 2026 John Nickell.
