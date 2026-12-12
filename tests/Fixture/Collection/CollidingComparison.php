<?php

declare(strict_types=1);

namespace Fight\Test\Common\Fixture\Collection;

use Fight\Common\Domain\Type\Equatable;
use RuntimeException;

final readonly class CollidingComparison implements Equatable
{
    public function __construct(private string $id, private ?string $throwOn = null)
    {
    }

    public function equals(mixed $object): bool
    {
        if (!$object instanceof self) {
            return false;
        }
        if ($this->throwOn === $object->id) {
            throw new RuntimeException('comparison unavailable');
        }

        return $this->id === $object->id;
    }

    public function hashValue(): string
    {
        return 'collision';
    }
}
