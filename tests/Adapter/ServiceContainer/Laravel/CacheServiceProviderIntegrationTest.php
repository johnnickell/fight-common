<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\ServiceContainer\Laravel;

use Fight\Common\Adapter\Cache\Laravel\LaravelCache;
use Fight\Common\Adapter\Messaging\Handler\CommandMessageHandler;
use Fight\Common\Adapter\Messaging\Handler\EventMessageHandler;
use Fight\Common\Adapter\ServiceContainer\Laravel\CacheServiceProvider;
use Fight\Common\Application\Auth\Security\PasswordHasher;
use Fight\Common\Application\Auth\Security\PasswordValidator;
use Fight\Common\Application\Cache\Cache;
use Fight\Common\Application\Cache\MutableCache;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Test\Common\TestCase\UnitTestCase;
use Illuminate\Cache\CacheServiceProvider as NativeCacheServiceProvider;
use Illuminate\Config\Repository as ConfigRepository;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
final class CacheServiceProviderIntegrationTest extends UnitTestCase
{
    public function test_that_cache_provider_binds_only_the_cache_capability_and_uses_the_configured_store(): void
    {
        $application = new Application(__DIR__);
        $application->instance('config', new ConfigRepository([
            'cache' => [
                'default' => 'local',
                'stores'  => ['local' => ['driver' => 'array']],
            ],
        ]));
        $application->register(NativeCacheServiceProvider::class);
        $application->register(CacheServiceProvider::class);
        $application->boot();

        self::assertTrue($application->bound(MutableCache::class));
        self::assertTrue($application->bound(Cache::class));
        self::assertFalse($application->bound(PasswordHasher::class));
        self::assertFalse($application->bound(PasswordValidator::class));
        self::assertFalse($application->bound(CommandMessageHandler::class));
        self::assertFalse($application->bound(EventMessageHandler::class));
        self::assertFalse($application->bound(TransactionalUnitOfWork::class));
        self::assertFalse($application->bound('db'));
        self::assertFalse($application->bound('db.connection'));
        self::assertTrue($application->bound('router'));
        self::assertFalse($application->resolved('router'));
        self::assertFalse($application->bound('view'));
        self::assertFalse($application->bound('mailer'));
        self::assertFalse($application->bound('queue'));
        $mutableCache = $application->make(MutableCache::class);
        $cache = $application->make(Cache::class);

        self::assertInstanceOf(LaravelCache::class, $mutableCache);
        self::assertSame($mutableCache, $cache);
        self::assertSame('value', $mutableCache->read('key', static fn (): string => 'value', 60));
        self::assertTrue($application->make('cache.store')->has('key'));
        self::assertSame('value', $cache->read('key', static fn (): string => 'unexpected miss', 60));
    }
}
