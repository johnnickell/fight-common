<?php

declare(strict_types=1);

namespace Fight\Common\Application\Attribute;

use Attribute;

/**
 * Class JsonBody
 *
 * Selects bounded JSON object input for an Action's Validation declaration.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class JsonBody
{
}
