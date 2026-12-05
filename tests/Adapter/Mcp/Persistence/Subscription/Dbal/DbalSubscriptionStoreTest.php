<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Mcp\Persistence\Subscription\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQL84Platform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Fight\Common\Adapter\Mcp\Persistence\Subscription\Dbal\DbalSubscriptionSchema;
use Fight\Common\Adapter\Mcp\Persistence\Subscription\Dbal\DbalSubscriptionStore;
use Fight\Common\Adapter\Mcp\Persistence\Subscription\Dbal\DbalSubscriptionTables;
use Fight\Test\Common\TestCase\UnitTestCase;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

#[CoversClass(DbalSubscriptionStore::class)]
#[CoversClass(DbalSubscriptionSchema::class)]
final class DbalSubscriptionStoreTest extends UnitTestCase
{
    private const array DEFAULT_SUBSCRIPTION_TABLE_NAMES = ['fight_mcp_subscription_state', 'fight_mcp_subscriptions'];

    private const string ID = '11111111111111111111111111111111';
    private const string OWNER = '22222222222222222222222222222222';

    public function test_that_real_owned_registration_freshness_closure_and_cleanup_never_resurrect_or_touch_other_owners(): void
    {
        $db = $this->database(); $subscriptionStore = new DbalSubscriptionStore($db);
        $subscriptionStore->open(self::ID, self::OWNER, self::context(), 100, 105);
        $subscriptionStore->heartbeat(self::ID, self::OWNER, 101, 106);
        $subscriptionStore->heartbeat(self::ID, self::OWNER, 101, 106);
        $subscriptionStore->close(self::ID, str_repeat('3', 32), 102);
        self::assertSame(0, (int) $db->fetchOne('SELECT closed_at FROM fight_mcp_subscriptions'));
        $subscriptionStore->close(self::ID, self::OWNER, 102);
        $subscriptionStore->close(self::ID, self::OWNER, 103);
        self::assertSame(102, (int) $db->fetchOne('SELECT closed_at FROM fight_mcp_subscriptions'));
        try { $subscriptionStore->heartbeat(self::ID, self::OWNER, 103, 108); self::fail('Closed'); } catch (RuntimeException) { self::assertTrue(true); }
        self::assertSame(1, (new DbalSubscriptionStore($db))->cleanup(103, 1));
        self::assertSame(0, (new DbalSubscriptionStore($db))->cleanup(103, 1));
        $subscriptionStore = new DbalSubscriptionStore($db);
        $subscriptionStore->open(self::ID, self::OWNER, self::context(), 104, 109);
        try { $subscriptionStore->heartbeat(self::ID, self::OWNER, 109, 114); self::fail('Expired'); } catch (RuntimeException) { self::assertTrue(true); }
        self::assertSame(1, (new DbalSubscriptionStore($db))->cleanup(109, 256));
        self::assertFalse($db->isTransactionActive());
    }

    public function test_that_capacity_clock_owner_and_context_bounds_reject_without_unbounded_rows_or_caller_transaction_effects(): void
    {
        $db = $this->database();
        foreach ([0, 257] as $limit) { try { new DbalSubscriptionStore($db, $limit); self::fail('Capacity'); } catch (LogicException) { self::assertTrue(true); } }
        foreach ([['id' => 'bad'], ['owner' => 'BAD'], ['now' => 0], ['now' => 2147483648], ['expires' => 100], ['expires' => 106], ['now' => 2147483646, 'expires' => 2147483648]] as $change) {
            $args = array_replace(['id' => self::ID, 'owner' => self::OWNER, 'context' => self::context(), 'now' => 100, 'expires' => 105], $change);
            try { (new DbalSubscriptionStore($db))->open(...$args); self::fail('Bounds'); } catch (LogicException) { self::assertTrue(true); }
        }
        foreach ([[0, 1], [2147483648, 1], [100, 0], [100, 257]] as $args) { try { (new DbalSubscriptionStore($db))->cleanup(...$args); self::fail('Cleanup'); } catch (LogicException) { self::assertTrue(true); } }
        try { (new DbalSubscriptionStore($db))->open(self::ID, self::OWNER, array_replace(self::context(), ['requested' => ['huge' => str_repeat('x', 65536)]]), 100, 105); self::fail('Context'); } catch (RuntimeException) { self::assertTrue(true); }
        $subscriptionStore = new DbalSubscriptionStore($db, 1); $subscriptionStore->open(self::ID, self::OWNER, self::context(), 100, 105);
        try { $subscriptionStore->open(str_repeat('3', 32), self::OWNER, self::context(), 100, 105); self::fail('Capacity'); } catch (RuntimeException) { self::assertTrue(true); }
        try { $subscriptionStore->cleanup(100, 1); self::fail('Failed store'); } catch (LogicException) { self::assertTrue(true); }
        $db->beginTransaction();
        try { (new DbalSubscriptionStore($db))->cleanup(100, 1); self::fail('Caller transaction'); } catch (LogicException) { self::assertTrue($db->isTransactionActive()); }
        $db->rollBack(); self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM fight_mcp_subscriptions'));
        $db->executeStatement('UPDATE fight_mcp_subscription_state SET version = 2');
        try { (new DbalSubscriptionStore($db))->cleanup(100, 1); self::fail('Version'); } catch (RuntimeException) { self::assertTrue(true); }
    }

    public function test_that_total_capacity_is_bounded_even_when_abandoned_rows_are_no_longer_fresh(): void
    {
        $db = $this->database(); $subscriptionStore = new DbalSubscriptionStore($db);
        $db->beginTransaction();
        for ($i = 0; $i < 4096; ++$i) { $db->insert('fight_mcp_subscriptions', ['registration_id' => str_pad(dechex($i), 32, '0', STR_PAD_LEFT), 'owner' => self::OWNER, 'context' => '{}', 'opened_at' => 1, 'observed_at' => 1, 'expires_at' => 2, 'closed_at' => 0]); }
        $db->commit();
        try { $subscriptionStore->open(self::ID, self::OWNER, self::context(), 100, 105); self::fail('Total capacity'); } catch (RuntimeException) { self::assertTrue(true); }
        self::assertSame(256, (new DbalSubscriptionStore($db))->cleanup(100, 256));
        (new DbalSubscriptionStore($db))->open(self::ID, self::OWNER, self::context(), 100, 105);
        self::assertSame(3841, (int) $db->fetchOne('SELECT COUNT(*) FROM fight_mcp_subscriptions'));
    }

    public function test_that_writes_reject_auto_commit_off_before_beginning_a_transaction(): void
    {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('getDatabasePlatform')->andReturn(new SQLitePlatform());
        $connection->shouldReceive('isTransactionActive')->andReturnFalse();
        $connection->shouldReceive('isAutoCommit')->andReturnFalse();
        $connection->shouldNotReceive('beginTransaction');
        $subscriptionStore = new DbalSubscriptionStore($connection);

        $this->expectException(LogicException::class);
        $subscriptionStore->cleanup(100, 1);
    }

    public function test_that_store_faults_are_terminal_and_noop_mysql_updates_verify_real_ownership(): void
    {
        foreach (['begin', 'commit', 'rollback', 'noop'] as $failure) {
            $db = $this->mock(Connection::class);
            $db->shouldReceive('getDatabasePlatform')->andReturn(new SQLitePlatform());
            $db->shouldReceive('isTransactionActive')->andReturn(false, $failure !== 'begin');
            $db->shouldReceive('isAutoCommit')->andReturnTrue();
            $db->shouldReceive('beginTransaction')->andReturnUsing(static function () use ($failure): void { if ($failure === 'begin') { throw new RuntimeException('begin'); } });
            $db->shouldReceive('executeStatement')->andReturn(0);
            $db->shouldReceive('fetchOne')->andReturn(1, $failure === 'noop' ? self::ID : false);
            $db->shouldReceive('commit')->andReturnUsing(static function () use ($failure): void { if ($failure !== 'noop') { throw new RuntimeException('commit'); } });
            $db->shouldReceive('rollBack')->andReturnUsing(static function () use ($failure): void { if ($failure === 'rollback') { throw new RuntimeException('rollback'); } });
            $subscriptionStore = new DbalSubscriptionStore($db);
            try { $subscriptionStore->heartbeat(self::ID, self::OWNER, 100, 105); self::assertSame('noop', $failure); } catch (RuntimeException) { self::assertNotSame('noop', $failure); }
        }
    }

    public function test_that_sqlite_cleanup_failure_preserves_the_commit_failure_and_keeps_the_store_terminal(): void
    {
        $commitFailure = new RuntimeException('Commit failed');
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('getDatabasePlatform')->andReturn(new SQLitePlatform());
        $connection->shouldReceive('isTransactionActive')->twice()->andReturnFalse();
        $connection->shouldReceive('isAutoCommit')->once()->andReturnTrue();
        $connection->shouldReceive('beginTransaction')->once();
        $connection->shouldReceive('executeStatement')
            ->with('UPDATE "fight_mcp_subscription_state" SET version = version WHERE singleton = 1')->once();
        $connection->shouldReceive('fetchOne')
            ->with('SELECT version FROM "fight_mcp_subscription_state" WHERE singleton = 1')->once()->andReturn(1);
        $connection->shouldReceive('fetchFirstColumn')->once()->andReturn([]);
        $connection->shouldReceive('commit')->once()->andThrow($commitFailure);
        $connection->shouldReceive('executeStatement')->with('ROLLBACK')->once()->andThrow(new RuntimeException('Rollback failed'));
        $store = new DbalSubscriptionStore($connection);

        try {
            $store->cleanup(100, 1);
            self::fail('Expected the original commit failure.');
        } catch (RuntimeException $failure) {
            self::assertSame($commitFailure, $failure);
        }

        $this->expectException(LogicException::class);
        $store->cleanup(100, 1);
    }

    public function test_that_schema_installation_is_idle_versioned_complete_and_public_api_mysql_compatible(): void
    {
        $db = $this->database(); $schema = new DbalSubscriptionSchema(); $schema->install($db);
        $db->beginTransaction();
        try { $schema->install($db); self::fail('Idle'); } catch (RuntimeException) { self::assertTrue($db->isTransactionActive()); }
        $db->rollBack();
        $db->executeStatement('UPDATE fight_mcp_subscription_state SET version = 2');
        try { $schema->install($db); self::fail('Version'); } catch (RuntimeException) { self::assertTrue(true); }
        $db->executeStatement('DROP TABLE fight_mcp_subscriptions');
        try { $schema->install($db); self::fail('Partial'); } catch (RuntimeException) { self::assertTrue(true); }
        $schemaManager = $this->database()->createSchemaManager(); $model = $schemaManager->introspectSchema();
        foreach (self::DEFAULT_SUBSCRIPTION_TABLE_NAMES as $table) { $model->dropTable($table); }
        $schema->addTo($model, new MySQL84Platform());
        self::assertSame('InnoDB', $model->getTable('fight_mcp_subscriptions')->getOption('engine'));
    }

    public function test_that_selected_schema_and_runtime_quote_names_and_keep_default_storage_unchanged(): void
    {
        $connection = $this->database();
        $defaults = $connection->fetchAllAssociative('SELECT * FROM fight_mcp_subscription_state');
        $tables = new DbalSubscriptionTables(stateTable: 'Group', subscriptionTable: 'Order');
        $schema = new DbalSubscriptionSchema(tables: $tables);
        $schema->install($connection); $schema->install($connection);
        $subscriptionStore = new DbalSubscriptionStore(connection: $connection, maxActive: 1, tables: $tables);
        $subscriptionStore->open(self::ID, self::OWNER, self::context(), 100, 105);
        $subscriptionStore->heartbeat(self::ID, self::OWNER, 101, 106);
        $subscriptionStore->close(self::ID, self::OWNER, 102);
        self::assertSame(1, $subscriptionStore->cleanup(102, 1));
        self::assertSame($defaults, $connection->fetchAllAssociative('SELECT * FROM fight_mcp_subscription_state'));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM fight_mcp_subscriptions'));
        $model = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])->createSchemaManager()->introspectSchema();
        $schema->addTo($model, new MySQL84Platform());
        self::assertSame('InnoDB', $model->getTable($tables->subscriptionTable()->schemaName())->getOption('engine'));
        $connection->executeStatement('DROP INDEX mcp_subscription_expiry_'.substr(hash('sha256', 'Order'), 0, 16));
        try { $schema->install($connection); self::fail('Selected expiry index is required.'); }
        catch (RuntimeException $failure) { self::assertSame('Unsupported subscription schema.', $failure->getMessage()); }
    }

    #[DataProvider('lockWaits')]
    public function test_that_serialized_renewal_uses_elapsed_supplied_time_without_resurrecting_expired_ownership(string $mode, int $hold): void
    {
        $directory = sys_get_temp_dir().'/fight-subscription-lock-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($directory, 0700));
        $params = ['driver' => 'pdo_sqlite', 'path' => $directory.'/db.sqlite'];
        file_put_contents($directory.'/connection.json', json_encode($params, JSON_THROW_ON_ERROR));
        $db = DriverManager::getConnection($params);
        $db->executeStatement('PRAGMA busy_timeout = 7000');
        (new DbalSubscriptionSchema())->install($db);
        $subscriptionStore = new DbalSubscriptionStore($db);
        // A non-host epoch is supported: advance the supplied clock, do not replace it with time().
        $oldExpiry = $mode === 'fast' ? 105 : 101;
        $subscriptionStore->open(self::ID, self::OWNER, self::context(), 100, $oldExpiry);
        $worker = new Process([PHP_BINARY, 'tests/Fixture/Mcp/subscription-lock-worker.php', $directory, (string) $hold], dirname(__DIR__, 6));
        try {
            $worker->start();
            $deadline = microtime(true) + 3;
            while (!file_exists($directory.'/lock-ready') && microtime(true) < $deadline) { usleep(1000); }
            self::assertFileExists($directory.'/lock-ready', $worker->getErrorOutput());
            $started = time();
            $failure = null;
            try { $subscriptionStore->heartbeat(self::ID, self::OWNER, 100, 105); } catch (RuntimeException $error) { $failure = $error; }
            $returned = time();
            self::assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $locked = json_decode(file_get_contents($directory.'/locked-state.json'), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($oldExpiry, (int) $locked['row']['expires_at']);
            self::assertGreaterThanOrEqual(1, (int) $locked['at'] - $started);
            $row = $db->fetchAssociative('SELECT observed_at, expires_at, closed_at FROM fight_mcp_subscriptions');
            if ($mode === 'fast') {
                self::assertNull($failure);
                self::assertGreaterThanOrEqual(100 + (int) $locked['at'] - $started, (int) $row['observed_at']);
                self::assertLessThanOrEqual(100 + $returned - $started, (int) $row['observed_at']);
                self::assertSame(105, (int) $row['expires_at'], 'Contention never extends the proposed lease');
            } else {
                if ($mode === 'expired') { self::assertLessThan(105, 100 + $returned - $started, 'Old but not proposed lease elapsed'); }
                self::assertInstanceOf(RuntimeException::class, $failure, 'Expired ownership must fail at storage, not merely suppress a frame');
                self::assertSame(100, (int) $row['observed_at']);
                self::assertSame($oldExpiry, (int) $row['expires_at']);
            }
            self::assertSame(0, (int) $row['closed_at']);
            self::assertFalse($db->isTransactionActive());
        } finally {
            $worker->stop(1);
            $db->close();
            foreach (glob($directory.'/*') as $file) { unlink($file); }
            rmdir($directory);
        }
    }

    public static function lockWaits(): iterable
    {
        yield 'expired' => ['expired', 1200000];
        yield 'fast' => ['fast', 1200000];
        yield 'overlong' => ['overlong', 5200000];
    }

    public static function context(): array { return ['subscriber' => 'caller', 'selection' => ['scopes' => ['scope'], 'filters' => []], 'requested' => ['toolsListChanged' => true], 'accepted' => ['toolsListChanged' => true]]; }
    private function database(): Connection { $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]); (new DbalSubscriptionSchema())->install($db); return $db; }
}
