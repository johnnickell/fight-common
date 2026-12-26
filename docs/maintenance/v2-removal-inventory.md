# v2.0 deprecated contract removal inventory

Baseline: [v1.5.3](https://github.com/johnnickell/fight-common/tree/v1.5.3) (`86f304a674a8f8a1791b4a2ed739eb9733b0b5fc`). The v1.5.2 and v1.5.3 patches did not change the declarations, properties or constants in this inventory. The released tags below contain the original deprecations (including v1.5.0 notices still worded as planned). For storage changes outside these removals, see the [upgrade guide](https://github.com/johnnickell/fight-common/blob/develop/UPGRADE.md).

## MCP foundation declaration moves

Drain or convert trusted PHP object frames before upgrading; update literal service IDs and type declarations.

| Deprecated contract | Released evidence | Replacement |
| --- | --- | --- |
| `Fight\Common\Application\Mcp\McpCapability` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Capability\McpCapability |
| `Fight\Common\Application\Mcp\McpCapabilityRegistry` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Capability\McpCapabilityRegistry |
| `Fight\Common\Application\Mcp\McpInvocationGuard` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Http\McpInvocationGuard |
| `Fight\Common\Application\Mcp\McpJsonResponse` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Protocol\McpJsonResponse |
| `Fight\Common\Application\Mcp\McpMetadataAwareCapability` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Capability\McpMetadataAwareCapability |
| `Fight\Common\Application\Mcp\McpMirrorDeclaration` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Http\McpMirrorDeclaration |
| `Fight\Common\Application\Mcp\McpOriginPolicy` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Http\McpOriginPolicy |
| `Fight\Common\Application\Mcp\McpProgressReporter` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Tool\McpProgressReporter |
| `Fight\Common\Application\Mcp\McpProtocolError` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Protocol\McpProtocolError |
| `Fight\Common\Application\Mcp\McpProtocolException` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Protocol\Exception\McpProtocolException |
| `Fight\Common\Application\Mcp\McpRequest` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Protocol\McpRequest |
| `Fight\Common\Application\Mcp\McpRequestDecoder` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Protocol\McpRequestDecoder |
| `Fight\Common\Application\Mcp\McpRequestLimits` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Protocol\McpRequestLimits |
| `Fight\Common\Application\Mcp\McpRequestMetadata` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Protocol\McpRequestMetadata |
| `Fight\Common\Application\Mcp\McpRequestMirrors` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Http\McpRequestMirrors |
| `Fight\Common\Application\Mcp\McpResult` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Protocol\McpResult |
| `Fight\Common\Application\Mcp\McpServerInfo` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/docs/maintenance/mcp-foundation-namespaces.md) | Fight\Common\Application\Mcp\Protocol\McpServerInfo |

## MCP HTTP compatibility declarations

Update container IDs, constructor type references and response factories together.

| Deprecated contract | Released evidence | Replacement |
| --- | --- | --- |
| `Fight\Common\Adapter\Http\CodeIgniter\McpResponse` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/CodeIgniter/McpResponse.php) | Fight\Common\Adapter\Mcp\CodeIgniter\McpResponse |
| `Fight\Common\Adapter\Http\Mcp\DenyAllMcpOriginPolicy` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Mcp/DenyAllMcpOriginPolicy.php) | Fight\Common\Adapter\Mcp\Http\DenyAllMcpOriginPolicy |
| `Fight\Common\Adapter\Http\Mcp\ExactMcpOriginPolicy` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Mcp/ExactMcpOriginPolicy.php) | Fight\Common\Adapter\Mcp\Http\ExactMcpOriginPolicy |
| `Fight\Common\Adapter\Http\Mcp\McpHeaderValidator` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Mcp/McpHeaderValidator.php) | Fight\Common\Adapter\Mcp\Http\McpHeaderValidator |
| `Fight\Common\Adapter\Http\Mcp\McpOrigin` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Mcp/McpOrigin.php) | Fight\Common\Adapter\Mcp\Http\McpOrigin |
| `Fight\Common\Adapter\Http\Mcp\McpRequestHandler` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Mcp/McpRequestHandler.php) | Fight\Common\Adapter\Mcp\Http\McpRequestHandler |
| `Fight\Common\Adapter\Http\Mcp\McpResponseEmitter` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Mcp/McpResponseEmitter.php) | Fight\Common\Adapter\Mcp\Http\McpResponseEmitter |
| `Fight\Common\Adapter\Http\Mcp\McpResponseFactory` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Mcp/McpResponseFactory.php) | Fight\Common\Adapter\Mcp\Http\McpResponseFactory |
| `Fight\Common\Adapter\Http\Symfony\McpResponseFactory` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Symfony/McpResponseFactory.php) | Fight\Common\Adapter\Mcp\Symfony\McpResponseFactory |

## Readonly property reads

Named arguments unchanged; native PHP storage/reflective hydration must not depend on the old public field.

| Deprecated contract | Released evidence | Replacement |
| --- | --- | --- |
| `Fight\Common\Adapter\Http\Error\SafeHttpFailure::$metadata` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Error/SafeHttpFailure.php) | metadata() |
| `Fight\Common\Adapter\Http\Error\SafeHttpFailure::$status` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Error/SafeHttpFailure.php) | status() |
| `Fight\Common\Adapter\Http\Error\SafeHttpMetadata::$allow` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Error/SafeHttpMetadata.php) | allow() |
| `Fight\Common\Adapter\Http\Error\SafeHttpMetadata::$challenge` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Error/SafeHttpMetadata.php) | challenge() |
| `Fight\Common\Adapter\Http\Error\SafeHttpMetadata::$retryAfterSeconds` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Error/SafeHttpMetadata.php) | retryAfterSeconds() |
| `Fight\Common\Adapter\Http\Error\SafeHttpPresentation::$data` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Error/SafeHttpPresentation.php) | data() |
| `Fight\Common\Adapter\Http\Error\SafeHttpPresentation::$message` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Error/SafeHttpPresentation.php) | message() |
| `Fight\Common\Adapter\Http\Error\SafeHttpPresentation::$metadata` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Http/Error/SafeHttpPresentation.php) | metadata() |
| `Fight\Common\Application\Auth\OAuth\OAuthResourceMetadata::$authorizationServers` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthResourceMetadata.php) | authorizationServers() |
| `Fight\Common\Application\Auth\OAuth\OAuthResourceMetadata::$metadataUrl` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthResourceMetadata.php) | metadataUrl() |
| `Fight\Common\Application\Auth\OAuth\OAuthResourceMetadata::$resource` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthResourceMetadata.php) | resource() |
| `Fight\Common\Application\Auth\OAuth\OAuthResourceMetadata::$scopesSupported` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthResourceMetadata.php) | scopesSupported() |
| `Fight\Common\Application\Auth\OAuth\OAuthResourceServer::$requirements` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthResourceServer.php) | requirements() |
| `Fight\Common\Application\Auth\OAuth\OAuthScopeSet::$values` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthScopeSet.php) | values() |
| `Fight\Common\Application\Auth\OAuth\OAuthTokenRequirements::$activeKeyIds` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthTokenRequirements.php) | activeKeyIds() |
| `Fight\Common\Application\Auth\OAuth\OAuthTokenRequirements::$allowedAlgorithms` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthTokenRequirements.php) | allowedAlgorithms() |
| `Fight\Common\Application\Auth\OAuth\OAuthTokenRequirements::$clockSkewSeconds` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthTokenRequirements.php) | clockSkewSeconds() |
| `Fight\Common\Application\Auth\OAuth\OAuthTokenRequirements::$metadata` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthTokenRequirements.php) | metadata() |
| `Fight\Common\Application\Auth\OAuth\OAuthTokenRequirements::$requiredClaimTypes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthTokenRequirements.php) | requiredClaimTypes() |
| `Fight\Common\Application\Auth\OAuth\OAuthTokenRequirements::$tokenType` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthTokenRequirements.php) | tokenType() |
| `Fight\Common\Application\Auth\OAuth\OAuthValidatedClaims::$algorithm` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthValidatedClaims.php) | algorithm() |
| `Fight\Common\Application\Auth\OAuth\OAuthValidatedClaims::$claims` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthValidatedClaims.php) | claims() |
| `Fight\Common\Application\Auth\OAuth\OAuthValidatedClaims::$grantedScopes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthValidatedClaims.php) | grantedScopes() |
| `Fight\Common\Application\Auth\OAuth\OAuthValidatedClaims::$keyId` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthValidatedClaims.php) | keyId() |
| `Fight\Common\Application\Auth\OAuth\OAuthValidatedClaims::$tokenType` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Auth/OAuth/OAuthValidatedClaims.php) | tokenType() |
| `Fight\Common\Application\Mcp\McpRequestLimits::$maxBytes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/McpRequestLimits.php) | maxBytes() |
| `Fight\Common\Application\Mcp\McpRequestLimits::$maxDepth` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/McpRequestLimits.php) | maxDepth() |
| `Fight\Common\Application\Mcp\Resource\McpResourceLimits::$maxDescriptorBytes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Resource/McpResourceLimits.php) | maxDescriptorBytes() |
| `Fight\Common\Application\Mcp\Resource\McpResourceLimits::$maxDescriptors` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Resource/McpResourceLimits.php) | maxDescriptors() |
| `Fight\Common\Application\Mcp\Resource\McpResourceLimits::$maxProviders` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Resource/McpResourceLimits.php) | maxProviders() |
| `Fight\Common\Application\Mcp\Resource\McpResourceLimits::$maxResultBytes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Resource/McpResourceLimits.php) | maxResultBytes() |
| `Fight\Common\Application\Mcp\Resource\McpResourceLimits::$maxUriBytes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Resource/McpResourceLimits.php) | maxUriBytes() |
| `Fight\Common\Application\Mcp\Resource\McpResourceLimits::$pageSize` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Resource/McpResourceLimits.php) | pageSize() |
| `Fight\Common\Application\Mcp\Resource\McpResourceReadLimits::$maxContentBytes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Resource/McpResourceReadLimits.php) | maxContentBytes() |
| `Fight\Common\Application\Mcp\Resource\McpResourceReadLimits::$maxResultBytes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Resource/McpResourceReadLimits.php) | maxResultBytes() |
| `Fight\Common\Application\Mcp\Skill\McpSkillDiscoveryLimits::$maxEntries` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillDiscoveryLimits.php) | maxEntries() |
| `Fight\Common\Application\Mcp\Skill\McpSkillDiscoveryLimits::$maxEntryBytes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillDiscoveryLimits.php) | maxEntryBytes() |
| `Fight\Common\Application\Mcp\Skill\McpSkillDiscoveryLimits::$maxResultBytes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillDiscoveryLimits.php) | maxResultBytes() |
| `Fight\Common\Application\Mcp\Skill\McpSkillDiscoveryLimits::$maxUriBytes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillDiscoveryLimits.php) | maxUriBytes() |
| `Fight\Common\Application\Mcp\Skill\McpSkillDiscoveryLimits::$pageSize` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillDiscoveryLimits.php) | pageSize() |
| `Fight\Common\Application\Mcp\Skill\McpSkillFile::$bytes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillFile.php) | bytes() |
| `Fight\Common\Application\Mcp\Skill\McpSkillFile::$digest` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillFile.php) | digest() |
| `Fight\Common\Application\Mcp\Skill\McpSkillFile::$mimeType` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillFile.php) | mimeType() |
| `Fight\Common\Application\Mcp\Skill\McpSkillFile::$path` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillFile.php) | path() |
| `Fight\Common\Application\Mcp\Skill\McpSkillFile::$text` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillFile.php) | text() |
| `Fight\Common\Application\Mcp\Skill\McpSkillLimits::$maxDepth` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillLimits.php) | maxDepth() |
| `Fight\Common\Application\Mcp\Skill\McpSkillLimits::$maxEntryBytes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillLimits.php) | maxEntryBytes() |
| `Fight\Common\Application\Mcp\Skill\McpSkillLimits::$maxFiles` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillLimits.php) | maxFiles() |
| `Fight\Common\Application\Mcp\Skill\McpSkillLimits::$maxFrontmatterBytes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillLimits.php) | maxFrontmatterBytes() |
| `Fight\Common\Application\Mcp\Skill\McpSkillLimits::$maxTotalBytes` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Skill/McpSkillLimits.php) | maxTotalBytes() |

## Default-only schema constants

Read the composed selection; keep table names, data, index names and writer/reader wiring stable.

| Deprecated contract | Released evidence | Replacement |
| --- | --- | --- |
| `Fight\Common\Adapter\Mcp\Persistence\Execution\Dbal\DbalObservationSchema::TABLES` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Mcp/Persistence/Execution/Dbal/DbalObservationSchema.php) | DbalObservationTables: schemaTable()->name(), sessionTable()->name(), phaseTable()->name(), observationTable()->name(), contentTable()->name() |
| `Fight\Common\Adapter\Mcp\Persistence\Notice\Dbal\DbalNoticeSchema::TABLES` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Mcp/Persistence/Notice/Dbal/DbalNoticeSchema.php) | DbalNoticeTables: stateTable()->name(), noticeTable()->name(), relationshipTable()->name(), comparisonTable()->name() |
| `Fight\Common\Adapter\Mcp\Persistence\Subscription\Dbal\DbalSubscriptionSchema::TABLES` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Mcp/Persistence/Subscription/Dbal/DbalSubscriptionSchema.php) | DbalSubscriptionTables: stateTable()->name(), subscriptionTable()->name() |
| `Fight\Common\Adapter\Mcp\Persistence\Task\Dbal\DbalTaskSchema::TABLES` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Mcp/Persistence/Task/Dbal/DbalTaskSchema.php) | DbalTaskTables: stateTable()->name(), taskTable()->name() |

## Earlier deprecations

Shared preparation for the matching rows:

- **Class move:** Update literal class IDs, imports and framework wiring; drain saved native objects if the old identity is present.
- **Doctrine type move:** Keep DBAL registered type names and stored encoding; update the mapped PHP declaration.
- **Webhook retirement:** Drain old request/worker payloads and remove dispatcher wiring before upgrade.
- **Transactional callback:** Move the work into the transactional callback; retain exception/rollback handling.
- **Serializer move:** Drain or convert trusted serialized values and queues; Domain serializer interfaces remain.

| Deprecated contract | Released evidence | Replacement | Consumer preparation |
| --- | --- | --- | --- |
| `Scheduler::__construct(), its processFactory parameter and the implicit Symfony bridge` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/docs/scheduler.md) | Scheduler::withProcessRunner() and an explicit Application ProcessRunner | Wire a runner before registering command jobs; preserve scheduling options and operational behavior. |
| `Fight\Common\Adapter\Auth\Hmac\HmacWebhookDispatcher` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Auth/Hmac/HmacWebhookDispatcher.php) | None; retire the legacy AI webhook flow. MCP Tools are not a drop-in replacement. | Webhook retirement |
| `Fight\Common\Adapter\Cache\PsrCache` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Cache/PsrCache.php) | Fight\Common\Adapter\Cache\Psr6\Psr6Cache | Class move |
| `Fight\Common\Adapter\DependencyInjection\CommandFilterCompilerPass` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/DependencyInjection/CommandFilterCompilerPass.php) | Fight\Common\Adapter\ServiceContainer\Symfony\CommandFilterCompilerPass | Class move |
| `Fight\Common\Adapter\DependencyInjection\CommandHandlerCompilerPass` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/DependencyInjection/CommandHandlerCompilerPass.php) | Fight\Common\Adapter\ServiceContainer\Symfony\CommandHandlerCompilerPass | Class move |
| `Fight\Common\Adapter\DependencyInjection\EventMappingProviderCompilerPass` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/DependencyInjection/EventMappingProviderCompilerPass.php) | Fight\Common\Adapter\ServiceContainer\Symfony\EventMappingProviderCompilerPass | Class move |
| `Fight\Common\Adapter\DependencyInjection\EventSubscriberCompilerPass` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/DependencyInjection/EventSubscriberCompilerPass.php) | Fight\Common\Adapter\ServiceContainer\Symfony\EventSubscriberCompilerPass | Class move |
| `Fight\Common\Adapter\DependencyInjection\QueryFilterCompilerPass` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/DependencyInjection/QueryFilterCompilerPass.php) | Fight\Common\Adapter\ServiceContainer\Symfony\QueryFilterCompilerPass | Class move |
| `Fight\Common\Adapter\DependencyInjection\QueryHandlerCompilerPass` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/DependencyInjection/QueryHandlerCompilerPass.php) | Fight\Common\Adapter\ServiceContainer\Symfony\QueryHandlerCompilerPass | Class move |
| `Fight\Common\Adapter\DependencyInjection\TemplateHelperCompilerPass` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/DependencyInjection/TemplateHelperCompilerPass.php) | Fight\Common\Adapter\ServiceContainer\Symfony\TemplateHelperCompilerPass | Class move |
| `Fight\Common\Adapter\Doctrine\AuditEntryIdDataType` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Doctrine/AuditEntryIdDataType.php) | Fight\Common\Adapter\Persistence\Doctrine\Type\AuditEntryIdDataType | Doctrine type move |
| `Fight\Common\Adapter\Doctrine\EmailAddressDataType` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Doctrine/EmailAddressDataType.php) | Fight\Common\Adapter\Persistence\Doctrine\Type\EmailAddressDataType | Doctrine type move |
| `Fight\Common\Adapter\Doctrine\JsonObjectDataType` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Doctrine/JsonObjectDataType.php) | Fight\Common\Adapter\Persistence\Doctrine\Type\JsonObjectDataType | Doctrine type move |
| `Fight\Common\Adapter\Doctrine\MbStringObjectDataType` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Doctrine/MbStringObjectDataType.php) | Fight\Common\Adapter\Persistence\Doctrine\Type\MbStringObjectDataType | Doctrine type move |
| `Fight\Common\Adapter\Doctrine\MbStringTextDataType` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Doctrine/MbStringTextDataType.php) | Fight\Common\Adapter\Persistence\Doctrine\Type\MbStringTextDataType | Doctrine type move |
| `Fight\Common\Adapter\Doctrine\MessageDataType` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Doctrine/MessageDataType.php) | Fight\Common\Adapter\Persistence\Doctrine\Type\MessageDataType | Doctrine type move |
| `Fight\Common\Adapter\Doctrine\MetaDataType` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Doctrine/MetaDataType.php) | Fight\Common\Adapter\Persistence\Doctrine\Type\MetaDataType | Doctrine type move |
| `Fight\Common\Adapter\Doctrine\StringObjectDataType` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Doctrine/StringObjectDataType.php) | Fight\Common\Adapter\Persistence\Doctrine\Type\StringObjectDataType | Doctrine type move |
| `Fight\Common\Adapter\Doctrine\StringTextDataType` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Doctrine/StringTextDataType.php) | Fight\Common\Adapter\Persistence\Doctrine\Type\StringTextDataType | Doctrine type move |
| `Fight\Common\Adapter\Doctrine\TypeDataType` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Doctrine/TypeDataType.php) | Fight\Common\Adapter\Persistence\Doctrine\Type\TypeDataType | Doctrine type move |
| `Fight\Common\Adapter\Doctrine\UriDataType` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Doctrine/UriDataType.php) | Fight\Common\Adapter\Persistence\Doctrine\Type\UriDataType | Doctrine type move |
| `Fight\Common\Adapter\Doctrine\UrlDataType` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Doctrine/UrlDataType.php) | Fight\Common\Adapter\Persistence\Doctrine\Type\UrlDataType | Doctrine type move |
| `Fight\Common\Adapter\Doctrine\UuidDataType` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Doctrine/UuidDataType.php) | Fight\Common\Adapter\Persistence\Doctrine\Type\UuidDataType | Doctrine type move |
| `Fight\Common\Adapter\EventSubscriber\SymfonyExceptionSubscriber` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/EventSubscriber/SymfonyExceptionSubscriber.php) | Fight\Common\Adapter\Http\Symfony\EventSubscriber\SafeSymfonyExceptionSubscriber | Follow the [explicit Symfony wiring](../safe-http-errors.md#symfony-native-exception-lifecycle). Remove the old listener IDs; do not run both listeners. |
| `Fight\Common\Adapter\EventSubscriber\SymfonyValidationSubscriber` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/EventSubscriber/SymfonyValidationSubscriber.php) | Fight\Common\Adapter\Http\Symfony\EventSubscriber\SymfonyValidationSubscriber | Class move |
| `Fight\Common\Adapter\Filesystem\SymfonyFilesystem` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Filesystem/SymfonyFilesystem.php) | Fight\Common\Adapter\Filesystem\Symfony\SymfonyFilesystem | Class move |
| `Fight\Common\Adapter\HttpFoundation\JSendResponse` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/HttpFoundation/JSendResponse.php) | Fight\Common\Adapter\Http\Symfony\JSendResponse | Translate raw status/message/data construction to the typed JSend projection; do not merely rename imports. |
| `Fight\Common\Adapter\HttpKernel\ErrorController` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/HttpKernel/ErrorController.php) | Fight\Common\Adapter\Http\Symfony\Controller\SafeErrorController | Follow the [explicit Symfony wiring](../safe-http-errors.md#symfony-native-exception-lifecycle). Replace the old controller and listener together and supply redacting diagnostics. |
| `Fight\Common\Adapter\HttpKernel\JsonRequestMiddleware` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/HttpKernel/JsonRequestMiddleware.php) | Fight\Common\Adapter\Middleware\Symfony\JsonRequestMiddleware | Class move |
| `Fight\Common\Adapter\Messaging\Command\Async\MessengerCommandBus` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Messaging/Command/Async/MessengerCommandBus.php) | Fight\Common\Adapter\Messaging\Symfony\MessengerCommandBus | Class move |
| `Fight\Common\Adapter\Messaging\Event\Async\MessengerEventDispatcher` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Messaging/Event/Async/MessengerEventDispatcher.php) | Fight\Common\Adapter\Messaging\Symfony\MessengerEventDispatcher | Class move |
| `Fight\Common\Adapter\Messaging\Handler\SymfonyCommandMessageHandler` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Messaging/Handler/SymfonyCommandMessageHandler.php) | Fight\Common\Adapter\Messaging\Handler\CommandMessageHandler | Class move |
| `Fight\Common\Adapter\Messaging\Handler\SymfonyEventMessageHandler` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Messaging/Handler/SymfonyEventMessageHandler.php) | Fight\Common\Adapter\Messaging\Handler\EventMessageHandler | Class move |
| `Fight\Common\Adapter\Messaging\Serializer\SymfonyMessageSerializer` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Messaging/Serializer/SymfonyMessageSerializer.php) | Fight\Common\Adapter\Messaging\Symfony\Serializer\SymfonyMessageSerializer | Class move |
| `Fight\Common\Adapter\Repository\DoctrineUnitOfWork` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Repository/DoctrineUnitOfWork.php) | Fight\Common\Adapter\Persistence\Doctrine\DoctrineTransactionalUnitOfWork | Transactional callback |
| `Fight\Common\Adapter\Routing\SymfonyUrlGenerator` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Adapter/Routing/SymfonyUrlGenerator.php) | Fight\Common\Adapter\Routing\Symfony\SymfonyUrlGenerator | Class move |
| `Fight\Common\Application\Auth\WebhookDispatcher` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Application/Auth/WebhookDispatcher.php) | None; retire the legacy AI webhook flow. MCP Tools are not a drop-in replacement. | Webhook retirement |
| `Fight\Common\Application\Repository\UnitOfWork` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Application/Repository/UnitOfWork.php) | Fight\Common\Application\Repository\TransactionalUnitOfWork::commitTransactional() | Transactional callback |
| `UnitOfWork::commit()` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Application/Repository/UnitOfWork.php) | TransactionalUnitOfWork::commitTransactional() | Run the intended mutation inside the transaction callback. |
| `Fight\Common\Domain\Auth\AiOperation` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Domain/Auth/AiOperation.php) | None; retire the legacy AI webhook flow. MCP Tools are not a drop-in replacement. | Webhook retirement |
| `Fight\Common\Domain\Serialization\JsonSerializer` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Domain/Serialization/JsonSerializer.php) | Fight\Common\Application\Serialization\JsonSerializer | Serializer move |
| `Fight\Common\Domain\Serialization\PhpSerializer` | [v1.2.0](https://github.com/johnnickell/fight-common/blob/v1.2.0/src/Domain/Serialization/PhpSerializer.php) | Fight\Common\Application\Serialization\PhpSerializer | Serializer move |
| `Adapter\Http\Laravel\Controller\ErrorController` | [v1.4.0](https://github.com/johnnickell/fight-common/blob/v1.4.0/docs/safe-http-errors.md) | Adapter\Http\Laravel\SafeLaravelExceptionHandler | Update exception bindings; retain native HTML delegation. |
| `Adapter\Http\Symfony\Controller\ErrorController` | [v1.4.0](https://github.com/johnnickell/fight-common/blob/v1.4.0/docs/safe-http-errors.md) | Adapter\Http\Symfony\Controller\SafeErrorController | Update the configured controller and listener together. |
| `Adapter\Http\Symfony\EventSubscriber\SymfonyExceptionSubscriber` | [v1.4.0](https://github.com/johnnickell/fight-common/blob/v1.4.0/docs/safe-http-errors.md) | Adapter\Http\Symfony\EventSubscriber\SafeSymfonyExceptionSubscriber | Explicitly install safe presentation; retain native HTML delegation and inspect validation status. |
| `Adapter\ServiceContainer\Laravel\HttpServiceProvider` | [v1.4.0](https://github.com/johnnickell/fight-common/blob/v1.4.0/docs/safe-http-errors.md) | Retained: this provider registers only the supported Laravel `JSendResponse` singleton. | Do not remove the response-service registration unless your own composition supplies it. Remove your old error-controller binding separately. |
| `Fight\Common\Adapter\Middleware\Psr15\JSendErrorMiddleware` | [v1.4.0](https://github.com/johnnickell/fight-common/blob/v1.4.0/src/Adapter/Middleware/Psr15/JSendErrorMiddleware.php) | Fight\Common\Adapter\Middleware\Psr15\SafeJSendErrorMiddleware | Configure safe projection, diagnostics and typed public error mapping explicitly. |
| `Fight\Common\Adapter\Mcp\Operation\Hmac\HmacWebhookDispatcher` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Adapter/Mcp/Operation/Hmac/HmacWebhookDispatcher.php) | None; retire the legacy AI webhook flow. MCP Tools are not a drop-in replacement. | Webhook retirement |
| `Fight\Common\Application\Mcp\Operation\WebhookDispatcher` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Application/Mcp/Operation/WebhookDispatcher.php) | None; retire the legacy AI webhook flow. MCP Tools are not a drop-in replacement. | Webhook retirement |
| `Fight\Common\Domain\Mcp\Operation\AiOperation` | [v1.5.0](https://github.com/johnnickell/fight-common/blob/v1.5.0/src/Domain/Mcp/Operation/AiOperation.php) | None; retire the legacy AI webhook flow. MCP Tools are not a drop-in replacement. | Webhook retirement |

## Verification and migration boundaries

Packagist source references agree with the released commits `a2cd615d9b5064c9c30e994655536176249cd73b` (v1.2.0),
`87b9580c072f3149d574e09865daa79620c92118` (v1.4.0), and `06fb5cd3720af9cf8295198f74040d95b64c5155` (v1.5.0).
[ADR 0011](https://github.com/johnnickell/fight-common/blob/develop/planning/adr/0011-non-structural-compatibility-policy.md)
requires one actually released minor; v1.5.3 is the comparison baseline, not a second required deprecation window.

- MCP canonical names now own the actual declarations. New native frames use the canonical class and private
  property scopes. Retain explicit array/JSON protocol formats; don't deserialize old native frames against the new
  classes without a planned conversion. Do any trusted export/drain with the old version loaded before changing versions.
- Public-read removal also changes reflection, generic object enumeration and native JSON property projection.
  Use the typed getter or an existing explicit wire projection, not a generic object cast. Keep constructor
  argument names as documented. Migrate persisted object state before mixing old and new workers.
- Safe HTTP is explicit framework composition, not simply a namespace rename. The intermediate Symfony exception
  names under `Adapter\Http\Symfony` were the 1.x migration path; they are also removed in 2.0. Follow the
  [Symfony wiring](../safe-http-errors.md#symfony-native-exception-lifecycle) to replace the old controller and listener,
  configure redacting diagnostics, and keep the separate validation subscriber where used. In Laravel, keep the
  response provider and bind the safe exception handler if you were using the old exception path. Recheck negotiated
  JSON/HTML, status and redaction.
- These removals do not require changing registered Doctrine type names or moving tables or data. Selection-based
  table names come from the same selection passed to the schema and repositories. The queue and Event Sourcing
  column changes in the upgrade guide are separate, consumer-owned operations; Common does not run them.

## Representative consumer checks

Read-only source checks found old MCP fixture imports in Fight Access Control tests and a `PsrCache` class ID in
Fight Agent OS's cache configuration. Move those imports and that registration to the exact replacements above
before those projects adopt 2.0. Their current Composer constraints still select 1.x; no consumer source,
installed dependencies, queues or stored data were changed. The source check cannot prove that saved PHP objects
are absent or that a complete application upgrade will pass.

## Excluded

Strict Pagination and ResultSet construction belongs to TASK-00227. Root MCP Responder and Diagnostics, Domain serializer interfaces, Standards, native ORM mappings, Doctrine type-name constants and dependency floors are not deprecated by this inventory.
