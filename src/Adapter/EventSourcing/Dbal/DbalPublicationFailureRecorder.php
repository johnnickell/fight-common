<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Fight\Common\Application\EventSourcing\EventPublicationFailure;
use Fight\Common\Application\EventSourcing\PublicationFailureRecorder;
use LogicException;

/**
 * Class DbalPublicationFailureRecorder
 *
 * Doctrine DBAL adapter for durable publication-failure evidence
 */
final readonly class DbalPublicationFailureRecorder implements PublicationFailureRecorder
{
    /**
     * Constructs DbalPublicationFailureRecorder
     */
    public function __construct(
        private Connection $connection,
        private DbalPublicationFailureTables $tables = new DbalPublicationFailureTables()
    ) {
    }

    /**
     * Records the first failure for one publication position atomically
     */
    public function record(EventPublicationFailure $failure): void
    {
        if ($this->connection->isTransactionActive()) {
            throw new LogicException('Nested transactional execution is not supported.');
        }

        // A lazy DBAL connection would otherwise start an outer transaction on connect.
        if (!$this->connection->isAutoCommit()) {
            throw new LogicException('DBAL auto-commit-off transaction composition is not supported.');
        }

        try {
            $this->connection->transactional(function (Connection $connection) use ($failure): void {
                $platform = $connection->getDatabasePlatform();
                $connection->insert($this->tables->failureTable()->quoted($platform), [
                    'publication_name'     => $failure->publicationName(),
                    'aggregate_name'       => $failure->streamId()->aggregateName(),
                    'aggregate_identifier' => $failure->streamId()->identifier(),
                    'event_name'           => $failure->eventName(),
                    'schema_version'       => $failure->schemaVersion(),
                    'stream_version'       => $failure->streamVersion(),
                    'global_position'      => $failure->globalPosition(),
                    'message_id'           => $failure->messageId()->toString(),
                    'dispatch_started_at'  => $failure->dispatchStartedAt()->format('Y-m-d\TH:i:s.uP')
                ]);

                foreach ($failure->handlerFailures() as $handlerPosition => $handlerFailure) {
                    $connection->insert($this->tables->handlerFailureTable()->quoted($platform), [
                        'publication_name'     => $failure->publicationName(),
                        'global_position'      => $failure->globalPosition(),
                        'handler_position'     => $handlerPosition,
                        'callable_description' => $handlerFailure->callableDescription(),
                        'exception_class'      => $handlerFailure->exceptionClass(),
                        'exception_code'       => $handlerFailure->exceptionCode(),
                        'diagnostic_message'   => $handlerFailure->diagnosticMessage()
                    ]);
                }
            });
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            if (!$this->hasRecordedDiagnostics($failure)) {
                throw $uniqueConstraintViolationException;
            }
        }
    }

    /**
     * Checks for a committed failure and a matching handler snapshot after a failed write
     */
    private function hasRecordedDiagnostics(EventPublicationFailure $failure): bool
    {
        if ($this->connection->isTransactionActive()) {
            return false;
        }

        $platform = $this->connection->getDatabasePlatform();
        if (
            $platform instanceof SQLitePlatform
            && (string) $this->connection->fetchOne('PRAGMA read_uncommitted') !== '0'
        ) {
            return false;
        }

        // Lock both rows on MySQL so even READ UNCOMMITTED cannot acknowledge a dirty read.
        $readLock = $platform instanceof AbstractMySQLPlatform ? 'LOCK IN SHARE MODE' : '';
        $failureTable = $this->tables->failureTable()->quoted($platform);
        $handlerFailureTable = $this->tables->handlerFailureTable()->quoted($platform);

        return $failure->publicationName() === $this->connection->fetchOne(
            <<<SQL
            SELECT failure.publication_name FROM $failureTable failure
            JOIN $handlerFailureTable handler
                ON handler.publication_name = failure.publication_name
                AND handler.global_position = failure.global_position
            WHERE failure.publication_name = ? AND failure.global_position = ?
            LIMIT 1 $readLock
            SQL,
            [$failure->publicationName(), $failure->globalPosition()]
        );
    }
}
