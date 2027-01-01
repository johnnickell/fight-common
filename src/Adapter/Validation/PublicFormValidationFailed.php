<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Validation;

use Fight\Common\Application\Validation\Exception\ValidationException;

/**
 * Class PublicFormValidationFailed
 *
 * @deprecated Use ValidationException field errors for declared submission feedback.
 */
final class PublicFormValidationFailed extends ValidationException
{
}
