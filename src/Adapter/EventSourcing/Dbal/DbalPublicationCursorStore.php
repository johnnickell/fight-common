<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Fight\Common\Adapter\Persistence\Doctrine\DbalTableName;
use Fight\Common\Application\EventSourcing\PublicationCursorStore;
use InvalidArgumentException;

/**
 * Class DbalPublicationCursorStore
 *
 * Doctrine DBAL adapter for durable event-publication cursors
 */
final readonly class DbalPublicationCursorStore implements PublicationCursorStore
{
    /**
     * Constructs DbalPublicationCursorStore
     */
    public function __construct(
        private Connection $connection,
        private DbalTableName $table = new DbalTableName('publication_cursors')
    ) {
    }

    /**
     * Loads a publication cursor, defaulting to the start of history
     */
    public function load(string $publicationName): int
    {
        return $this->storedCursor($publicationName) ?? 0;
    }

    /**
     * Advances a completed fan-out position without moving backward
     */
    public function save(string $publicationName, int $globalPosition): void
    {
        if (0 > $globalPosition) {
            $cursor = $this->load($publicationName);

            throw new InvalidArgumentException(sprintf(
                'Publication cursor %s cannot move backward from %d to %d.',
                $publicationName,
                $cursor,
                $globalPosition
            ));
        }

        if (0 !== $this->advance($publicationName, $globalPosition)) {
            return;
        }

        try {
            // A failed insert must roll back to a savepoint in a caller-owned transaction.
            $this->connection->transactional(fn(Connection $connection): int|string => $connection->insert(
                $this->tableName(),
                ['publication_name' => $publicationName, 'global_position' => $globalPosition]
            ));

            return;
        } catch (UniqueConstraintViolationException $exception) {
            if (0 !== $this->advance($publicationName, $globalPosition)) {
                return;
            }

            $cursor = $this->storedCursor($publicationName, recovering: true);
            if (null === $cursor || $cursor < $globalPosition) {
                throw $exception;
            }
        }

        if ($globalPosition < $cursor) {
            throw new InvalidArgumentException(sprintf(
                'Publication cursor %s cannot move backward from %d to %d.',
                $publicationName,
                $cursor,
                $globalPosition
            ));
        }
    }

    /**
     * Returns the cursor or null when the publication has no row
     */
    private function storedCursor(string $publicationName, bool $recovering = false): ?int
    {
        $readLock = '';
        if ($recovering && $this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            // A plain MySQL read can still see the snapshot from before the winning insert.
            $readLock = ' LOCK IN SHARE MODE';
        }

        $cursor = $this->connection->fetchOne(
            sprintf('SELECT global_position FROM %s WHERE publication_name = ?%s', $this->tableName(), $readLock),
            [$publicationName]
        );

        return false === $cursor ? null : (int) $cursor;
    }

    /**
     * Advances an existing cursor when the stored position permits it
     *
     * @phpstan-impure
     */
    private function advance(string $publicationName, int $globalPosition): int
    {
        return $this->connection->executeStatement(
            sprintf(
                'UPDATE %s SET global_position = ? WHERE publication_name = ? AND global_position <= ?',
                $this->tableName()
            ),
            [$globalPosition, $publicationName, $globalPosition]
        );
    }

    /**
     * Returns the selected platform-quoted cursor table
     */
    private function tableName(): string
    {
        return $this->table->quoted($this->connection->getDatabasePlatform());
    }
}
