<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Cache\Psr6;

use Fight\Common\Application\Cache\Exception\CacheException;
use Fight\Common\Application\Cache\MutableCache;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Class Psr6Cache
 */
final readonly class Psr6Cache implements MutableCache
{
    /**
     * Constructs Psr6Cache
     */
    public function __construct(private CacheItemPoolInterface $cachePool, private LoggerInterface $logger)
    {
    }

    /**
     * @inheritDoc
     */
    public function read(string $key, callable $loader, int $ttl): mixed
    {
        try {
            $cacheItem = $this->cachePool->getItem($key);

            if ($cacheItem->isHit()) {
                $this->logger->debug(sprintf('Cache HIT: "%s"', $key));

                return $cacheItem->get();
            }

            $this->logger->debug(sprintf('Cache MISS: "%s"', $key));

            $cacheItem->set($loader());
            $cacheItem->expiresAfter($ttl);

            if ($this->cachePool->save($cacheItem)) {
                return $cacheItem->get();
            }
        } catch (Throwable $throwable) {
            throw new CacheException($throwable->getMessage(), $throwable->getCode(), $throwable);
        }

        throw new CacheException('PSR-6 cache save failed.');
    }

    /**
     * @inheritDoc
     */
    public function delete(string $key): void
    {
        try {
            $deleted = $this->cachePool->deleteItem($key);
        } catch (Throwable $throwable) {
            throw new CacheException($throwable->getMessage(), $throwable->getCode(), $throwable);
        }

        if (!$deleted) {
            throw new CacheException('PSR-6 cache delete failed.');
        }
    }

    /**
     * @inheritDoc
     */
    public function clear(): void
    {
        try {
            $cleared = $this->cachePool->clear();
        } catch (Throwable $throwable) {
            throw new CacheException($throwable->getMessage(), $throwable->getCode(), $throwable);
        }

        if (!$cleared) {
            throw new CacheException('PSR-6 cache clear failed.');
        }
    }
}
