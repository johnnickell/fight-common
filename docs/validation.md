Validation is a portable Application service for named input and declarative rules. The optional
Symfony subscriber is Adapter composition: it reads controller metadata, selects HTTP input, and
delegates to the same `ValidationService` used outside Symfony. Passing rules does not sanitize or
authorize input; it only establishes that the declared rules passed.

---

## Table of Contents

1. [Overview](#overview)
    - [Validating a closed JSON form](#validating-a-closed-json-form)
    - [Sequential reuse and failure cleanup](#sequential-reuse-and-failure-cleanup)
2. [Wiring Up the Subscriber](#wiring-up-the-subscriber)
3. [The `#[Validation]` Attribute](#the-validation-attribute)
4. [Defining Rules](#defining-rules)
5. [Custom Error Messages](#custom-error-messages)
6. [Handling Validation Errors](#handling-validation-errors)
    - [Symfony exception presentation](#symfony-exception-presentation)
    - [Laravel exception presentation](#laravel-exception-presentation)
7. [Complete Example](#complete-example)
8. [Exporting Form Metadata](#exporting-form-metadata)

---

## Overview

On Symfony 8.1+, `SymfonyValidationSubscriber` reads the resolved Action's
`#[Validation]` at `kernel.controller_arguments`, after Symfony processes `#[IsGranted]`.
A validation failure stops the Action before it runs.

- `#[JsonBody]` selects a bounded JSON object. The subscriber decodes it once, validates it with
  `ValidationService::validateDeclared()` and puts the validated fields in `$request->request`.
- Other Actions with `#[Validation]` use `$request->query` for safe methods or `$request->request`
  for ordinary form submissions. Those paths continue accepting fields without declared rules.
- Actions without `#[Validation]` skip the subscriber.

Construction and execution have separate owners. `RulesParser::parse()` retains its field-keyed arrays of
`type`, string `args` and formatted `error`. The service registers them through the existing coordinator
convenience methods on the supplied coordinator; those methods delegate assembly to
`Application\Validation\Internal\ValidatorFactory`. This explicitly internal detail owns rule selection,
argument conversion and required/single/cross-field specification construction. It is not a consumer factory,
plugin/options API or additional setup step. The coordinator owns the queue, fresh context, result and cleanup;
custom `Validator` instances still enter that same queue unchanged. Existing public signatures, including
parameter names, defaults and variadic list arguments, remain supported.

---

## Validating a closed JSON form

Declare rules on the receiving Action with `#[Validation]`. After the host admits the request,
bounds the body and resolves the Action's attribute to a `Validation` instance, use both operations:

```php-inline
use Fight\Common\Application\Validation\Data\JsonObjectDecoder;
use Fight\Common\Application\Validation\ValidationService;

$input = JsonObjectDecoder::decode($boundedBody);
$data = (new ValidationService())->validateDeclared($input, $declaration);
```

The decoder accepts a flat JSON object with unique string keys, including the empty object.
Use `validateDeclared()` on any field map when the host also needs to reject undeclared fields.
All declared rules apply, including server-only rules. The rules determine which fields are required.

`InvalidInput` covers invalid bodies and undeclared fields. Declared field failures still
raise `ValidationException` with field errors. The host owns routing, transport and body limits,
authentication, permissions, and translating these errors to HTTP responses.

---

## Sequential reuse and failure cleanup

**Contracts:** `fight-common.behavior.validation-coordinator-reuse` and
`fight-common.behavior.validation-service-reuse`.

`ValidationCoordinator` and `ValidationService` support sequential reuse. Queued validators belong to one
invocation, not the lifetime of the service. Register custom validators again when they are needed for a later
call. Each coordinator call creates a fresh context and clears its queue on success, ordinary validation failure,
or an unexpected throwable. It returns the existing passed/failed `ValidationResult`; the service returns
`ApplicationData` or raises the existing structured `ValidationException` for an ordinary failed result.

An unexpected validator `Exception` or PHP `Error` propagates unchanged, including object identity, integer code
and previous cause. Remaining validators are not executed to drain the queue. A later call with unrelated input
and empty or new rules does not run old validators or inherit their errors. The service also discards queued
custom validators and any partially registered rules when input validation, rule parsing or registration fails,
without replacing the supplied coordinator. Preparation rejection behavior is unchanged.

`ValidationCoordinator::resetValidators(): void` explicitly discards queued validators without executing them;
it is safe to call on an empty queue, and new validators may be registered afterward. This additive callable
operation lets the service clean up preparation failures on its existing coordinator. Exceptional state retention
was a defect, not a promised retry mechanism; supported existing signatures, normal results and exception families
are retained. No new runtime or dependency requirement is introduced.

These guarantees apply to calls that enter validation, not PHP argument-type rejection before method entry.
They do not promise concurrent or reentrant use, reset consumer-owned validator internals, or roll back a custom
validator's side effects. Validation is neither sanitization nor authorization. Cleanup does not make exception
messages or diagnostic context safe for public HTTP presentation.

---

## Wiring Up the Subscriber

Register `SymfonyValidationSubscriber` as a Symfony service. Because it implements `EventSubscriberInterface`, Symfony's dependency-injection system will automatically tag and wire it when `autoconfigure: true` is enabled (the default in modern Symfony skeletons).

```yaml
# config/services.yaml
services:
    _defaults:
        autowire: true
        autoconfigure: true

    Fight\Common\Application\Validation\ValidationService: ~

    Fight\Common\Adapter\Http\Symfony\EventSubscriber\SymfonyValidationSubscriber: ~
```

If you are not using autowiring, provide the dependency explicitly:

```yaml
services:
    Fight\Common\Application\Validation\ValidationService: ~

    Fight\Common\Adapter\Http\Symfony\EventSubscriber\SymfonyValidationSubscriber:
        arguments:
            - '@Fight\Common\Application\Validation\ValidationService'
        tags:
            - { name: kernel.event_subscriber }
```

Use `#[JsonBody]` for JSON endpoints that use the subscriber. Apply media type checks
and body limits in the host before validation. Keep the eager `JsonRequestMiddleware`
off these routes so body decoding happens once, after permission checks.

---

## The `#[Validation]` Attribute

```
Fight\Common\Application\Attribute\Validation
```

The attribute is scoped to methods (`Attribute::TARGET_METHOD`). Apply it to any controller action that requires validated input.

```php-inline
use Fight\Common\Application\Attribute\Validation;

#[Validation(rules: [...])]
public function store(Request $request): JsonResponse { ... }
```

### Properties

| Property | Type | Default | Description |
|---|---|---|---|
| `rules` | `array` | `[]` | Array of rule-definition arrays. Each element declares one field's validation rules. See [Defining Rules](#defining-rules). |
| `formName` | `?string` | `null` | Selects browser export for the named form only. |

---

## Defining Rules

Each element of the `rules` array is an associative array describing one field:

```php-inline
[
    'field'  => 'email',            // (required) input key to validate
    'label'  => 'Email',            // (required) human-readable field name used in error messages
    'rules'  => 'required|email',   // (required) pipe-delimited rule string
    'errors' => [                   // (optional) custom error message overrides
        'email' => '%s is not a valid address',
    ],
]
```

### Rule String Format

Rules are joined with `|`. Arguments are placed in square brackets immediately after the rule name:

```
required|alpha_num_dash|min_length[3]|max_length[32]
range_number[0.5, 99.9]
in_list[admin,editor,viewer]
match[/^[a-z0-9-]+$/]
```

Multiple arguments are comma-separated inside the brackets. Whitespace around commas is stripped.

### Using `match`

`match[/^[a-z0-9-]+$/]` accepts slugs such as `blue-42` and rejects values such as `Blue 42`.

- The outer `[` and `]` enclose the rule argument. The two `/` characters open and close the PHP regex. Include both. The inner `[a-z0-9-]` is a character class, which lists allowed characters.
- `^` and `$` are anchors: they mark where the match starts and ends. They do not replace the `/` delimiters. If the pattern needs a literal `/` with `/` delimiters, write `\/` in the pattern.
- Test values that should match and values that should not. Also test the complete rule string if you combine `match` with rules such as `required` or `min_length`.

A malformed `match` rule, such as one missing a closing regex delimiter, throws a `DomainException` for invalid configuration. A valid pattern that does not match a field value still produces a normal field validation error.

### Rule Reference

#### Presence

| Rule | Arguments | Description |
|---|---|---|
| `required` | — | Field key must be present in the input. Does not check the value; use `not_empty` or `not_blank` to additionally enforce a non-empty value. |

#### Null & Empty

| Rule | Arguments | Description |
|---|---|---|
| `null` | — | Value must be `null`. |
| `not_null` | — | Value must not be `null`. |
| `empty` | — | Value must satisfy PHP's `empty()` — covers `null`, `false`, `0`, `""`, `"0"`, `[]`. |
| `not_empty` | — | Value must not satisfy PHP's `empty()`. |
| `blank` | — | Value must be blank: an empty string or a string containing only whitespace. |
| `not_blank` | — | Value must not be blank. |

#### Boolean

| Rule | Arguments | Description |
|---|---|---|
| `true` | — | Value must be exactly `true` (strict). |
| `truthy` | — | Value must evaluate to `true` (`!!value`). |
| `false` | — | Value must be exactly `false` (strict). |
| `falsy` | — | Value must evaluate to `false` (`!value`). |

#### Type

| Rule | Arguments | Description |
|---|---|---|
| `scalar` | — | Value must be a PHP scalar: `int`, `float`, `string`, or `bool`. |
| `not_scalar` | — | Value must not be a PHP scalar (e.g., an array or object). |
| `type` | `type` | Value must be an instance of or a primitive of the given type (e.g., `string`, `int`, `App\Dto\Foo`). |
| `list_of` | `type` | Value must be a traversable where every element is of the given type. |
| `numeric` | — | Value must be numeric (satisfies PHP's `is_numeric()`). |
| `natural_number` | — | Value must be a positive integer (greater than zero). |
| `whole_number` | — | Value must be a non-negative integer (zero or greater). |

#### String Format

| Rule | Arguments | Description |
|---|---|---|
| `alpha` | — | Only alphabetic characters (`[a-zA-Z]`). |
| `alpha_dash` | — | Only alphabetic characters, hyphens (`-`), or underscores (`_`). |
| `alpha_num` | — | Only alphanumeric characters (`[a-zA-Z0-9]`). |
| `alpha_num_dash` | — | Only alphanumeric characters, hyphens, or underscores. |
| `digits` | — | Only digit characters (`[0-9]`). |
| `email` | — | Valid email address. |
| `uuid` | — | Valid UUID (any version). |
| `uri` | — | Valid URI. |
| `urn` | — | Valid URN. |
| `ip_address` | — | Valid IP address (v4 or v6). |
| `ip_v4_address` | — | Valid IPv4 address. |
| `ip_v6_address` | — | Valid IPv6 address. |
| `timezone` | — | Valid PHP timezone identifier (e.g., `America/New_York`, `UTC`). |
| `json` | — | Valid JSON-formatted string. |

#### String Content

| Rule | Arguments | Description |
|---|---|---|
| `contains` | `search` | Value must contain the given substring. |
| `starts_with` | `search` | Value must begin with the given substring. |
| `ends_with` | `search` | Value must end with the given substring. |
| `match` | `/pattern/` | Value must match the given regular expression. |

#### String Length

| Rule | Arguments | Description |
|---|---|---|
| `exact_length` | `n` | String must be exactly `n` characters. |
| `min_length` | `n` | String must be at least `n` characters. |
| `max_length` | `n` | String must be at most `n` characters. |
| `range_length` | `min, max` | String length must be between `min` and `max` characters (inclusive). |

#### Numbers

| Rule | Arguments | Description |
|---|---|---|
| `exact_number` | `n` | Value must equal `n` (integer or float). |
| `min_number` | `n` | Value must be greater than or equal to `n`. |
| `max_number` | `n` | Value must be less than or equal to `n`. |
| `range_number` | `min, max` | Value must be between `min` and `max` (inclusive). Accepts integers and floats. |

#### Arrays & Collections

| Rule | Arguments | Description |
|---|---|---|
| `exact_count` | `n` | Collection must contain exactly `n` items. |
| `min_count` | `n` | Collection must contain at least `n` items. |
| `max_count` | `n` | Collection must contain at most `n` items. |
| `range_count` | `min, max` | Collection item count must be between `min` and `max` (inclusive). |
| `in_list` | `a, b, ...` | Value must be one of the listed values. |
| `key_isset` | `key` | Value must have the given `key` set to a non-null value. |
| `key_not_empty` | `key` | Value must be an array that has the given `key` set to a non-empty value. |

#### Date & Time

Arguments use PHP date-format characters. The format string is validated at parse time; an invalid format throws a `DomainException`.

| Rule | Arguments | Description |
|---|---|---|
| `date` | `format` | Value must be a valid date matching the given PHP date format (e.g., `Y-m-d`). |
| `time` | `format` | Value must be a valid time matching the given PHP time format (e.g., `H:i:s`). |
| `date_time` | `format` | Value must be a valid date/time matching the given PHP date/time format (e.g., `Y-m-d H:i:s`). |

#### Cross-Field Comparison

These rules compare the field's value against the value of a second field in the same input. The second field
is identified by its input key, not its label. If either field is absent, the positive `equals` and `same`
specifications pass; their negations `not_equals` and `not_same` fail. This existing distinction is retained.
Use `required` on both fields if presence is mandatory.

| Rule | Arguments | Description |
|---|---|---|
| `equals` | `field` | Value must be loosely equal (`==`) to the value of the given field. |
| `not_equals` | `field` | Value must not be loosely equal (`!=`) to the value of the given field. |
| `same` | `field` | Value must be strictly identical (`===`) to the value of the given field. |
| `not_same` | `field` | Value must not be strictly identical (`!==`) to the value of the given field. |

---

## Custom Error Messages

Every rule has a default error message that is produced automatically from the field label and any rule arguments. To override any of them, add an `errors` key whose value maps rule names to custom format strings.

The format string follows PHP `sprintf` conventions. The first `%s` is always replaced with the field label. Any subsequent placeholders correspond to the rule's arguments in order.

```php-inline
[
    'field'  => 'password',
    'label'  => 'Password',
    'rules'  => 'required|min_length[12]|max_length[128]|match[/[A-Z]/]',
    'errors' => [
        'min_length' => '%s must be at least %d characters.',
        'max_length' => '%s cannot exceed %d characters.',
        'match'      => '%s must contain at least one uppercase letter.',
    ],
]
```

For rules without arguments (e.g., `required`, `email`), the format string receives only the label:

```php-inline
'errors' => [
    'required' => 'Please provide your %s.',
    'email'    => '%s does not look right.',
],
```

Rules whose messages are not overridden continue to use the system default. Only the specific rule names listed in `errors` are replaced.

---

## Handling Validation Errors

When validation fails, `SymfonyValidationSubscriber` allows the `ValidationException` thrown by `ValidationService` to propagate up the Symfony event chain. The controller action is never entered.

`Fight\Common\Application\Validation\Exception\ValidationException` carries a structured error map:

```php-inline
// $exception->getErrors() returns:
[
    'email'    => ['Email must be a valid email address'],
    'username' => ['Username must be at least 3 characters', 'Username may only contain alphanumeric characters, hyphens, or underscores'],
]
```

Each key is a field name; each value is an array of one or more error message strings for that field (multiple rules can fail independently on the same field — all errors are collected).

This structured exception and the Domain validation exception retain their constructors, cause and catchability;
consumer subclasses may still use the Application exception's late-static `fromErrors()` factory. They are not
subtypes of the opt-in Application failure vocabulary (`docs/application-failures.md`). Use `InvalidInput` only when a
consumer deliberately reports generic unusable input without a field map; use `RuleViolation` for an explicit
business-rule rejection. Neither replaces field validation or makes diagnostic errors public-safe.

### Symfony exception presentation

Follow the [Symfony exception wiring](../../safe-http-errors.md#symfony-native-exception-lifecycle)
to register `SafeSymfonyExceptionSubscriber` on `kernel.exception` with `SafeErrorController`
and a host-owned redacting diagnostics service. Common's generic JSON response is HTTP 400
for unusable input, including malformed JSON and undeclared fields on `#[JsonBody]` Actions.

The Application `ValidationException::getErrors()` returns all declared field errors with their
existing defaults and `errors` overrides, including server-only rules and mixed failures.
`formName` and `serverOnly` affect browser export only. No generated files or message comparisons
are needed.

Before publishing fields, scope the presenter to the known submission declaration and review the
labels, defaults, overrides and interpolated arguments that can contribute to the output. A default
can include internal rule arguments, such as a private regex. For example, supply a `match` override
of `Choose a stronger password.` instead. Only forward messages reviewed as public-safe; for an
unaudited field use independently authored corrective text, or keep the generic response. Do not
forward arbitrary custom-validator errors, submitted values, secrets or diagnostics. The host owns
status, field prefixes and response format; without a projector Common keeps its generic JSON
response. HTML requests follow Symfony's own error handling.

`Fight\Common\Adapter\Validation\PublicFormValidationFailed` is deprecated. It remains
available for compatibility, but the subscriber no longer throws it. Replace marker checks with
ordinary Application `ValidationException` handling scoped to declared submission validation.
The deprecated `ValidationException::fromPublicRuleErrors()` now creates an ordinary exception;
`hasOnlyPublicRuleFailures()` on both the exception and `ValidationResult` always returns `false`.

### Laravel exception presentation

Wire the [safe native Laravel handler](../../safe-http-errors.md#laravel-native-report-and-render-lifecycle) instead of
binding the removed error controller. For JSON, Common structured validation produces HTTP 400; native Laravel
validation retains HTTP 422. Neither map is published by default. For Common declarations, a trusted host
projector can present the same declared field feedback described above. Non-JSON requests go to Laravel's
own error handling.

---

## Complete Example

This Symfony Action asks the host's voter for permission to rename a project. Its
OpenAPI metadata uses swagger-php. The host admits and bounds the request before the
subscriber runs. The Action passes the validated name to its command and uses the host's
responder for the success response.

```php
use Fight\Common\Application\Attribute\JsonBody;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Command\CommandBus;
use OpenApi\Spec as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final readonly class RenameProjectAction
{
    public function __construct(private CommandBus $commands, private ProjectResponder $responder)
    {
    }

    #[Route('/projects/{projectId}/name', methods: ['PUT'])]
    #[OA\Operation\Put(path: '/projects/{projectId}/name')]
    #[OA\Parameter\Path(name: 'projectId', schema: new OA\Schema(type: 'string'))]
    #[OA\RequestBody(required: true, content: new OA\MediaType(
        mediaType: 'application/json',
        schema: new OA\Schema(
            type: 'object',
            required: ['name'],
            properties: [new OA\Property(property: 'name', schema: new OA\Schema(type: 'string', minLength: 3))]
        )
    ))]
    #[OA\Response(response: 204, description: 'Project renamed')]
    #[IsGranted('PROJECT_EDIT', subject: 'projectId', statusCode: Response::HTTP_FORBIDDEN)]
    #[JsonBody]
    #[Validation(formName: 'rename_project', rules: [
        [
            'field' => 'name',
            'label' => 'Name',
            'rules' => 'required|type[string]|min_length[3]',
            'errors' => ['min_length' => 'Use at least %2$s characters.'],
        ],
    ])]
    public function handle(Request $request, string $projectId): Response
    {
        $this->commands->execute(new RenameProject($projectId, $request->request->getString('name')));

        return $this->responder->noContent();
    }
}
```

## Exporting Form Metadata

Name the receiving Action's validation once. Use the same rules for server validation and the
browser metadata. For example, a login Action can publish its string rules and keep email format
and the remember flag on the server.

```php
use Fight\Common\Application\Attribute\Validation;

#[Validation(formName: 'login', rules: [
    ['field' => 'email', 'label' => 'Email', 'rules' => 'required|type[string]|max_length[254]'],
    ['field' => 'email', 'label' => 'Email', 'rules' => 'email', 'serverOnly' => true],
    ['field' => 'password', 'label' => 'Password', 'rules' => 'required|type[string]'],
    ['field' => 'remember', 'label' => 'Remember', 'rules' => 'type[bool]', 'serverOnly' => true]
])]
public function handle(): void
{
    // Receive the login request.
}
```

The host supplies its existing set of Action class names. Once the host wires that set in, naming
a validation attribute on any Action includes it in the next build. For a CLI run from the project
root, use these calls for the export and check steps.

```php
use Fight\Common\Adapter\Validation\ValidationExporter;

ValidationExporter::export($actionClasses);
ValidationExporter::check($actionClasses);
```

Both operations accept an output directory as the second argument. The default is
`var/storage/validations`. Use a dedicated directory outside the public web root. On the build
filesystem, the exporter stages the whole generation beside that directory before replacing its
contents. A failed declaration leaves the previous generation in place. Package the complete
directory from a successful build and serve the packaged files. The HTTP process should use that
packaged directory after the build completes. Check compares generated bytes without writing to disk
and throws a `RuntimeException` listing missing, stale, or extra forms. The host's build command should
print the message and exit unsuccessfully.

Each `{form-name}.validations.json` contains `schema_version`, `form_name`, `revision` and `fields`.
Form names and wire fields use lowercase snake_case and start with a letter. The exporter derives
the `client_field` in camelCase and rejects collisions. All forms in one export share a content
revision. Each rule contains `type`, a list of string `args`, a plain-text `message` produced by
`RulesParser`, and a list of client field names in `depends_on`.

| Rule | Browser behavior |
| --- | --- |
| `required` | Tests whether the field is present, including present null. |
| `type[string]` | Requires a string when the field is present. |
| `min_length[n]`, `max_length[n]` | Compare Unicode character counts. Use a decimal length from 0 to 9999. |
| `same[wire_field]` | Compares two present fields strictly. The peer must also be published, so its camelCase name can be sent in `depends_on`. |

Omit the form name for Actions that do not export a browser schema, such as pagination. Set
`serverOnly: true` on a rule entry in a named form to exclude the whole entry from export.
When only some rules for a field should be excluded, give them their own entry for that field
as in the login example. The server still applies all entries in order and reports their field errors. Explicitly keep email format, non-string types, patterns, internal fields
and policy rules server-side. The exporter rejects rules outside the supported subset on public
entries. Any public custom error text belongs in the same rule entry's `errors` map.

Symfony, Laravel, Slim, CodeIgniter, Yii and Agent OS can each pass the Action class set from their
own routes or build-time discovery and call the same two methods from their build commands.
The host resolves a known form name to its generated file and returns that object under
JSend `data` for React Foundation's public schema service and Formik adapter. Maintain access
and submission permissions at the host's runtime boundary. Agent OS can retire its
`PublicForms` list, `SchemaProjection`, catalog generation and old export/check implementation
after wiring its existing validation reader and safe server error mapping to the new files.
