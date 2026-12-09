<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Messaging\Symfony\Serializer\Fixture\Origin;

use Symfony\Component\Messenger\Stamp\StampInterface;

final readonly class LabelStamp implements StampInterface
{
    public function __construct(public string $label)
    {
    }
}
