<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Cache\Laravel;

use Exception;
use Fight\Common\Adapter\Cache\Laravel\LaravelCache;
use Fight\Common\Application\Cache\Exception\CacheException;
use Fight\Common\Application\Cache\MutableCache;
use Fight\Test\Common\TestCase\UnitTestCase;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(LaravelCache::class)]
final class LaravelCacheTest extends UnitTestCase
{
    public function test_that_read_handles_native_hits_misses_and_cached_null_values(): void
    {
        $cache = new LaravelCache(new Repository(new ArrayStore()));

        self::assertInstanceOf(MutableCache::class, $cache);
        self::assertSame('loader-value', $cache->read('key', fn (): string => 'loader-value', 300));
        self::assertSame('loader-value', $cache->read('key', function (): never {
            self::fail('The loader must not be called for a cache hit.');
        }, 300));
        self::assertSame(null, $cache->read('nullable', fn (): null => null, 300));
        self::assertSame(null, $cache->read('nullable', function (): never {
            self::fail('The loader must not be called for a cached null.');
        }, 300));
    }

    public function test_that_read_passes_the_requested_ttl_to_the_native_repository(): void
    {
        /** @var MockInterface|Repository $cacheRepository */
        $cacheRepository = $this->mock(Repository::class);
        $cacheRepository->shouldReceive('get')->once()->with('key', \Mockery::type('object'))->andReturnUsing(
            static fn (string $key, object $sentinel): object => $sentinel
        );
        $cacheRepository->shouldReceive('put')->once()->with(
            'key',
            ['fight-common.laravel-cache.value' => 'loader-value'],
            300
        )->andReturn(true);

        $cache = new LaravelCache($cacheRepository);

        self::assertSame('loader-value', $cache->read('key', fn (): string => 'loader-value', 300));
    }

    public function test_that_read_reports_a_rejected_positive_ttl_write_even_when_the_key_is_absent(): void
    {
        $cache = new LaravelCache(new Repository(new class extends ArrayStore {
            public function put($key, $value, $seconds): bool
            {
                return false;
            }
        }));

        $this->expectException(CacheException::class);
        $this->expectExceptionMessage('Laravel cache put failed.');

        $cache->read('key', fn (): string => 'loader-value', 300);
    }

    #[TestWith([0])]
    #[TestWith([-1])]
    public function test_that_read_returns_the_loaded_value_without_persisting_it_for_immediate_expiry(int $ttl): void
    {
        $cacheRepository = new Repository(new ArrayStore());
        $cache = new LaravelCache($cacheRepository);

        self::assertSame('loader-value', $cache->read('key', fn (): string => 'loader-value', $ttl));
        self::assertFalse($cacheRepository->has('key'));
    }

    public function test_that_read_reports_failed_immediate_expiry_when_the_key_remains(): void
    {
        $cacheRepository = new Repository(new class extends ArrayStore {
            public function forget($key): bool
            {
                return false;
            }
        });
        $cache = new LaravelCache($cacheRepository);

        $this->expectException(CacheException::class);
        $this->expectExceptionMessage('Laravel cache put failed.');

        $cache->read('key', function () use ($cacheRepository): string {
            // Model a key populated between the miss and the expiration attempt.
            $cacheRepository->put('key', 'intervening-value', 300);

            return 'loader-value';
        }, 0);
    }

    public function test_that_read_returns_an_existing_legacy_repository_value(): void
    {
        /** @var MockInterface|Repository $cacheRepository */
        $cacheRepository = $this->mock(Repository::class);
        $cacheRepository->shouldReceive('get')->once()->with('key', \Mockery::type('object'))->andReturn('legacy-value');

        $cache = new LaravelCache($cacheRepository);

        self::assertSame('legacy-value', $cache->read('key', function (): never {
            self::fail('The loader must not be called for a cache hit.');
        }, 300));
    }

    public function test_that_read_translates_repository_failures(): void
    {
        /** @var MockInterface|Repository $cacheRepository */
        $cacheRepository = $this->mock(Repository::class);
        $cacheRepository->shouldReceive('get')->once()->with('key', \Mockery::type('object'))->andThrow(
            new Exception('provider error')
        );

        $cache = new LaravelCache($cacheRepository);

        $this->expectException(CacheException::class);
        $this->expectExceptionMessage('provider error');

        $cache->read('key', fn (): null => null, 300);
    }

    public function test_that_delete_and_clear_remove_values_from_the_native_repository(): void
    {
        $cache = new LaravelCache(new Repository(new ArrayStore()));
        $cache->read('first', fn (): string => 'first-value', 300);
        $cache->read('second', fn (): string => 'second-value', 300);

        $cache->delete('first');

        self::assertSame('first-replacement', $cache->read('first', fn (): string => 'first-replacement', 300));
        self::assertSame('second-value', $cache->read('second', function (): never {
            self::fail('The loader must not be called before clear.');
        }, 300));

        $cache->clear();

        self::assertSame('second-replacement', $cache->read('second', fn (): string => 'second-replacement', 300));
    }

    public function test_that_delete_is_a_no_op_when_the_native_key_is_missing(): void
    {
        $cacheRepository = new Repository(new ArrayStore());

        (new LaravelCache($cacheRepository))->delete('missing');

        self::assertFalse($cacheRepository->has('missing'));
    }

    public function test_that_delete_reports_a_rejected_forget_when_the_key_remains(): void
    {
        $cacheRepository = new Repository(new class extends ArrayStore {
            public function forget($key): bool
            {
                return false;
            }
        });
        $cacheRepository->put('key', 'existing-value', 300);

        $this->expectException(CacheException::class);
        $this->expectExceptionMessage('Laravel cache delete failed.');

        (new LaravelCache($cacheRepository))->delete('key');
    }

    public function test_that_mutating_failures_are_translated_to_cache_exceptions(): void
    {
        /** @var MockInterface|Repository $cacheRepository */
        $cacheRepository = $this->mock(Repository::class);
        $cacheRepository->shouldReceive('forget')->once()->with('key')->andThrow(new Exception('provider error'));

        $cache = new LaravelCache($cacheRepository);

        $this->expectException(CacheException::class);
        $this->expectExceptionMessage('provider error');

        $cache->delete('key');
    }

    public function test_that_clear_reports_a_rejected_flush(): void
    {
        $cache = new LaravelCache(new Repository(new class extends ArrayStore {
            public function flush(): bool
            {
                return false;
            }
        }));

        $this->expectException(CacheException::class);
        $this->expectExceptionMessage('Laravel cache clear failed.');

        $cache->clear();
    }

    public function test_that_clear_failures_are_translated_to_cache_exceptions(): void
    {
        /** @var MockInterface|Repository $cacheRepository */
        $cacheRepository = $this->mock(Repository::class);
        $cacheRepository->shouldReceive('flush')->once()->andThrow(new Exception('provider error'));

        $cache = new LaravelCache($cacheRepository);

        $this->expectException(CacheException::class);
        $this->expectExceptionMessage('provider error');

        $cache->clear();
    }
}
