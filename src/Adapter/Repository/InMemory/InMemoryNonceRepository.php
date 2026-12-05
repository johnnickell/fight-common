<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Repository\InMemory;

use Closure;
use DateTimeImmutable;
use Fight\Common\Domain\Auth\Exception\NonceAlreadyConsumedException;
use Fight\Common\Domain\Auth\Nonce;
use Fight\Common\Domain\Auth\NonceRepository;

/**
 * Class InMemoryNonceRepository
 */
final class InMemoryNonceRepository implements NonceRepository
{
    /**
     * @var array<string, DateTimeImmutable>
     */
    private array $consumed = [];

    /**
     * Constructs InMemoryNonceRepository
     *
     * @phpstan-param (Closure(): DateTimeImmutable)|null $clock Trusted server clock
     */
    public function __construct(private readonly ?Closure $clock = null)
    {
    }

    /**
     * @inheritDoc
     */
    public function consume(Nonce $nonce): void
    {
        $this->purgeExpired();

        if (isset($this->consumed[$nonce->value()])) {
            throw new NonceAlreadyConsumedException('Nonce already consumed');
        }

        $this->consumed[$nonce->value()] = $nonce->expiresAt();
    }

    /**
     * @inheritDoc
     */
    public function purgeExpired(): void
    {
        $now = $this->clock === null ? new DateTimeImmutable() : ($this->clock)();

        foreach ($this->consumed as $value => $expiresAt) {
            if ($expiresAt < $now) {
                unset($this->consumed[$value]);
            }
        }
    }
}
