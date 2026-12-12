<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Cache\Laravel;

use Fight\Common\Application\Cache\Exception\CacheException;
use Fight\Common\Application\Cache\MutableCache;
use Illuminate\Cache\Repository;
use stdClass;
use Throwable;

/**
 * Class LaravelCache
 */
final readonly class LaravelCache implements MutableCache
{
    private const string VALUE = 'fight-common.laravel-cache.value';

    /**
     * Constructs LaravelCache
     */
    public function __construct(private Repository $cache)
    {
    }

    /**
     * @inheritDoc
     */
    public function read(string $key, callable $loader, int $ttl): mixed
    {
        try {
            $cacheMiss = new stdClass();
            $value = $this->cache->get($key, $cacheMiss);

            if ($value !== $cacheMiss) {
                if (is_array($value) && array_key_exists(self::VALUE, $value)) {
                    return $value[self::VALUE];
                }

                return $value;
            }

            $value = $loader();
            // With a non-positive TTL, Laravel's put delegates to forget.
            if ($this->cache->put($key, [self::VALUE => $value], $ttl) || ($ttl <= 0 && $this->cache->missing($key))) {
                return $value;
            }
        } catch (Throwable $throwable) {
            throw new CacheException($throwable->getMessage(), $throwable->getCode(), $throwable);
        }

        throw new CacheException('Laravel cache put failed.');
    }

    /**
     * @inheritDoc
     */
    public function delete(string $key): void
    {
        try {
            $deleted = $this->cache->forget($key) || $this->cache->missing($key);
        } catch (Throwable $throwable) {
            throw new CacheException($throwable->getMessage(), $throwable->getCode(), $throwable);
        }

        if (!$deleted) {
            throw new CacheException('Laravel cache delete failed.');
        }
    }

    /**
     * @inheritDoc
     */
    public function clear(): void
    {
        try {
            $cleared = $this->cache->flush();
        } catch (Throwable $throwable) {
            throw new CacheException($throwable->getMessage(), $throwable->getCode(), $throwable);
        }

        if (!$cleared) {
            throw new CacheException('Laravel cache clear failed.');
        }
    }
}
