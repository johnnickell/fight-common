<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Messaging\CodeIgniter;

use CodeIgniter\Config\Factories;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Queue\Config\Queue as QueueConfig;
use CodeIgniter\Queue\Database\Migrations\AddPriorityField;
use CodeIgniter\Queue\Database\Migrations\AddQueueTables;
use CodeIgniter\Queue\Handlers\DatabaseHandler;
use Doctrine\DBAL\Tools\DsnParser;
use RuntimeException;
use Throwable;

final readonly class DatabaseQueueFixture
{
    private function __construct(
        public DatabaseHandler $queue,
        private BaseConnection $database,
    ) {
    }

    /** @param array<string, class-string> $jobHandlers */
    public static function boot(array $jobHandlers, bool $mysql = false): self
    {
        \Illuminate\Container\Container::getInstance()->instance('config', new class {
            public function get(mixed $key, mixed $default = null): mixed
            {
                return is_string($key)
                    ? Factories::get('config', $key) ?? $default
                    : $default;
            }
        });

        require dirname(__DIR__, 4).'/vendor/codeigniter4/framework/system/Test/bootstrap.php';

        $databaseConfig = new \Config\Database();
        if ($mysql) {
            $databaseConfig->tests = self::mysqlSettings();
        }
        Factories::injectMock('config', 'database', $databaseConfig);

        $config = new class extends QueueConfig {
            /** @var array{dbGroup: string, getShared: bool, skipLocked: bool} */
            public array $database = ['dbGroup' => 'tests', 'getShared' => true, 'skipLocked' => true];
            /** @var array<string, class-string> */
            public array $jobHandlers = [];
        };
        $config->jobHandlers = $jobHandlers;
        Factories::injectMock('config', 'Queue', $config);

        $database = \Config\Database::connect('tests');
        try {
            if ($mysql) {
                self::createMysqlQueueTables($database);
            } else {
                self::createSqliteQueueTables($database);
            }

            return new self(new DatabaseHandler($config), $database);
        } catch (Throwable $failure) {
            self::dropQueueTables($database);

            throw $failure;
        }
    }

    public function countQueuedJobs(): int
    {
        return $this->database->table('queue_jobs')->countAll();
    }

    public function close(): void
    {
        self::dropQueueTables($this->database);
        Factories::reset('config');
    }

    private static function dropQueueTables(BaseConnection $database): void
    {
        $prefix = $database->getPrefix();
        $database->query('DROP TABLE IF EXISTS '.$prefix.'queue_jobs_failed');
        $database->query('DROP TABLE IF EXISTS '.$prefix.'queue_jobs');
    }

    /** @return array<string, mixed> */
    private static function mysqlSettings(): array
    {
        $dsn = getenv('FIGHT_COMMON_MYSQL_DSN');
        if ($dsn === false) {
            throw new RuntimeException('The disposable MySQL service is required for this queue test.');
        }

        $connection = (new DsnParser(['mysql' => 'mysqli']))->parse($dsn);

        return [
            'DBDriver' => 'MySQLi',
            'hostname' => $connection['host'],
            'username' => $connection['user'],
            'password' => $connection['password'],
            'database' => $connection['dbname'],
            'port'     => $connection['port'] ?? 3306,
            'DBPrefix' => 'task00271_'.bin2hex(random_bytes(8)).'_',
            'DBDebug'  => true,
            'charset'  => 'utf8mb4',
            'DBCollat' => 'utf8mb4_unicode_ci',
            'strictOn' => true,
        ];
    }

    private static function createMysqlQueueTables(BaseConnection $database): void
    {
        $migrations = dirname(__DIR__, 4).'/vendor/codeigniter4/queue/src/Database/Migrations';
        require_once $migrations.'/2023-10-12-112040_AddQueueTables.php';
        require_once $migrations.'/2023-11-05-064053_AddPriorityField.php';

        $forge = \Config\Database::forge($database);
        (new AddQueueTables($forge))->up();
        (new AddPriorityField($forge))->up();

        $prefix = $database->getPrefix();
        $database->query('ALTER TABLE '.$prefix.'queue_jobs MODIFY COLUMN payload MEDIUMTEXT NOT NULL');
        $database->query('ALTER TABLE '.$prefix.'queue_jobs_failed MODIFY COLUMN payload MEDIUMTEXT NOT NULL');
    }

    private static function createSqliteQueueTables(BaseConnection $database): void
    {
        $prefix = $database->getPrefix();
        $database->query('CREATE TABLE '.$prefix.'queue_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, queue VARCHAR(64) NOT NULL, payload TEXT NOT NULL, priority VARCHAR(64) NOT NULL, status INTEGER NOT NULL DEFAULT 0, attempts INTEGER NOT NULL DEFAULT 0, available_at INTEGER NOT NULL, created_at INTEGER NOT NULL)');
        $database->query('CREATE TABLE '.$prefix.'queue_jobs_failed (id INTEGER PRIMARY KEY AUTOINCREMENT, connection VARCHAR(64) NOT NULL, queue VARCHAR(64) NOT NULL, payload TEXT NOT NULL, priority VARCHAR(64) NOT NULL, exception TEXT NOT NULL, failed_at INTEGER NOT NULL)');
    }
}
