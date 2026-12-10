# Coding Standard

Fight Common publishes the optional `FightCommon` PHP_CodeSniffer standard for PHP 8.5 projects. Adopt it from a
consumer-owned ruleset: the package supplies rules, but it never selects consumer files or installs PHPCS plugins.

## Install the tools

Require the standard's tool contracts in the consuming project:

```bash
composer require --dev squizlabs/php_codesniffer slevomat/coding-standard
```

`johnnickell/fight-common` may remain a production dependency. PHPCS and Slevomat are development tools, not
runtime dependencies of Fight Common's Domain, Application, or Adapter layers.

## Add a consumer ruleset

Create `phpcs.xml` in the consumer repository:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<ruleset name="Application">
    <description>Application coding standard</description>

    <!-- Replace these with the paths maintained in your project. -->
    <file>src</file>
    <file>tests</file>

    <!-- Load the installed standard explicitly; no Composer plugin is needed. -->
    <rule ref="./vendor/johnnickell/fight-common/src/Standards/Phpcs/ruleset.xml" />
</ruleset>
```

Run the consumer-owned configuration normally:

```bash
vendor/bin/phpcs
```

Fight Common does not provide a scan scope. Add every maintained PHP location your project owns, including
provider bindings, bootstrap, routes, configuration and tooling where present. Keep vendor files and regenerated
output out of the scan; if those are nested in a scanned path, add a specific `<exclude-pattern>`.

## Stage adoption by rule

Select individual public sniffs while retaining the full standard's configuration:

```xml
<arg name="sniffs" value="Phpcs.Files.RequireStrictTypes,Phpcs.Arrays.RequireAlignedArrayArrow" />
<rule ref="./vendor/johnnickell/fight-common/src/Standards/Phpcs/ruleset.xml" />
```

The equivalent one-off command is:

```bash
vendor/bin/phpcs --standard=phpcs.xml \
    --sniffs=Phpcs.Files.RequireStrictTypes,Phpcs.Arrays.RequireAlignedArrayArrow
```

Use `vendor/bin/phpcbf --standard=phpcs.xml` only after reviewing which configured rules provide fixers. Inspect
the resulting diff and rerun PHPCS; a fixer does not replace review or the consumer's own submit gate.

## Public identifiers

The standard name is `FightCommon`. These thirteen PHPCS sniff identifiers are stable public names:

| Public sniff identifier | Diagnostic codes |
| --- | --- |
| `Phpcs.Arrays.DisallowTrailingArrayComma` | `DisallowTrailingArrayComma` |
| `Phpcs.Arrays.RequireAlignedArrayArrow` | `ArrowNotAligned` |
| `Phpcs.Classes.NamedClassMemberSpacing` | `IncorrectCountOfBlankLinesBetweenMembers` |
| `Phpcs.Classes.NamedClassStructure` | `IncorrectGroupOrder` |
| `Phpcs.Classes.NamedMethodSpacing` | `IncorrectLinesCountBetweenMethods` |
| `Phpcs.Commenting.RequireMethodDocComment` | `AmbiguousSummary`, `InheritDocWithContent`, `InvalidConstructorSummary`, `MissingBlankLine`, `MissingDocComment`, `TerminalPunctuation`, `UnapprovedVerb`, `WrappedSummary` |
| `Phpcs.Commenting.RequireTypeDocComment` | `IncorrectSummary`, `Missing`, `MissingBlankLine`, `MissingDocComment`, `TerminalPunctuation` |
| `Phpcs.Files.RequireStrictTypes` | `Missing` |
| `Phpcs.Formatting.RequireBlankLineBeforeReturn` | `Missing` |
| `Phpcs.Formatting.RequireVisibilityGroupSpacing` | `MissingBlankLineBetweenVisibilityGroups`, `UnexpectedBlankLineWithinVisibilityGroup` |
| `Phpcs.NamingConventions.RequireUppercaseUnderscoredEnumCase` | `NotUppercaseUnderscored` |
| `SlevomatCodingStandard.Functions.DisallowTrailingCommaInCall` | `DisallowedTrailingComma` |
| `SlevomatCodingStandard.Functions.DisallowTrailingCommaInDeclaration` | `DisallowedTrailingComma` |

PHPCS forms a complete source such as
`Phpcs.Commenting.RequireTypeDocComment.MissingDocComment` by joining the identifier prefix, category, sniff, and
diagnostic code. `DocumentationComment` is a supporting implementation helper, not a selectable PHPCS sniff.

`Phpcs.Files.RequireStrictTypes.Missing` still reports missing declarations in templates with output before
the first regular PHP opening tag, but PHPCBF leaves them unchanged. Inserting the declaration there would make
the file invalid. PHPCBF still fixes files that start with a regular PHP opening tag, including PHP CLI
scripts where that tag immediately follows the first-line shebang (`#!/usr/bin/env php`, for example).

## Supported properties

These custom-sniff properties are also public compatibility contracts:

| Public sniff identifier | Property | Default in `FightCommon` | Meaning |
| --- | --- | --- | --- |
| `Phpcs.Classes.NamedClassStructure` | `groups` | canonical 18-group declaration order | Ordered declaration groups accepted by the inherited Slevomat implementation |
| `Phpcs.Classes.NamedClassMemberSpacing` | `linesCountBetweenMembers` | `1` | Required blank lines between named-class members |
| `Phpcs.Classes.NamedMethodSpacing` | `minLinesCount` | `1` | Minimum blank lines between named-class methods |
| `Phpcs.Classes.NamedMethodSpacing` | `maxLinesCount` | `1` | Maximum blank lines between named-class methods |
| `Phpcs.Commenting.RequireTypeDocComment` | `strict` | `true` | `false` disables Fight's canonical type-docblock format check where it applies. The custom sniff skips classes and checks only for a docblock on interfaces, traits, and enums. The composed ruleset still requires ordinary class docblocks through `Squiz.Commenting.ClassComment`. |

To keep existing class summaries while you adopt the canonical `Class UserId` format, add this separate
`<rule>` inside the consumer ruleset. This changes only Fight's custom sniff. A missing ordinary class docblock
still triggers `Squiz.Commenting.ClassComment.Missing`, and other docblock checks still apply.

```xml
<rule ref="Phpcs.Commenting.RequireTypeDocComment">
    <properties>
        <property name="strict" value="false" />
    </properties>
</rule>
```

For a deliberate rule exclusion, nest `<exclude name="Phpcs.Commenting.RequireMethodDocComment" />` inside
the imported FightCommon `<rule>`. Do not copy or edit the installed ruleset.

## Compatibility and failures

Changing or removing the standard name, a listed sniff or diagnostic, or a documented property follows
[ADR 0004](https://github.com/johnnickell/fight-common/blob/develop/planning/adr/0004-coding-standard-compatibility.md).
Consumer ruleset paths and excluded rules remain consumer-owned.

If PHPCS cannot resolve the standard:

1. Confirm `johnnickell/fight-common`, `squizlabs/php_codesniffer`, and `slevomat/coding-standard` are installed in
   the same Composer project.
2. Run from the directory containing the consumer `phpcs.xml`.
3. Verify the relative `vendor/johnnickell/fight-common/src/Standards/Phpcs/ruleset.xml` path.
4. Confirm the ruleset defines at least one consumer-owned `<file>` path or pass files on the command line.
5. Run `vendor/bin/phpcs -i` and the targeted command again before changing exclusions.

An unexpected diagnostic is not a reason to edit files under `vendor/`. Narrow the consumer configuration with a
documented property or explicit exclusion, or report a package defect with the complete PHPCS source and a minimal
reproduction.

## Maintainer verification

Fight Common's own `phpcs.xml` opts into multiline docblocks (including inherited documentation and type
annotations), checks declaration docblock alignment and ignores source suppression annotations. Maintainers repair violations rather than adding
exclusions, lowering severity, hiding warnings or narrowing the scan. Warnings fail the style gate.
The published consumer defaults remain governed by the
[compatibility contract](https://github.com/johnnickell/fight-common/blob/develop/planning/adr/0004-coding-standard-compatibility.md);
this repository's stricter composition does not silently tighten those defaults.

Run `./bin/qualify-phpcs-enforcement` after preparing dependencies in the selected checkout. It uses the native
Docker CLI and a local PHP image (`fight-common` by default). If you prepared an isolated checkout with
`./bin/build`, set `FIGHT_COMMON_PHP_IMAGE` to that checkout's `<compose-project>-php` image. The qualifier
neither pulls images nor mounts the Docker socket. It checks accepted source, rejected inline and misaligned
docblocks, line-length warnings, ineffective suppression annotations, and byte-exact, repeatable formatter
output. Each PHPCS or PHPCBF call uses stdin, a read-only checkout mount and a 60-second timeout.
This standalone check stays outside the default product build.

The qualifier runs on host PHP 8.5 or newer with JSON and process support. It prefers compatible `php` on
`PATH` and runs without a PHP ini file or host Composer dependencies.

The pinned fallback targets macOS 12.0 or newer and Linux, both on ARM64 and x86-64. If your host is supported
and no installed PHP qualifies, prepare the fallback explicitly from the checkout, then retry:

```sh
./bin/host-php --setup
./bin/qualify-phpcs-enforcement
```

Setup requires a POSIX shell, standard file utilities, `curl` with HTTPS access to `dl.static-php.dev`,
`tar` with gzip support, and `sha256sum` or `shasum`. It verifies the pinned Static PHP CLI archive and
executable before installation. Use a private, user-owned cache under `$XDG_CACHE_HOME` (absolute path) or
`$HOME/.cache`. A valid bootstrap is reused offline; each fallback dispatch rechecks the executable's SHA-256
and CLI capabilities. The qualifier never downloads or repairs PHP. If the fallback does not support your
host, including older macOS versions, use a compatible installed PHP CLI on `PATH`.

Fight Common owns behavioral fixtures for the published standard:

Fight Common is the canonical implementation after TASK-00018 is accepted; the listed fixtures preserve the
accepted standard's behavior without requiring consumers to retain another source repository.

- `MechanicalConventions.*.inc` covers strict types, trailing commas, arrow alignment, blank lines before returns,
  and enum-case naming.
- `MemberLayout.*.inc` covers declaration order, member and method spacing, visibility groups, exclusions, fixes,
  and idempotence.
- `DocumentationGrammar.*.inc` covers strict and lenient type documentation, method grammar, inherited
  documentation, accepted forms, fixes, and idempotence.

When changing the standard itself, verify the affected production behavior and then run the repository's complete
`./bin/build` gate. Consumers need only the installation and ruleset workflow above; package maintenance evidence
does not add runtime dependencies or require a second source repository.

## Related routes

- Follow [Contributing](../contributing/index.md) when changing Fight Common itself.
- Read [Architecture](../../architecture/index.md) before changing ownership or dependency rules.
- Use the [Quick Start](../../quick-start/index.md) for consumer installation and application composition.
