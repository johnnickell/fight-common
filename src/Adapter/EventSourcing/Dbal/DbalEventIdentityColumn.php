<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;

/**
 * Class DbalEventIdentityColumn
 */
final class DbalEventIdentityColumn
{
    /**
     * Returns options for an exact event identity key
     *
     * @return array{length: int, platformOptions?: array{charset: string, collation: string}}
     */
    public static function options(?AbstractPlatform $platform): array
    {
        $options = ['length' => 255];

        if ($platform instanceof MySQLPlatform) {
            // The older utf8mb4_bin collation still ignores trailing spaces.
            $options['platformOptions'] = ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_bin'];
        }

        return $options;
    }
}
