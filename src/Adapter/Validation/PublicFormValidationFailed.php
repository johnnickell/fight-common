<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Validation;

use Fight\Common\Application\Validation\Exception\ValidationException;

/**
 * Class PublicFormValidationFailed
 *
 * A named form failed only public rules with browser-safe field messages.
 */
final class PublicFormValidationFailed extends ValidationException
{
}
