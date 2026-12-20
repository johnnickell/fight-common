# MCP foundation namespace migration

> **Historical 1.x guidance.** The examples and compatibility statements on this page describe the
> v1.5 line, not current 2.0 work. See the [v2.0 removal inventory](v2-removal-inventory.md) before upgrading.

## Released-operation inventory

TASK-00181 traced these 19 public declarations to `v1.3.0` and `v1.4.0`; none appears in an earlier tag.
`C` means public construction (including named arguments or factories), `R` public calls, and `I` consumer
implementation. None promises consumer class inheritance. Paths omit `Fight\Common\Application\Mcp\`.

| Released root name | Canonical name | Promised operations and important shape |
| --- | --- | --- |
| `McpCapability` | `Capability\McpCapability` | R/I: methods, capability definitions, mirrors, validate(Request), handle(Request): Result |
| `McpMetadataAwareCapability` | `Capability\McpMetadataAwareCapability` | R/I: Capability subtype; handleWithMetadata(Request, metadata): Result |
| `McpCapabilityRegistry` | `Capability\McpCapabilityRegistry` | C/R: serverInfo, capabilities, optional subscriptions; identity, selection, advertisements, mirrors |
| `McpRequest` | `Protocol\McpRequest` | C/R: id, method, parameters, metadata; immutable typed reads |
| `McpRequestMetadata` | `Protocol\McpRequestMetadata` | C/R: fromObject(metadata); version, capabilities, client info, progress token, constants |
| `McpRequestDecoder` | `Protocol\McpRequestDecoder` | C/R: optional limits; limits(), decode(json): Request |
| `McpRequestLimits` | `Protocol\McpRequestLimits` | C/R: maxBytes, maxDepth; retained readonly fields and getters |
| `McpResult` | `Protocol\McpResult` | C/R: complete(data), toArray(); existing internal bounded/interaction/Task seams stay internal |
| `McpJsonResponse` | `Protocol\McpJsonResponse` | C/R: success(id, result), error(id, error); array, JSON, error code |
| `McpProtocolError` | `Protocol\McpProtocolError` | C/R: fixed safe error factories, supported/requested version arguments, constants, toArray() |
| `McpServerInfo` | `Protocol\McpServerInfo` | C/R: name, version; typed reads and toArray() |
| `McpProtocolException` | `Protocol\Exception\McpProtocolException` | C/R: protocolError, requestId; inherited Throwable behavior, catchability |
| `McpOriginPolicy` | `Http\McpOriginPolicy` | R/I: allows(origin): bool |
| `McpInvocationGuard` | `Http\McpInvocationGuard` | R/I: allows(method, name): bool |
| `McpMirrorDeclaration` | `Http\McpMirrorDeclaration` | C/R: method, parameterPath, headerName; immutable reads |
| `McpRequestMirrors` | `Http\McpRequestMirrors` | R/I: mirrorsFor(Request): array |
| `McpProgressReporter` | `Tool\McpProgressReporter` | R/I: report(progress, total, message), isCancelled() |
| `McpResponder` | `McpResponder` (unchanged) | C/R: registry, decoder, diagnostics; respond, dispatch, protocol constants |
| `McpDiagnostics` | `McpDiagnostics` (unchanged) | R/I: record(Throwable) |

Deprecation of the **17 relocated root spellings first shipped in released v1.5.0**.
It is documentation-only, without runtime notices. The canonical spellings and the two unchanged root names are
not deprecated. Removal needs separate future-major authorization after at least one actually released minor of
deprecation; this migration map does not authorize removal or the unrelated legacy AI 2.0 sunset. See the
[consolidated deprecation inventory](deprecations.md) for earlier released groups and migration risks.

## Bridge and runtime identity

In v1.5, the preferred canonical imports are Composer-registered aliases of the released root declarations.
Both spellings share factory and reflected identity, parameter and return types, constants and final/readonly
flags. Capability, mirror, policy and Tool progress implementations work with callers using either spelling;
exceptions remain catchable through either spelling. The old spelling is deprecated, not the shared type.
Released concrete classes remain final; the bridge adds no extension API.

The responder and legacy HTTP handler still reflect their released dependency spellings. `::class` is the
literal spelling written by the caller, so register the ID your container requests (or explicitly bind both).
PHP type equivalence does not make literal container IDs interchangeable.

Native PHP frames still write the root class name and private property scopes through either import. Tagged
standalone value frames remain readable (metadata, requests, results, responses, mirrors, limits, server identity
and protocol errors); a missing optional result budget reads as null. Explicit array/JSON representations are
unchanged. Use only trusted saved data: this is neither a durable schema nor a promise to serialize live services.

The untagged `Protocol\McpTraceContextGrammar`, `Protocol\McpImplementationInfoGrammar` and
`Composition\McpCompositionValidator` remain internal, with no root aliases or deprecations. Internal methods on
public types retain their existing classification; aliasing does not promote them to public package promises.

## Adoption

```php
use Fight\Common\Application\Mcp\Capability\McpCapabilityRegistry;
use Fight\Common\Application\Mcp\Http\McpInvocationGuard;
use Fight\Common\Application\Mcp\Protocol\McpRequestDecoder;
use Fight\Common\Application\Mcp\Protocol\McpServerInfo;
use Fight\Common\Application\Mcp\Tool\McpProgressReporter;
```

Change imports and explicit consumer registration IDs, not protocol methods, Tool identifiers, payloads or saved
values. Availability, independent authorization, safe errors, central budgets, transaction/post-commit ordering
and live delivery safeguards are unchanged. Application retains semantic protocol and inward HTTP ports;
concrete HTTP/native transport stays in Adapter. Historical TASK-00177 acceptance is not reopened.
