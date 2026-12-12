<?php

declare(strict_types=1);

namespace Fight\Common\Application\Mcp\Subscription;

function hrtime(bool $asNumber): int
{
    return 1000000000;
}

function time(): int
{
    return 100;
}
