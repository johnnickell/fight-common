<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Cache\Psr16;

use Fight\Common\Application\Cache\Exception\CacheException;
use Fight\Common\Application\Cache\MutableCache;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use stdClass;
use Throwable;

/**
 * Class Psr16Cache
 */
final readonly class Psr16Cache implements MutableCache
{
    /**
     * Constructs Psr16Cache
     */
    public function __construct(private CacheInterface $simpleCache, private LoggerInterface $logger)
    {
    }

    /**
     * @inheritDoc
     */
    public function read(string $key, callable $loader, int $ttl): mixed
    {
        try {
            $cacheMiss = new stdClass();
            $value = $this->simpleCache->get($key, $cacheMiss);

            if ($value !== $cacheMiss) {
                $this->logger->debug(sprintf('Cache HIT: "%s"', $key));

                return $value;
            }

            $this->logger->debug(sprintf('Cache MISS: "%s"', $key));

            $value = $loader();
            if ($this->simpleCache->set($key, $value, $ttl)) {
                return $value;
            }
        } catch (Throwable $throwable) {
            throw new CacheException($throwable->getMessage(), $throwable->getCode(), $throwable);
        }

        throw new CacheException('PSR-16 cache set failed.');
    }

    /**
     * @inheritDoc
     */
    public function delete(string $key): void
    {
        try {
            $deleted = $this->simpleCache->delete($key);
        } catch (Throwable $throwable) {
            throw new CacheException($throwable->getMessage(), $throwable->getCode(), $throwable);
        }

        if (!$deleted) {
            throw new CacheException('PSR-16 cache delete failed.');
        }
    }

    /**
     * @inheritDoc
     */
    public function clear(): void
    {
        try {
            $cleared = $this->simpleCache->clear();
        } catch (Throwable $throwable) {
            throw new CacheException($throwable->getMessage(), $throwable->getCode(), $throwable);
        }

        if (!$cleared) {
            throw new CacheException('PSR-16 cache clear failed.');
        }
    }
}
