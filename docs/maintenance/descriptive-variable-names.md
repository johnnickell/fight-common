# Descriptive variable names and retained contracts

[TASK-00192](https://github.com/johnnickell/fight-common/blob/develop/planning/tasks/archive/00192-TASK.md) implements a semantic naming pass, not a type-suffix rule.
Repositories, buses, transaction boundaries, readers, factories and stores are distinguished from their returned
collections/data. Existing mathematical operands, parser indices and well-established framework callback idioms
remain concise. No message/Tool identity, schema, wire key, operation ordering or business rule changes.

## Acceptance checkpoint and integration

Independent Review accepted `3c112387f943bc715cba7dd9063e4d1652d740a1`; independent QA passed all
16 required scenario groups, with two criterion-specific N/A dispositions. Findings R-01–R-17 were resolved
for their stated scope. The [TASK completion record](https://github.com/johnnickell/fight-common/blob/develop/planning/tasks/archive/00192-TASK.md#completion-notes)
separates that accepted snapshot from later integration and publication. That assessment did not cover later base additions.

## Inventory and method

The accepted snapshot covered the owned executable source, tests and fixtures, release/tooling scripts,
browser code/templates, configuration name bindings and maintained examples. The TASK record and original handoff
retain per-path evidence and repair history. A complete name inventory is not a semantic or security audit.

## Corrected responsibilities

Name an injected collaborator for what it supplies, not for a result it returns: `toolAvailability` supplies
fresh decisions (`allowed` is a Boolean); `streamFactory` creates streams (`opened` can be a trace of opened
bytes); `executionQueryBus` dispatches queries (`summary` is returned data). Distinguish `eventDispatcher`
from an event collection and Laravel's `jobDispatcher` from both. Keep framework-shaped and released names
where a caller relies on them (see below).

## Subscription composition and contextual retained names

`McpSubscriptions` composes independent lazy executions, not subscription records. The provisional bindings
became `subscriptionComposition`; `subscriptions()` remains the accessor. Protocol family names, filters and
callback behavior were unchanged. No inspected tag through `v1.4.1` contained the changed registry argument;
no compatibility wrapper was needed. See the TASK record for the tag and manifest checks and their limits.

Concise names still fit clear roles: `factory` for a combined HTTP factory or the sole factory under test,
`registry` for the sole registry in scope, and `streams` for a collection of generators. These examples are
not a suffix rule or permission to rename a released argument.

## Released named-argument exceptions

Compatibility was checked against actual supported tags `v1.0.0`, canonical bare `1.1.0`, `v1.2.0`, `v1.3.0`
and `v1.4.1`, with `v1.4.0` additionally inspected. Earlier development snapshots are not release contracts.
The exact names below remain supported, even where another name would better convey responsibility. Descriptive
private fields are initialized from the retained arguments; there are no new public aliases/wrappers or methods.
Changing a retained public name needs a separate future-major/API decision, not another internal cleanup.
Rector's constructor-promotion rule remains enabled, with `rename_property: false`: it may promote matching names,
but must not rename a released argument merely to match a descriptive private field. This reconciles automation
with the named-argument contract without disabling the rule or narrowing the gate.

Paths below are relative to `src/`; each tag link is the released source authority. The unchanged public spelling
is the exception, not the newly descriptive private implementation.

| Released source / constructor | Retained parameters → descriptive private fields |
| --- | --- |
| [HmacAuthenticator](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Auth/Hmac/HmacAuthenticator.php), [HmacRequestService](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Auth/Hmac/HmacRequestService.php) | `public` → `publicCredential`; `private` remains hex shared-secret input. These are not asymmetric key names. |
| [Legacy HmacWebhookDispatcher](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Auth/Hmac/HmacWebhookDispatcher.php), now implemented in `Adapter/Mcp/Operation/Hmac` | `client` / `factory` / `signer` → `httpClient` / `messageFactory` / `requestSigner`; legacy inherited construction remains unchanged |
| [MetricsCommandFilter](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Messaging/Command/MetricsCommandFilter.php), [MetricsQueryFilter](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Messaging/Query/MetricsQueryFilter.php) | `metrics` → `metricsCollector` |
| [MailService](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Application/Mail/MailService.php), [SmsService](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Application/Sms/SmsService.php) | `transport` → `mailTransport` / `smsTransport`; MailService `factory` → `mailFactory` |
| [ValidationService](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Application/Validation/ValidationService.php) | `coordinator` → `validationCoordinator` |
| [EventPublicationRunner](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Application/EventSourcing/EventPublicationRunner.php), [ProjectionRunner](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Application/EventSourcing/ProjectionRunner.php) | `cursorStore` → `publicationCursorStore`; `failureRecorder` → `publicationFailureRecorder`; `checkpointStore` → `projectionCheckpointStore` |
| [LoggingPublicationFailureRecorder](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/EventSourcing/Logging/LoggingPublicationFailureRecorder.php) | `recorder` → `publicationFailureRecorder` |
| [LoggingFileTransport](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/FileTransfer/Logging/LoggingFileTransport.php), [LoggingMailTransport](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Mail/Logging/LoggingMailTransport.php), [LoggingSmsTransport](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Sms/Logging/LoggingSmsTransport.php) | `transport` → capability-specific transport field |
| [HttpEndpointHealthCheck](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Observability/Health/HttpEndpointHealthCheck.php) | `client` → `httpClient`; `factory` → `messageFactory` |
| [GuzzleClient](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/HttpClient/Guzzle/GuzzleClient.php), [TwilioSmsTransport](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Sms/Twilio/TwilioSmsTransport.php) | `client` → `httpClient` / `twilioClient` |
| [LaravelCommandBus](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Messaging/Laravel/LaravelCommandBus.php), [LaravelEventDispatcher](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Messaging/Laravel/LaravelEventDispatcher.php) | `dispatcher` → `jobDispatcher` |
| [Messenger adapters](https://github.com/johnnickell/fight-common/tree/v1.4.1/src/Adapter/Messaging/Symfony) and [Command/Async](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Messaging/Command/Async/MessengerCommandBus.php), [Event/Async](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Messaging/Event/Async/MessengerEventDispatcher.php) | `sender` → `messageSender`, canonical and legacy implementations |
| [OAuthResponseFactory](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Http/OAuth/OAuthResponseFactory.php) | `responses` / `streams` → `responseFactory` / `streamFactory` |
| [OAuthMetadataHandler](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Http/OAuth/OAuthMetadataHandler.php), [OAuthMiddleware](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Http/OAuth/OAuthMiddleware.php) | `responses` → `oauthResponseFactory`; middleware `server` → `resourceServer` |
| [OAuthResourceServer](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Application/Auth/OAuth/OAuthResourceServer.php) | `validator` → `tokenValidator`; `handoff` → `claimsHandoff` |
| [SafeJSendErrorMiddleware](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Middleware/Psr15/SafeJSendErrorMiddleware.php), [SafeErrorController](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Http/Symfony/Controller/SafeErrorController.php), [SafeLaravelExceptionHandler](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Http/Laravel/SafeLaravelExceptionHandler.php) | `responses` → `responseFactory` where present; `policy` → `httpErrorPolicy`; `projector` → `httpErrorProjector` |
| [SafeSymfonyExceptionSubscriber](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Http/Symfony/EventSubscriber/SafeSymfonyExceptionSubscriber.php) | `errors` → `errorController` |
| [YiiTemplateEngine](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Templating/Yii/YiiTemplateEngine.php), [LaravelBladeTemplateEngine](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Templating/Laravel/LaravelBladeTemplateEngine.php), [TwigEngine](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Templating/TwigEngine.php) | `view` → `viewRenderer` / `viewFactory`; `environment` → `twigEnvironment` |
| [StatsDMetricsCollector](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Observability/Metrics/StatsDMetricsCollector.php) | `sender` → `metricSender` |
| [Legacy SymfonyMessageSerializer](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Messaging/Serializer/SymfonyMessageSerializer.php), [canonical wrapper](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Messaging/Symfony/Serializer/SymfonyMessageSerializer.php) | `serializer` → `messageSerializer` / `transportSerializer` |
| [MCP response factory](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Http/Mcp/McpResponseFactory.php), [request handler](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Http/Mcp/McpRequestHandler.php) | `responses` / `streams` → `responseFactory` / `streamFactory`; `guard` → `invocationGuard`, including retained legacy construction |
| [McpToolInvoker](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Application/Mcp/Tool/McpToolInvoker.php) | `validation` / `failures` / `metadata` → `validationService` / `toolFailureMap` / `toolMetadataFilter`; the later never-tagged `tasks` argument instead becomes `taskCapability` directly |
| [McpToolInteraction](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Application/Mcp/Tool/Interaction/McpToolInteraction.php) | `protector` / `confirmations` → `stateProtector` / `confirmationStore` |
| [McpSkillDiscovery](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Application/Mcp/Skill/McpSkillDiscovery.php), [McpSkillResources](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Application/Mcp/Skill/McpSkillResources.php) | `provider` / `resources` → `skillResourceProvider` / `resourceDiscovery`; `streams` → `streamFactory`; real Resource collections remain `resources` |

Other exact released signature exceptions remain unchanged:

- `Domain/Messaging/{Command/CommandMessage,Event/EventMessage,Query/QueryMessage}::__construct(..., Meta $data)`
  and `Message::withMeta(Meta $data)` retain `data` (metadata), as in
  [v1.4.1 Message](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Domain/Messaging/Message.php).
- `ServiceAwareCommandRouter::registerHandler(..., $serviceName)` and
  `ServiceAwareQueryRouter::registerHandler(..., $serviceName)` retain the service-ID parameter, unlike their
  renamed locals/maps; see the released [router](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Messaging/Query/Routing/ServiceAwareQueryRouter.php).
- [ContainerCapabilityRegistrar](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/ServiceContainer/Fight/ContainerCapabilityRegistrar.php)
  retains public `services`, `factories`, `commandHandlers`, `queryHandlers`, `eventSubscribers`, `filters`,
  `collaborators`, `helpers` and `transportFactory` arguments. Private helpers and resolved locals are descriptive.
- [SafeLaravelExceptionHandler](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Http/Laravel/SafeLaravelExceptionHandler.php)
  retains framework/public `report($e)`, `shouldReport($e)` and `render($request, $e)` names.
- [ArrayQueueIterator](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Domain/Collection/Iterator/ArrayQueueIterator.php)
  retains public constructor `cap`. Other released value/collection parameters, including UUID `msb` and tree
  range `lo`/`hi`, remain their actual supported mathematical/API idioms.

## Saved state, extension and dynamic-name exceptions

| Exact source | Retained name and reason |
| --- | --- |
| [QueuedCommandMessage](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Messaging/Laravel/QueuedCommandMessage.php), [QueuedEventMessage](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Messaging/Laravel/QueuedEventMessage.php) | Private `message` is Laravel-serialized job state, not freely renameable implementation. Old jobs need that exact mangled field. A rename needs a separate saved-state/queue migration decision. |
| [SimpleEventDispatcher](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Messaging/Event/Sync/SimpleEventDispatcher.php) | Protected `handlers`, `sorted` and `sortHandlers($eventType)` are released subclass contracts; `sorted` is a callable cache, not a compliance claim. A rename needs future-major extension-contract authorization. |
| [ArrayQueue](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Domain/Collection/ArrayQueue.php), [ArrayQueueIterator](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Domain/Collection/Iterator/ArrayQueueIterator.php) | Private `cap` slots retain exact default serialized state. This is a conservative concrete saved-object hazard, not evidence that every private service graph is supported saved state. A field rename needs an explicit compatibility decision. |
| [PhpEngine::evaluate](https://github.com/johnnickell/fight-common/blob/v1.4.1/src/Adapter/Templating/PhpEngine.php) | `evalFile`, `evalData`, `bufferLevel`, `content` and surrounding locals interact with `extract(..., EXTR_SKIP)` and required consumer templates. Existing evaluation scope/collision behavior is preserved. |
| [Released public-property migration map](public-property-getters.md) and [MCP foundation map](mcp-foundation-namespaces.md) | Public/protected properties, runtime alias/reflection identity and private saved protocol/value state remain unchanged. Getter adoption is not property-removal permission. |

ORM property/column names, Validation/McpToolInfo attributes, Symfony named DI argument strings, PHP alias scanner
`alias` variables, native/framework function-double contracts and externally meaningful array keys are retained.
Test-fixture property names are owned APIs: their actual callers, dynamic flag assignment and explicit closure
captures are reconciled instead of being called release exceptions. Where `compact()` previously depended on a
renamed local, explicit original output keys preserve the transcript. No runtime compatibility magic is introduced.
