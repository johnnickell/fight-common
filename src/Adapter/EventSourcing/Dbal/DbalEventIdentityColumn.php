<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQL84Platform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Type;
use LogicException;

/**
 * Class DbalEventIdentityColumn
 *
 * @internal
 */
final class DbalEventIdentityColumn
{
    private const string MYSQL_VERSION_ERROR = 'These event-sourcing DBAL schemas require Oracle MySQL 8.4 or later.';

    /**
     * Adds a text identity column with native metadata when the platform is known
     */
    public static function addTo(Table $table, string $name, ?AbstractPlatform $platform): void
    {
        $options = ['length' => 255];
        if ($platform === null) {
            $table->addColumn($name, self::sharedTypeName(), $options);

            return;
        }

        if ($platform instanceof MySQLPlatform) {
            self::requireMysql84($platform);
            $options['platformOptions'] = [
                'charset'   => DbalEventIdentityType::MYSQL_CHARSET,
                'collation' => DbalEventIdentityType::MYSQL_COLLATION
            ];
        }

        $table->addColumn($name, 'string', $options);
    }

    /**
     * Returns the platform after checking the actual Oracle MySQL server version
     */
    public static function installationPlatform(Connection $connection): AbstractPlatform
    {
        $platform = $connection->getDatabasePlatform();
        if ($platform instanceof MySQLPlatform) {
            self::requireMysql84($platform);
            if (
                preg_match('/^\d+\.\d+\.\d+/', $connection->getServerVersion(), $version) !== 1
                || version_compare($version[0], '8.4.0', '<')
            ) {
                throw new LogicException(self::MYSQL_VERSION_ERROR);
            }
        }

        return $platform;
    }

    /**
     * Rejects older Oracle MySQL platforms before SQL generation
     */
    public static function requireMysql84(MySQLPlatform $platform): void
    {
        if (!$platform instanceof MySQL84Platform) {
            throw new LogicException(self::MYSQL_VERSION_ERROR);
        }
    }

    /**
     * Registers only the package type in the shared DBAL 4 registry
     */
    private static function sharedTypeName(): string
    {
        // The platform is not passed to schema(), so only the shared registry can be populated here.
        $registry = Type::getTypeRegistry();
        $name = DbalEventIdentityType::NAME;

        if (!$registry->has($name)) {
            $registry->register($name, new DbalEventIdentityType());
        } elseif (!$registry->get($name) instanceof DbalEventIdentityType) {
            throw new LogicException("The DBAL type name '$name' is reserved for Fight Common event identities.");
        }

        return $name;
    }
}
