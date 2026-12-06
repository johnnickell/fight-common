<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalEventIdentityColumn;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DbalEventIdentityColumn::class)]
final class DbalEventIdentityColumnTest extends UnitTestCase
{
    public function test_that_mysql_identity_options_choose_binary_comparison_without_space_padding(): void
    {
        self::assertSame([
            'length' => 255,
            'platformOptions' => ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_bin'],
        ], DbalEventIdentityColumn::options(new MySQLPlatform()));
    }

    public function test_that_other_platforms_keep_the_portable_text_options(): void
    {
        self::assertSame(['length' => 255], DbalEventIdentityColumn::options(new PostgreSQLPlatform()));
    }
}
