<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Types\StringType;

/**
 * Class DbalEventIdentityType
 *
 * Declares event identity columns when the target platform is only known at SQL generation
 */
final class DbalEventIdentityType extends StringType
{
    public const string NAME = 'fight_common_event_identity';
    public const string MYSQL_CHARSET = 'utf8mb4';
    public const string MYSQL_COLLATION = 'utf8mb4_0900_bin';

    /**
     * @inheritDoc
     */
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        $declaration = parent::getSQLDeclaration($column, $platform);
        if (!$platform instanceof MySQLPlatform) {
            return $declaration;
        }

        DbalEventIdentityColumn::requireMysql84($platform);

        return $declaration.' CHARACTER SET '.self::MYSQL_CHARSET.' COLLATE '.self::MYSQL_COLLATION;
    }
}
