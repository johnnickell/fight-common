<?php

declare(strict_types=1);

namespace Fight\Test\Common\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\Common\Adapter\Mcp\Persistence\Notice\Dbal\DbalNoticeSchema;
use Fight\Common\Adapter\Mcp\Persistence\Subscription\Dbal\DbalSubscriptionSchema;
use Fight\Common\Adapter\Mcp\Persistence\Subscription\Dbal\DbalSubscriptionStore;
use Fight\Common\Application\Mcp\Notice\Exception\NoticeReadFailed;
use Fight\Test\Common\Fixture\Mcp\ContentionObservations;
use Fight\Test\Common\TestCase\Mcp\LifecycleTables;
use Fight\Test\Common\TestCase\Mcp\Notice\NoticeFixture;
use Fight\Test\Common\TestCase\Mcp\Notice\NoticeRecoveryFixture;
use Fight\Test\Common\TestCase\Mcp\Notice\NoticeRemovalFixture;
use Fight\Test\Common\TestCase\Mcp\SubscriptionFixture;
use LogicException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

#[CoversNothing]
final class McpSubscriptionJourneyTest extends TestCase
{
    private string $directory;
    private Connection $connection;
    private LifecycleTables $tables;
    private array $defaultSnapshot = [];
    private array $processes = [];
    private array $evidence = [];

    public function test_that_configured_sqlite_live_streams_isolate_reused_ids_and_recheck_queued_signals(): void
    {
        $this->setupDatabase('sqlite', true);
        $leftConnection = DriverManager::getConnection($this->connection->getParams());
        $rightConnection = DriverManager::getConnection($this->connection->getParams());
        $left = new SubscriptionFixture($leftConnection, 'scope', lifetime: 15, noticeTables: $this->tables->notice, subscriptionTables: $this->tables->subscription, installSchema: false);
        $right = new SubscriptionFixture($rightConnection, 'scope-2', lifetime: 15, noticeTables: $this->tables->notice, subscriptionTables: $this->tables->subscription, installSchema: false);
        $requestedUri = 'file:///allowed';
        $unrequestedUri = 'file:///allowed-extra';
        $right->allowedResourceUris = [$requestedUri, $unrequestedUri];
        self::assertTrue($right->allows($right->subscriber(), 'resourceSubscriptions', $unrequestedUri, null), 'Policy must allow the unrequested URI');
        $leftResponse = $left->endpoint->handle(SubscriptionFixture::request(['toolsListChanged' => true], 7));
        $rightResponse = $right->endpoint->handle(SubscriptionFixture::request(['toolsListChanged' => true, 'resourceSubscriptions' => [$requestedUri]], 7));
        $leftBody = $leftResponse->getBody();
        $rightBody = $rightResponse->getBody();
        $subscriptionId = 'io.modelcontextprotocol/subscriptionId';
        $meta = ['_meta' => [$subscriptionId => 7]];
        $leftNotices = [];
        $leftAllowed = true;
        $left->policy = static function ($filter, $uri, $notice) use (&$leftNotices, &$leftAllowed): bool {
            if ($notice !== null) {
                $leftNotices[$notice->id()] = $leftAllowed;
            }

            return $leftAllowed;
        };

        try {
            $wire = [$leftBody->read(65536), $rightBody->read(65536)];
            foreach ($wire as $ack) {
                $frame = $this->decodeDataFrame($ack);
                self::assertSame('notifications/subscriptions/acknowledged', $frame['method']);
                self::assertSame(7, $frame['params']['_meta'][$subscriptionId]);
            }
            $rows = $this->connection->fetchAllAssociative($this->sql('SELECT * FROM fight_mcp_subscriptions WHERE closed_at = 0'));
            self::assertCount(2, $rows);
            self::assertNotSame($rows[0]['registration_id'], $rows[1]['registration_id']);
            self::assertNotSame($rows[0]['owner'], $rows[1]['owner']);
            $contexts = array_map(static fn ($row) => json_decode($row['context'], true, flags: JSON_THROW_ON_ERROR), $rows);
            self::assertEqualsCanonicalizing([['scope'], ['scope-2']], array_column(array_column($contexts, 'selection'), 'scopes'));

            $writer = new NoticeFixture($this->connection, $this->tables->notice);
            foreach ([
                ['id' => 'a', 'scope' => 'scope', 'type' => 'mcp.tools.list_changed', 'metadata' => ['app/hidden' => 'CONCEALED-A']],
                ['id' => 'b-tool', 'scope' => 'scope-2', 'type' => 'mcp.tools.list_changed'],
                ['id' => 'b', 'scope' => 'scope-2', 'type' => 'mcp.resources.updated', 'metadata' => ['mcp/uri' => $requestedUri, 'app/hidden' => 'CONCEALED-B']],
                ['id' => 'unrequested-resource', 'scope' => 'scope-2', 'type' => 'mcp.resources.updated', 'metadata' => ['mcp/uri' => $unrequestedUri]],
                ['id' => 'hidden-resource', 'scope' => 'scope-2', 'type' => 'mcp.resources.updated', 'metadata' => ['mcp/uri' => 'file:///hidden']],
                ['id' => 'after-revoke', 'scope' => 'scope', 'type' => 'mcp.tools.list_changed', 'metadata' => ['app/hidden' => 'CONCEALED-QUEUED']]
            ] as $notice) {
                $writer->record($notice);
            }

            // Pulling the first left frame pauses delivery with the second left notice already queued.
            $wire[] = $leftBody->read(65536);
            $leftAllowed = false;
            $wire[] = $rightBody->read(65536);
            $wire[] = $rightBody->read(65536);
            self::assertSame(['jsonrpc' => '2.0', 'method' => 'notifications/tools/list_changed', 'params' => $meta], $this->decodeDataFrame($wire[2]));
            self::assertSame(['jsonrpc' => '2.0', 'method' => 'notifications/tools/list_changed', 'params' => $meta], $this->decodeDataFrame($wire[3]));
            self::assertSame(['jsonrpc' => '2.0', 'method' => 'notifications/resources/updated', 'params' => $meta + ['uri' => $requestedUri]], $this->decodeDataFrame($wire[4]));
            self::assertStringNotContainsString('CONCEALED', implode($wire));
            self::assertSame(": keepalive\n\n", $leftBody->read(65536), 'The queued, now-revoked tool notice is not sent');
            self::assertSame(['a' => true, 'after-revoke' => false], $leftNotices);
            self::assertSame(": keepalive\n\n", $rightBody->read(65536), 'Other scopes and unrequested URIs are not sent');
        } finally {
            $leftBody->close();
            $rightBody->close();
            $leftConnection->close();
            $rightConnection->close();
        }
        self::assertSame([], $left->diagnostics);
        self::assertSame([], $right->diagnostics);
        self::assertSame(2, (int) $this->connection->fetchOne($this->sql('SELECT COUNT(*) FROM fight_mcp_subscriptions WHERE closed_at > 0')));
        $this->evidence['wire'] = $wire;
        $this->evidence['open_registrations'] = $rows;
        $this->evidence['left_notice_decisions'] = $leftNotices;
        $this->assertRetainedScopeNotices(['a', 'after-revoke']);
    }

    #[DataProvider('configuredSqliteLiveOutcomes')]
    public function test_that_configured_sqlite_http_stream_completes_only_with_a_healthy_source(bool $sourceFails): void
    {
        $this->setupDatabase('sqlite', true);
        $writer = new NoticeFixture($this->connection, $this->tables->notice);
        $socket = $this->open($this->server('scope'), ['toolsListChanged' => true]);
        self::assertSame('notifications/subscriptions/acknowledged', $this->nextFrame($socket)['method']);
        touch($this->directory.'/pause-source');
        $deadline = microtime(true) + 1;
        while (!file_exists($this->directory.'/source-paused') && microtime(true) < $deadline) {
            usleep(1000);
            clearstatcache();
        }
        self::assertFileExists($this->directory.'/source-paused');
        $writer->record(['id' => 'retained', 'type' => 'mcp.tools.list_changed', 'metadata' => ['app/hidden' => 'CONCEALED']]);
        if ($sourceFails) {
            touch($this->directory.'/source-failure');
        }
        unlink($this->directory.'/pause-source');

        $tail = $this->drain($socket);
        $this->evidence['tail'] = $tail;
        $runtime = json_decode(file_get_contents($this->directory.'/closed-scope.json'), true, flags: JSON_THROW_ON_ERROR);
        if ($sourceFails) {
            self::assertSame([], $tail, 'A failed source sends neither a change nor graceful completion');
            self::assertSame([NoticeReadFailed::class], $runtime['diagnostics']);
        } else {
            $meta = ['_meta' => ['io.modelcontextprotocol/subscriptionId' => 7]];
            self::assertSame([
                ['jsonrpc' => '2.0', 'method' => 'notifications/tools/list_changed', 'params' => $meta],
                ['jsonrpc' => '2.0', 'id' => 7, 'result' => ['resultType' => 'complete'] + $meta]
            ], $tail);
            self::assertSame([], $runtime['diagnostics']);
        }
        self::assertSame(1, (int) $this->connection->fetchOne($this->sql('SELECT COUNT(*) FROM fight_mcp_subscriptions WHERE closed_at > 0')));
        $this->assertRetainedScopeNotices(['retained']);
    }

    public static function configuredSqliteLiveOutcomes(): iterable
    {
        yield 'healthy' => [false];
        yield 'failed-source' => [true];
    }

    private function decodeDataFrame(string $wire): array
    {
        self::assertStringStartsWith('data: ', $wire);

        return json_decode(substr($wire, 6), true, flags: JSON_THROW_ON_ERROR);
    }

    private function assertRetainedScopeNotices(array $expectedIds): void
    {
        $poll = new NoticeRecoveryFixture($this->connection, tables: $this->tables->notice);
        $recovered = $poll->call(['scopes' => ['scope']]);
        $this->evidence['polling'] = $recovered;
        $content = $recovered['body']['result']['structuredContent'];
        self::assertSame(200, $recovered['status']);
        self::assertSame('complete', $content['status']);
        self::assertSame($expectedIds, array_column($content['notices'], 'id'));
        self::assertFalse($this->connection->isTransactionActive());
    }

    #[DataProvider('operatorQueryDatabase')]
    public function test_that_independent_routed_operator_queries_summarize_then_page_actual_streams_with_current_inspection_grants(string $backend, bool $configured): void
    {
        $this->setupDatabase($backend, $configured);
        $left = $this->open($this->server('scope'), ['toolsListChanged' => true, 'promptsListChanged' => true, 'resourceSubscriptions' => ['file:///allowed', 'file:///hidden']], 'psr&lifetime=15');
        $ackLeft = $this->nextFrame($left);
        $right = $this->open($this->server('scope'), ['toolsListChanged' => true], 'psr&lifetime=15');
        $ackRight = $this->nextFrame($right);
        $hidden = $this->open($this->server('CONCEALED'), ['toolsListChanged' => true], 'psr&lifetime=15');
        $this->nextFrame($hidden);
        self::assertSame(7, $ackLeft['params']['_meta']['io.modelcontextprotocol/subscriptionId']);
        self::assertSame(7, $ackRight['params']['_meta']['io.modelcontextprotocol/subscriptionId']);
        $before = $this->connection->fetchAllAssociative($this->sql('SELECT * FROM fight_mcp_subscriptions ORDER BY registration_id'));
        $base = ['scopes' => ['scope', 'CONCEALED'], 'granted_scopes' => ['scope']];
        $inspection = $this->inspectSubscribers([
            $base + ['query' => 'summary'], $base + ['query' => 'page', 'page' => 1], $base + ['query' => 'page', 'page' => 2],
            ['query' => 'summary', 'scopes' => ['scope', 'CONCEALED'], 'granted_scopes' => []],
            $base + ['query' => 'page', 'filters' => ['subscriber' => 'SUPER_ADMIN']]
        ]);
        self::assertNotSame(getmypid(), $inspection['process']); self::assertSame(5, $inspection['admissions']); self::assertFalse($inspection['transaction_active']);
        [$summary, $first, $second, $revoked, $notAuthority] = $inspection['results'];
        self::assertSame(2, $summary['subscriptions']); self::assertSame(1, $summary['subscriber_ids']); $this->assertSubscriberStates($summary, 2, 0);
        self::assertSame(2, $first['total']); self::assertSame(2, $second['total']);
        self::assertNotSame($first['subscribers'][0]['registration_id'], $second['subscribers'][0]['registration_id']);
        $views = [...$first['subscribers'], ...$second['subscribers']];
        foreach ([$first, $second] as $page) {
            $view = $page['subscribers'][0];
            self::assertNull($view['closed_at']);
            self::assertSame($view['observed_at'] <= $page['scope']['queried_at'] && $view['expires_at'] > $page['scope']['queried_at'] ? 'recently_observed' : 'stale_uncertain', $view['state']);
        }
        $withResources = array_values(array_filter($views, static fn ($view) => isset($view['requested']['resourceSubscriptions'])))[0];
        self::assertSame(['file:///allowed', 'file:///hidden'], $withResources['requested']['resourceSubscriptions']);
        self::assertSame(['file:///allowed'], $withResources['accepted']['resourceSubscriptions']);
        self::assertTrue($withResources['requested']['promptsListChanged']); self::assertArrayNotHasKey('promptsListChanged', $withResources['accepted']);
        self::assertSame(0, $revoked['subscriptions']); self::assertNull($revoked['latest_observed_at']); self::assertSame(0, $notAuthority['total']);
        self::assertStringNotContainsString('CONCEALED', json_encode($inspection)); self::assertStringNotContainsString('owner', json_encode($inspection));
        $after = $this->connection->fetchAllAssociative($this->sql('SELECT * FROM fight_mcp_subscriptions ORDER BY registration_id'));
        // Heartbeats may advance concurrently; reads must not manufacture closure or change opening/filter identity.
        foreach ($after as $index => $row) { self::assertSame($before[$index]['context'], $row['context']); self::assertSame($before[$index]['opened_at'], $row['opened_at']); self::assertSame(0, (int) $row['closed_at']); }
        stream_socket_shutdown($left, STREAM_SHUT_RDWR); fclose($left);
        $deadline = microtime(true) + 4;
        do { $closed = (int) $this->connection->fetchOne($this->sql('SELECT COUNT(*) FROM fight_mcp_subscriptions WHERE closed_at > 0')); if ($closed > 0) { break; } usleep(10000); } while (microtime(true) < $deadline);
        self::assertSame(1, $closed);
        self::assertSame($withResources['registration_id'], $this->connection->fetchOne($this->sql('SELECT registration_id FROM fight_mcp_subscriptions WHERE closed_at > 0')));
        $lifecycle = $this->inspectSubscribers([$base + ['query' => 'summary'], $base + ['query' => 'page', 'per_page' => 16]]);
        self::assertSame(2, $lifecycle['results'][0]['subscriptions']); self::assertSame(1, $lifecycle['results'][0]['subscriber_ids']);
        $this->assertSubscriberStates($lifecycle['results'][0], 1, 1);
        $lifecyclePage = $lifecycle['results'][1];
        self::assertSame(2, $lifecyclePage['total']); self::assertCount(2, $lifecyclePage['subscribers']);
        foreach ($lifecyclePage['subscribers'] as $view) {
            if ($view['registration_id'] === $withResources['registration_id']) {
                self::assertSame('disconnected', $view['state']); self::assertSame($view['observed_at'], $view['closed_at']);
                self::assertLessThanOrEqual($lifecyclePage['scope']['queried_at'], $view['closed_at']);
            } else {
                self::assertNull($view['closed_at']);
                self::assertSame($view['observed_at'] <= $lifecyclePage['scope']['queried_at'] && $view['expires_at'] > $lifecyclePage['scope']['queried_at'] ? 'recently_observed' : 'stale_uncertain', $view['state']);
            }
        }
        $allowedId = $first['subscribers'][0]['registration_id'];
        $restricted = $this->inspectSubscribers([$base + ['query' => 'summary', 'granted_registrations' => [$allowedId]]]);
        self::assertSame(1, $restricted['results'][0]['subscriptions']);
        stream_socket_shutdown($right, STREAM_SHUT_RDWR); fclose($right); stream_socket_shutdown($hidden, STREAM_SHUT_RDWR); fclose($hidden);
        $this->evidence['operator_before'] = $inspection; $this->evidence['operator_after_disconnect'] = $lifecycle; $this->evidence['restricted'] = $restricted;
        $emptySocket = $this->open($this->server('scope'), []); $this->nextFrame($emptySocket);
        $emptyMap = $this->inspectSubscribers([$base + ['query' => 'page', 'per_page' => 16]]);
        // Same-second openings sort by random registration ID, not by insertion order.
        $emptyViews = array_values(array_filter($emptyMap['results'][0]['subscribers'], static fn ($view) => $view['requested'] === []));
        self::assertCount(1, $emptyViews); self::assertSame([], $emptyViews[0]['accepted']);
        $this->evidence['empty_maps'] = $emptyMap;
        stream_socket_shutdown($emptySocket, STREAM_SHUT_RDWR); fclose($emptySocket);
        $this->connection->executeStatement($this->sql('UPDATE fight_mcp_subscription_state SET version = 2'));
        $unavailable = $this->inspectSubscribers([$base + ['query' => 'summary'], $base + ['query' => 'page']]);
        foreach ($unavailable['results'] as $result) { self::assertSame('Subscriber inspection unavailable.', $result['message']); self::assertArrayNotHasKey('subscriptions', $result); }
        $this->evidence['unavailable'] = $unavailable;
    }

    #[DataProvider('promptDatabase')]
    public function test_that_actual_prompt_serving_and_live_notifications_have_independent_current_authority_and_retained_recovery(string $backend, bool $configured): void
    {
        $this->setupDatabase($backend, $configured);
        $leftServer = $this->server('scope'); $rightServer = $this->server('scope-2'); $retrievalServer = $this->server('scope');
        $enabled = 'psr&prompts=1&servePrompts=1&lifetime=4';
        $ordinary = $this->rpc($retrievalServer, 'prompts/list', [], 'servePrompts=1');
        self::assertSame(['review'], array_column($ordinary['result']['prompts'], 'name'));
        $get = $this->rpc($retrievalServer, 'prompts/get', ['name' => 'review', 'arguments' => ['note' => 'PRIVATE ARGUMENT']], 'servePrompts=1');
        self::assertSame('Safe review', $get['result']['messages'][0]['content']['text']);
        $discovery = $this->rpc($retrievalServer, 'server/discover', [], 'servePrompts=1&prompts=1');
        self::assertTrue($discovery['result']['capabilities']['prompts']['listChanged']);
        $disabled = $this->rpc($retrievalServer, 'server/discover', [], 'servePrompts=1');
        self::assertFalse($disabled['result']['capabilities']['prompts']['listChanged']);
        $absent = $this->rpc($retrievalServer, 'server/discover', []);
        self::assertArrayNotHasKey('prompts', $absent['result']['capabilities']);
        $left = $this->open($leftServer, ['promptsListChanged' => true, 'toolsListChanged' => true, 'resourcesListChanged' => true], $enabled, '7');
        $right = $this->open($rightServer, ['promptsListChanged' => true], $enabled);
        $ackLeft = $this->nextFrame($left); $ackRight = $this->nextFrame($right);
        self::assertSame(['promptsListChanged' => true, 'toolsListChanged' => true, 'resourcesListChanged' => true], $ackLeft['params']['notifications']);
        self::assertSame(['promptsListChanged' => true], $ackRight['params']['notifications']);
        $this->worker(['operation' => 'record', 'notices' => [
            ['id' => 'hidden-prompt', 'type' => 'mcp.prompts.list_changed', 'metadata' => ['app/concealed' => true, 'app/private' => 'PRIVATE DEFINITION']],
            ['id' => 'prompt-a', 'type' => 'mcp.prompts.list_changed', 'metadata' => ['app/private' => 'PRIVATE BODY ARGUMENT']],
            ['id' => 'tool-a', 'type' => 'mcp.tools.list_changed'],
            ['id' => 'resource-a', 'type' => 'mcp.resources.list_changed'],
            ['id' => 'prompt-b', 'scope' => 'scope-2', 'type' => 'mcp.prompts.list_changed']
        ]]);
        $updates = [$this->nextFrame($left), $this->nextFrame($left), $this->nextFrame($left), $this->nextFrame($right)];
        self::assertSame(['notifications/prompts/list_changed', 'notifications/tools/list_changed', 'notifications/resources/list_changed', 'notifications/prompts/list_changed'], array_column($updates, 'method'));
        foreach (array_slice($updates, 0, 3) as $update) { self::assertSame('7', $update['params']['_meta']['io.modelcontextprotocol/subscriptionId']); }
        self::assertSame(7, $updates[3]['params']['_meta']['io.modelcontextprotocol/subscriptionId']);
        foreach ([$updates[0], $updates[3]] as $update) { self::assertSame(['_meta'], array_keys($update['params'])); }
        touch($this->directory.'/hide-prompts-scope');
        self::assertSame([], $this->rpc($retrievalServer, 'prompts/list', [], 'servePrompts=1')['result']['prompts']);
        self::assertSame(-32602, $this->rpc($retrievalServer, 'prompts/get', ['name' => 'review'], 'servePrompts=1')['error']['code']);
        touch($this->directory.'/deny-prompt-signals-scope');
        $this->worker(['operation' => 'record', 'notices' => [['id' => 'revoked-prompt', 'type' => 'mcp.prompts.list_changed']]]);
        $tailLeft = $this->drain($left); $tailRight = $this->drain($right);
        self::assertCount(1, $tailLeft); self::assertCount(1, $tailRight); self::assertSame('complete', $tailLeft[0]['result']['resultType']);
        $runtime = json_decode(file_get_contents($this->directory.'/closed-scope.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([], $runtime['prompt_calls']); self::assertSame([], $runtime['hidden_prompt_calls']); self::assertSame(1, $runtime['prompt_metadata_calls']);
        self::assertSame([], $runtime['diagnostics']);
        $rows = $this->connection->fetchAllAssociative($this->sql('SELECT context FROM fight_mcp_subscriptions'));
        self::assertCount(2, $rows);
        foreach ($rows as $row) { $context = json_decode($row['context'], true, flags: JSON_THROW_ON_ERROR); self::assertTrue($context['requested']['promptsListChanged']); self::assertTrue($context['accepted']['promptsListChanged']); }
        // Generic inspection uses the existing routed Queries, with no Prompt-specific presentation path.
        $inspection = $this->inspectSubscribers([['query' => 'page', 'scopes' => ['scope'], 'granted_scopes' => ['scope']]]);
        self::assertTrue($inspection['results'][0]['subscribers'][0]['accepted']['promptsListChanged']);
        unlink($this->directory.'/deny-prompt-signals-scope'); unlink($this->directory.'/hide-prompts-scope');
        $failed = $this->open($leftServer, ['promptsListChanged' => true], $enabled);
        $this->nextFrame($failed); touch($this->directory.'/source-failure');
        $this->worker(['operation' => 'record', 'notices' => [['id' => 'retained-prompt', 'type' => 'mcp.prompts.list_changed']]]);
        self::assertSame([], $this->drain($failed)); unlink($this->directory.'/source-failure');
        $recovered = (new NoticeRecoveryFixture($this->connection, tables: $this->tables->notice))->call(['scopes' => ['scope']])['body']['result']['structuredContent'];
        self::assertContains('retained-prompt', array_column($recovered['notices'], 'id')); self::assertSame('complete', $recovered['status']);
        // Requested but disabled, absent and enabled-but-unrequested remain distinct truthful compositions.
        foreach (['psr&servePrompts=1', 'psr', $enabled] as $composition) {
            $filter = $composition === $enabled ? ['toolsListChanged' => true] : ['promptsListChanged' => true];
            $socket = $this->open($leftServer, $filter, $composition);
            $ack = $this->nextFrame($socket); self::assertArrayNotHasKey('promptsListChanged', $ack['params']['notifications']);
            stream_socket_shutdown($socket, STREAM_SHUT_RDWR); fclose($socket);
            usleep(100000);
        }
        $this->evidence['prompt_wire'] = compact('ackLeft', 'ackRight', 'updates', 'tailLeft', 'tailRight');
        self::assertStringNotContainsString('PRIVATE', json_encode($this->evidence['prompt_wire']));
        $this->evidence['prompt_serving'] = compact('ordinary', 'get', 'discovery', 'disabled', 'absent');
        $this->evidence['prompt_runtime'] = $runtime; $this->evidence['prompt_recovery'] = $recovered; $this->evidence['prompt_tracking'] = $inspection;
    }

    #[DataProvider('operatorQueryDatabase')]
    public function test_that_abrupt_death_becomes_stale_and_cross_process_owner_updates_cannot_revive_closed_or_expired_rows(string $backend, bool $configured): void
    {
        $this->setupDatabase($backend, $configured); $server = $this->server('scope');
        $socket = $this->open($server, ['toolsListChanged' => true], 'psr&abrupt=1');
        self::assertSame('notifications/subscriptions/acknowledged', $this->nextFrame($socket)['method']);
        self::assertSame([], $this->drain($socket));
        $row = $this->connection->fetchAssociative($this->sql('SELECT * FROM fight_mcp_subscriptions'));
        self::assertSame(0, (int) $row['closed_at']);
        $this->worker(['operation' => 'close', 'arguments' => [$row['registration_id'], str_repeat('f', 32), time()]]);
        self::assertSame(0, (int) $this->connection->fetchOne($this->sql('SELECT closed_at FROM fight_mcp_subscriptions')));
        $deadline = microtime(true) + 7;
        while (time() < (int) $row['expires_at'] && microtime(true) < $deadline) { usleep(50000); }
        self::assertLessThanOrEqual(time(), (int) $row['expires_at']);
        $exit = $this->worker(['operation' => 'heartbeat', 'arguments' => [$row['registration_id'], $row['owner'], time(), time() + 5]], false);
        self::assertNotSame(0, $exit);
        self::assertSame($row['expires_at'], $this->connection->fetchOne($this->sql('SELECT expires_at FROM fight_mcp_subscriptions')));
        $this->evidence['abandoned'] = $row;
        $operation = ['query' => 'summary', 'scopes' => ['scope'], 'granted_scopes' => ['scope']];
        $unchanged = $this->connection->fetchAssociative($this->sql('SELECT * FROM fight_mcp_subscriptions'));
        $stale = $this->inspectSubscribers([$operation]);
        self::assertSame(1, $stale['results'][0]['states']['stale_uncertain']);
        self::assertSame(0, $stale['results'][0]['states']['disconnected']);
        self::assertSame($unchanged, $this->connection->fetchAssociative($this->sql('SELECT * FROM fight_mcp_subscriptions')), 'Inspection neither renews nor cleans an abandoned row');
        $cleanedRows = (new DbalSubscriptionStore($this->connection, tables: $this->tables->subscription))->cleanup(time(), 1);
        $this->evidence['expired_cleanup_count'] = $cleanedRows;
        self::assertSame(1, $cleanedRows);
        self::assertSame(0, (int) $this->connection->fetchOne($this->sql('SELECT COUNT(*) FROM fight_mcp_subscriptions')));
        $cleaned = $this->inspectSubscribers([$operation]); self::assertSame(0, $cleaned['results'][0]['subscriptions']); self::assertNull($cleaned['results'][0]['latest_observed_at']);
        $this->evidence['operator_stale'] = $stale; $this->evidence['operator_cleaned'] = $cleaned;
    }

    #[DataProvider('isolatedStreamDatabase')]
    public function test_that_concurrent_removal_and_over_batch_backlog_end_honestly_and_new_listen_is_not_replay(string $backend, bool $configured): void
    {
        $this->setupDatabase($backend, $configured); $server = $this->server('scope');
        foreach (['removal', 'overload'] as $mode) {
            $socket = $this->open($server, ['toolsListChanged' => true]);
            self::assertSame('notifications/subscriptions/acknowledged', $this->nextFrame($socket)['method']);
            touch($this->directory.'/pause-source');
            $deadline = microtime(true) + 1;
            while (!file_exists($this->directory.'/source-paused') && microtime(true) < $deadline) { usleep(1000); clearstatcache(); }
            self::assertFileExists($this->directory.'/source-paused');
            $notices = [];
            for ($i = 0; $i < ($mode === 'removal' ? 1 : 33); ++$i) { $notices[] = ['id' => $mode.$i, 'type' => 'mcp.tools.list_changed']; }
            $this->worker(['operation' => 'record', 'notices' => $notices]);
            if ($mode === 'removal') {
                $position = (int) $this->connection->fetchOne($this->sql('SELECT position FROM fight_notices WHERE notice_id = ?'), ['removal0']);
                $remover = new NoticeRemovalFixture($this->connection, $this->tables->notice);
                $remover->remove($remover->selection([NoticeRemovalFixture::target($position, 'removal0')]));
            }
            unlink($this->directory.'/pause-source'); unlink($this->directory.'/source-paused');
            self::assertSame([], $this->drain($socket), 'No healthy completion or truncated live success after '.$mode);
        }
        $poll = new NoticeRecoveryFixture($this->connection, tables: $this->tables->notice);
        $first = $poll->call(['scopes' => ['scope']])['body']['result']['structuredContent'];
        self::assertCount(32, $first['notices']); self::assertSame('incomplete', $first['status']);
        $second = $poll->call(['scopes' => ['scope'], 'continuation' => $first['continuation']])['body']['result']['structuredContent'];
        self::assertCount(1, $second['notices']); self::assertSame('incomplete', $second['status'], 'Earlier history loss remains qualified');
        $socket = $this->open($server, ['toolsListChanged' => true]);
        self::assertSame('notifications/subscriptions/acknowledged', $this->nextFrame($socket)['method']);
        $tail = $this->drain($socket); self::assertCount(1, $tail); self::assertSame('complete', $tail[0]['result']['resultType']);
        $this->evidence['recovery_after_loss_and_overload'] = [$first, $second];
    }

    #[DataProvider('contentionCases')]
    public function test_that_real_capacity_lock_waits_preserve_freshness_and_retained_recovery(string $backend, string $mode, string $transport, int $bootstrapDelayMicroseconds, bool $configured): void
    {
        [$result, $wire] = $this->contention($backend, $mode, $transport, $bootstrapDelayMicroseconds, $configured);
        $expiry = (int) $result['original']['expires_at'];
        $capacityLock = $result['capacity_locks'][0];
        self::assertSame(0, $result['worker_exit'], $result['worker_error']);
        self::assertSame("worker-ready\n", $result['worker_output']);
        self::assertFalse($result['transaction_active']);
        self::assertSame(1, $result['retained']);
        self::assertSame(['status' => 'complete', 'ids' => ['retained']], $result['recovery']);
        preg_match_all('/^data: (.+)$/m', $wire, $matches);
        $frames = array_map(static fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR), $matches[1]);
        self::assertSame('notifications/subscriptions/acknowledged', $frames[0]['method']);
        foreach ($frames as $frame) { self::assertSame('7', $frame['params']['_meta']['io.modelcontextprotocol/subscriptionId']); }
        self::assertSame($result['original'], $result['locked']['row'], 'The independent lock holder sees the exact unrenewed open row');
        self::assertLessThanOrEqual($result['registration_started_at'], $result['worker_ready_at'], 'The independent worker and its real driver are ready before this registration starts');
        self::assertLessThan($result['started'], $result['registration_started_at']);
        $firstTrackingCall = $result['calls'][0];
        self::assertGreaterThanOrEqual($result['started'], $firstTrackingCall['transaction_entered_at']);
        self::assertLessThanOrEqual($firstTrackingCall['lock_ready_at'], $firstTrackingCall['transaction_entered_at']);
        self::assertLessThan($result['returned'], $firstTrackingCall['lock_ready_at']);
        self::assertLessThanOrEqual($result['locked']['at'], $firstTrackingCall['transaction_entered_at'], 'The recorded store entry precedes the independent locked sample, not a later Query transaction');
        self::assertLessThanOrEqual($firstTrackingCall['transaction_entered_at'], $firstTrackingCall['entered_at']);
        self::assertSame($firstTrackingCall['operation'], $capacityLock['operation']);
        self::assertLessThanOrEqual($capacityLock['entered_at'], $result['worker_lock']['acquired_at']);
        if ($mode === 'pre-renewal-expired') {
            self::assertSame('close', $firstTrackingCall['operation'], 'Execution rejects expiry before invoking any heartbeat');
            self::assertCount(1, $result['calls']);
            self::assertGreaterThanOrEqual((int) $result['original']['expires_at'], $result['started']);
            self::assertGreaterThanOrEqual((int) $result['original']['expires_at'], $firstTrackingCall['now']);
            self::assertSame('returned', $firstTrackingCall['result']);
            self::assertGreaterThanOrEqual($expiry, $firstTrackingCall['entered_at']);
            self::assertSame(['close'], array_column($result['capacity_locks'], 'operation'));
            self::assertGreaterThanOrEqual($expiry, $capacityLock['acquired_at']);
        } else {
            self::assertSame('heartbeat', $firstTrackingCall['operation']);
            self::assertLessThan((int) $result['original']['expires_at'], $firstTrackingCall['transaction_entered_at'], 'Actual DBAL heartbeat entered while the original lease was fresh');
            self::assertLessThan((int) $result['original']['expires_at'], $firstTrackingCall['lock_ready_at'], 'The independent worker holds the lock before original expiry');
            self::assertLessThan($expiry, $firstTrackingCall['entered_at']);
            self::assertLessThan($expiry, $firstTrackingCall['now']);
            self::assertLessThan($expiry, $capacityLock['entered_at'], 'Real serialized lock request precedes old expiry');
            self::assertSame($firstTrackingCall['now'] + 5, $firstTrackingCall['expires']);
        }
        if ($mode === 'timeout') {
            self::assertGreaterThan($result['started'] + 0.9, $result['returned']);
            self::assertLessThan($result['locked']['at'], $result['returned'], 'SQL timeout returns before the independent lock holder releases');
        } else { self::assertGreaterThan($result['started'] + 2, $result['returned'], 'The independent process delayed the identified tracking operation'); }
        if ($mode === 'fast') {
            self::assertSame('returned', $firstTrackingCall['result']);
            self::assertLessThan((int) $result['original']['expires_at'], $result['locked']['at']);
            self::assertLessThan($expiry, $result['worker_release']['released_at'], 'Actual commit must release before old expiry');
            self::assertLessThan($expiry, $capacityLock['acquired_at']);
            self::assertGreaterThanOrEqual($result['locked']['at'], $capacityLock['acquired_at']);
            self::assertSame(['notifications/subscriptions/acknowledged', 'notifications/tools/list_changed'], array_column($frames, 'method'));
        } else {
            self::assertGreaterThanOrEqual((int) $result['original']['expires_at'], $result['locked']['at']);
            if ($mode === 'timeout') {
                self::assertArrayNotHasKey('acquired_at', $capacityLock);
                self::assertArrayHasKey('failure', $capacityLock);
            } else {
                self::assertGreaterThanOrEqual($expiry, $capacityLock['acquired_at'], 'Tracking acquires only after old expiry');
                self::assertGreaterThanOrEqual($result['locked']['at'], $capacityLock['acquired_at']);
            }
            if ($mode === 'expired' || $mode === 'timeout') { self::assertLessThan($firstTrackingCall['expires'], $result['returned'], 'The actual proposed lease remains future'); }
            if ($mode === 'overlong') { self::assertGreaterThanOrEqual($firstTrackingCall['expires'], $result['returned'], 'The actual proposed lease also elapsed'); }
            self::assertCount(1, $frames, 'No new change or completion after the acknowledgment');
            self::assertStringNotContainsString('resultType', $wire);
            self::assertStringNotContainsString('keepalive', $wire);
            if ($mode === 'pre-renewal-expired') {
                $expectedClosedRow = array_replace($result['original'], ['observed_at' => $firstTrackingCall['now'], 'closed_at' => $firstTrackingCall['now']]);
                self::assertSame($expectedClosedRow, $result['row'], 'Only the exact supplied final closure timestamp changes; expiry and identity never move');
                self::assertGreaterThan((int) $result['original']['observed_at'], (int) $result['row']['observed_at']);
                self::assertSame((int) $result['row']['observed_at'], (int) $result['row']['closed_at']);
                self::assertSame([RuntimeException::class], $result['diagnostics']);
            } else {
                self::assertSame($result['original'], $result['row'], 'Failed renewal leaves the entire original open row unchanged');
                self::assertCount(2, $result['calls']);
                self::assertSame('close', $result['calls'][1]['operation']);
                self::assertSame(LogicException::class, $result['calls'][1]['result'], 'A failed store cannot subsequently close or revive the row');
                self::assertSame([$firstTrackingCall['result'], LogicException::class], $result['diagnostics']);
                if ($mode !== 'timeout') { self::assertSame(RuntimeException::class, $firstTrackingCall['result']); }
            }
            self::assertSame((int) $result['original']['expires_at'], (int) $result['row']['expires_at'], 'No revival before suppressing output');
            self::assertSame($result['position_before'], $result['position_after']);
            self::assertTrue($result['eof']);
            self::assertNotEmpty($result['diagnostics']);
        }
    }

    public static function contentionCases(): iterable
    {
        // Keep distinct wire outcomes and both exact witnesses for the SQLite freshness regression.
        yield 'sqlite-expired-body-default' => ['sqlite', 'expired', 'body', 0, false];
        yield 'sqlite-expired-body-configured' => ['sqlite', 'expired', 'body', 0, true];
        yield 'sqlite-pre-renewal-expired-body-default' => ['sqlite', 'pre-renewal-expired', 'body', 0, false];
        yield 'mysql-overlong-body-configured' => ['mysql', 'overlong', 'body', 0, true];
        yield 'mysql-timeout-emitter-default' => ['mysql', 'timeout', 'emitter', 0, false];
        yield 'postgresql-fast-emitter-delayed-bootstrap-configured' => ['postgresql', 'fast', 'emitter', 1100000, true];
    }

    public static function isolatedStreamDatabase(): iterable
    {
        yield 'sqlite-configured' => ['sqlite', true];
    }

    public static function operatorQueryDatabase(): iterable
    {
        yield 'mysql-configured' => ['mysql', true];
    }

    public static function promptDatabase(): iterable
    {
        yield 'postgresql-default' => ['postgresql', false];
    }

    protected function tearDown(): void
    {
        $failure = null;
        foreach ($this->processes as $process) {
            try {
                $pid = $process->getPid(); $process->stop(1);
                $this->evidence['servers'][] = ['pid' => $pid, 'command' => $process->getCommandLine(), 'output' => $process->getErrorOutput(), 'exit' => $process->getExitCode()];
            } catch (Throwable $error) { $this->evidence['stop_failures'][] = $error->getMessage(); $failure ??= $error; }
        }
        $this->processes = [];
        if (isset($this->connection)) {
            try {
                while ($this->connection->isTransactionActive()) { $this->connection->rollBack(); }
                if ($this->defaultSnapshot !== []) {
                    $this->evidence['defaults_after'] = $this->snapshotDefaults();
                    self::assertSame($this->defaultSnapshot, $this->evidence['defaults_after'], 'Configured journeys must not read or mutate coexisting incompatible default storage');
                }
            } catch (Throwable $error) {
                // Noninterference failures take precedence over later cleanup failures.
                $failure = $error; $this->evidence['noninterference_failure'] = $error->getMessage();
            }
            try { $this->dropOwnedTables('teardown'); }
            catch (Throwable $error) { $this->evidence['cleanup_failures'][] = $error->getMessage(); $failure ??= $error; }
            try { $this->connection->close(); }
            catch (Throwable $error) { $this->evidence['cleanup_failures'][] = $error->getMessage(); $failure ??= $error; }
        }
        if (isset($this->directory)) {
            try {
                foreach (glob($this->directory.'/closed-*.json') as $file) { $this->evidence['native'][] = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR); }
                // Native exec does not forward arbitrary host environment variables; retain captures on the bind mount.
                $destination = getenv('FIGHT_MCP_SUBSCRIPTION_EVIDENCE_DIR');
                if ($destination === false) { $destination = dirname(__DIR__, 2).'/var/reports/subscriptions'; }
                if (!is_dir($destination) && !mkdir($destination, 0700, true) && !is_dir($destination)) { throw new RuntimeException('Cannot create private subscription evidence directory'); }
                file_put_contents($destination.'/'.str_replace([' ', '"', '/'], '-', $this->nameWithDataSet()).'-'.bin2hex(random_bytes(4)).'.json', json_encode($this->evidence, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            } catch (Throwable $error) { $failure ??= $error; }
            try {
                foreach (glob($this->directory.'/*') as $file) { if (is_file($file)) { unlink($file); } }
                rmdir($this->directory);
            } catch (Throwable $error) { $failure ??= $error; }
        }
        $this->evidence = []; $this->defaultSnapshot = [];
        parent::tearDown();
        if ($failure !== null) { throw $failure; }
    }

    private function setupDatabase(string $backend, bool $configured): void
    {
        $this->tables = $configured ? LifecycleTables::configured() : new LifecycleTables();
        $this->evidence['tables'] = array_map(static fn ($table) => $table->name(), $this->tables->names());
        $this->evidence['configured'] = $configured;
        $this->directory = sys_get_temp_dir().'/fight-mcp-subscription-'.bin2hex(random_bytes(8)); self::assertTrue(mkdir($this->directory, 0700));
        if ($backend === 'sqlite') { $params = ['driver' => 'pdo_sqlite', 'path' => $this->directory.'/db.sqlite']; }
        else { $dsn = getenv($backend === 'mysql' ? 'FIGHT_COMMON_MYSQL_DSN' : 'FIGHT_COMMON_POSTGRESQL_DSN'); self::assertIsString($dsn, 'Actual disposable database required'); $params = new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql'])->parse($dsn); }
        file_put_contents($this->directory.'/connection.json', json_encode($params, JSON_THROW_ON_ERROR));
        file_put_contents($this->directory.'/tables.json', json_encode($this->tables->configuration, JSON_THROW_ON_ERROR));
        $this->connection = DriverManager::getConnection($params);
        if ($backend === 'sqlite') { $this->connection->executeStatement($this->sql('PRAGMA busy_timeout = 3000')); }
        // These DSNs are package-owned disposable fixtures; prior focused suites may leave their namespace behind.
        $this->dropOwnedTables('startup');
        (new DbalNoticeSchema($this->tables->notice))->install($this->connection);
        (new DbalSubscriptionSchema($this->tables->subscription))->install($this->connection);
        if ($configured) { $this->seedDefaults(); }
        $this->evidence['backend'] = $backend;
    }

    private function sql(string $sql): string
    {
        return $this->tables->sql($this->connection, $sql);
    }

    private function ownedTables(): array
    {
        $owned = [];
        // This journey owns Notice and subscription storage only; Task-live owns the combined eight-table schema.
        foreach ([$this->tables, new LifecycleTables()] as $selection) {
            foreach (array_reverse(array_slice($selection->names(), 2)) as $table) { $owned[$table->name()] = $table; }
        }
        return $owned;
    }

    private function dropOwnedTables(string $phase): void
    {
        $existing = array_map(static fn ($name) => trim($name, '`"'), $this->connection->createSchemaManager()->listTableNames());
        foreach ($this->ownedTables() as $name => $table) {
            if (!in_array($name, $existing, true)) { continue; }
            $quoted = $table->quoted($this->connection->getDatabasePlatform());
            $this->evidence['cleanup'][$phase][$name] = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM '.$quoted);
            $this->connection->executeStatement('DROP TABLE '.$quoted);
        }
    }

    private function seedDefaults(): void
    {
        $defaults = new LifecycleTables();
        (new DbalNoticeSchema($defaults->notice))->install($this->connection);
        (new DbalSubscriptionSchema($defaults->subscription))->install($this->connection);
        (new NoticeFixture($this->connection, $defaults->notice))->record(['id' => 'default-sentinel', 'type' => 'mcp.tools.list_changed']);
        $now = time();
        (new DbalSubscriptionStore($this->connection, tables: $defaults->subscription))->open(str_repeat('e', 32), str_repeat('f', 32), [
            'subscriber' => 'default-sentinel', 'selection' => ['scopes' => ['scope'], 'filters' => []], 'requested' => ['toolsListChanged' => true], 'accepted' => ['toolsListChanged' => true]
        ], $now, $now + 5);
        // Poison both fallback state versions after valid seeding: accidental default reads must fail, not look healthy.
        foreach ([$defaults->notice->stateTable(), $defaults->subscription->stateTable()] as $table) {
            $this->connection->executeStatement('UPDATE '.$table->quoted($this->connection->getDatabasePlatform()).' SET version = 77');
        }
        $this->defaultSnapshot = $this->snapshotDefaults();
        $this->evidence['defaults_before'] = $this->defaultSnapshot;
    }

    private function snapshotDefaults(): array
    {
        $snapshot = [];
        foreach (array_slice((new LifecycleTables())->names(), 2) as $table) {
            $rows = $this->connection->fetchAllAssociative('SELECT * FROM '.$table->quoted($this->connection->getDatabasePlatform()));
            sort($rows);
            $snapshot[$table->name()] = $rows;
        }
        return $snapshot;
    }

    private function contention(string $backend, string $mode, string $transport, int $bootstrapDelayMicroseconds, bool $configured): array
    {
        $this->setupDatabase($backend, $configured);
        $process = new Process([PHP_BINARY, '-d', 'output_buffering=0', '-d', 'zlib.output_compression=0', 'tests/Fixture/Mcp/subscription-contention.php', $this->directory, $mode, $transport, (string) $bootstrapDelayMicroseconds], dirname(__DIR__, 2));
        $this->processes[] = $process;
        $process->start(); $pid = $process->getPid(); $processExit = $process->wait();
        $result = $processExit === 0 ? json_decode(file_get_contents($this->directory.'/contention-result.json'), true, flags: JSON_THROW_ON_ERROR) : [];
        $wire = $process->getOutput();
        $this->evidence['contention_process'] = ['pid' => $pid, 'exit' => $processExit, 'output' => $wire, 'error' => $process->getErrorOutput()];
        if ($processExit !== 0) { $this->evidence['contention_failure'] = ContentionObservations::read($this->directory.'/contention-failure.json'); }
        $this->evidence['contention'] = compact('mode', 'transport', 'bootstrapDelayMicroseconds', 'wire', 'result');
        self::assertSame(0, $processExit, json_encode([
            'stdout' => $wire, 'stderr' => $process->getErrorOutput(),
            'failure' => $this->evidence['contention_failure'] ?? null,
        ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR));
        self::assertLessThanOrEqual($result['registration_started_at'], $result['worker_prepared']['prepared_at'], 'Worker is ready before opening consumes freshness');
        self::assertGreaterThanOrEqual($bootstrapDelayMicroseconds / 1000000, $result['worker_prepared']['prepared_at'] - $result['worker_prepared']['boot_started']);
        self::assertGreaterThanOrEqual($result['started'], $result['worker_lock']['acquired_at'], 'Actual store entry requests the worker lock after transport resumes');
        return [$result, $wire];
    }

    private function server(string $scope): string
    {
        $reservation = stream_socket_server('tcp://127.0.0.1:0', $errno, $error); self::assertIsResource($reservation, $error);
        $address = stream_socket_get_name($reservation, false); fclose($reservation);
        $process = new Process([PHP_BINARY, '-d', 'output_buffering=0', '-d', 'zlib.output_compression=0', '-d', 'display_errors=0', '-S', $address, 'tests/Fixture/Mcp/subscription-server.php'], dirname(__DIR__, 2), ['MCP_SUBSCRIPTION_DIRECTORY' => $this->directory, 'MCP_SUBSCRIPTION_SCOPE' => $scope]);
        $process->start(); $this->processes[] = $process;
        for ($i = 0; $i < 300; ++$i) { $probe = @stream_socket_client('tcp://'.$address, $errno, $error, 0.05); if (is_resource($probe)) { fclose($probe); return $address; } usleep(10000); }
        self::fail('Server did not start: '.$process->getErrorOutput());
    }

    private function open(string $address, array $filter, string $composition = 'psr', int|string $id = 7)
    {
        $socket = $this->sendOpenRequest($address, $filter, $composition, $id);
        $this->assertOpenHeaders($socket);
        return $socket;
    }

    private function sendOpenRequest(string $address, array $filter, string $composition, int|string $id)
    {
        $socket = stream_socket_client('tcp://'.$address, $errno, $error, 5); self::assertIsResource($socket, $error); stream_set_timeout($socket, 5);
        $request = SubscriptionFixture::request($filter, $id); $body = (string) $request->getBody();
        $wire = "POST /mcp?composition=$composition HTTP/1.1\r\nHost: $address\r\nConnection: close\r\nContent-Length: ".strlen($body)."\r\n";
        foreach ($request->getHeaders() as $name => $values) { foreach ($values as $value) { $wire .= "$name: $value\r\n"; } }
        fwrite($socket, $wire."\r\n".$body);
        return $socket;
    }

    private function assertOpenHeaders($socket): void
    {
        $headers = '';
        while (($line = fgets($socket)) !== false && $line !== "\r\n") { $headers .= $line; }
        $this->evidence['headers'][] = $headers;
        self::assertStringContainsString('200 OK', $headers);
        self::assertStringContainsString('text/event-stream', $headers);
    }

    private function rpc(string $address, string $method, array $params, string $composition = ''): array
    {
        $socket = stream_socket_client('tcp://'.$address, $errno, $error, 5); self::assertIsResource($socket, $error); stream_set_timeout($socket, 5);
        $body = json_encode(['jsonrpc' => '2.0', 'id' => 9, 'method' => $method, 'params' => (object) ($params + ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => (object) []]])], JSON_THROW_ON_ERROR);
        $wire = "POST /mcp?$composition HTTP/1.1\r\nHost: $address\r\nConnection: close\r\nOrigin: https://client.test\r\nContent-Type: application/json\r\nAccept: application/json, text/event-stream\r\nMCP-Protocol-Version: 2026-07-28\r\nMcp-Method: $method\r\nContent-Length: ".strlen($body)."\r\n";
        if (isset($params['name'])) { $wire .= 'Mcp-Name: '.$params['name']."\r\n"; }
        fwrite($socket, $wire."\r\n".$body);
        while (($line = fgets($socket)) !== false && $line !== "\r\n") {}
        $result = stream_get_contents($socket); self::assertFalse(stream_get_meta_data($socket)['timed_out']); fclose($socket);
        return json_decode($result, true, flags: JSON_THROW_ON_ERROR);
    }

    private function nextFrame($socket): array
    {
        while (($line = fgets($socket)) !== false) {
            if (str_starts_with($line, 'data: ')) { $this->evidence['frames'][] = ['time' => microtime(true), 'wire' => $line]; return json_decode(substr($line, 6), true, flags: JSON_THROW_ON_ERROR); }
        }
        self::fail('Stream ended or timed out before expected frame');
    }

    private function drain($socket): array
    {
        $frames = [];
        while (($line = fgets($socket)) !== false) { if (str_starts_with($line, 'data: ')) { $frames[] = json_decode(substr($line, 6), true, flags: JSON_THROW_ON_ERROR); } }
        self::assertFalse(stream_get_meta_data($socket)['timed_out']); fclose($socket);
        return $frames;
    }

    private function assertSubscriberStates(array $summary, int $notDisconnected, int $disconnected): void
    {
        self::assertSame(['recently_observed', 'disconnected', 'stale_uncertain'], array_keys($summary['states']));
        self::assertSame($disconnected, $summary['states']['disconnected']);
        // A later heartbeat can be future evidence relative to this invocation; an open stream is not a liveness promise.
        self::assertSame($notDisconnected, $summary['states']['recently_observed'] + $summary['states']['stale_uncertain']);
        self::assertSame($summary['subscriptions'], array_sum($summary['states']));
    }

    private function inspectSubscribers(array $operations): array
    {
        file_put_contents($this->directory.'/inspection.json', json_encode($operations, JSON_THROW_ON_ERROR));
        $process = new Process([PHP_BINARY, 'tests/Fixture/Mcp/subscriber-inspection-worker.php', $this->directory], dirname(__DIR__, 2));
        $process->start(); $pid = $process->getPid(); $this->processes[] = $process; $exit = $process->wait();
        $this->evidence['inspection_workers'][] = ['pid' => $pid, 'exit' => $exit, 'output' => $process->getOutput(), 'error' => $process->getErrorOutput()];
        self::assertSame(0, $exit, $process->getErrorOutput());
        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function worker(array $operation, bool $success = true): int
    {
        return $this->waitForWorker($this->startWorker($operation), $success);
    }

    private function startWorker(array $operation): Process
    {
        file_put_contents($this->directory.'/operation.json', json_encode($operation, JSON_THROW_ON_ERROR));
        $process = new Process([PHP_BINARY, 'tests/Fixture/Mcp/subscription-worker.php', $this->directory], dirname(__DIR__, 2));
        $this->processes[] = $process;
        $process->start();
        return $process;
    }

    private function waitForWorker(Process $process, bool $success = true): int
    {
        $pid = $process->getPid(); $exit = $process->wait();
        $this->evidence['workers'][] = ['pid' => $pid, 'exit' => $exit, 'output' => $process->getOutput(), 'error' => $process->getErrorOutput()];
        if ($success) { self::assertSame(0, $exit, $process->getErrorOutput()); }
        return $exit;
    }
}
