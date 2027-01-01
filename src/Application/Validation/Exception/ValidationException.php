<?php

declare(strict_types=1);

namespace Fight\Common\Application\Validation\Exception;

use Fight\Common\Domain\Exception\ValidationException as BaseException;

/**
 * Class ValidationException
 *
 * @phpstan-consistent-constructor
 */
class ValidationException extends BaseException
{
    /**
     * Creates instance from validation errors
     *
     * @param array<string, string[]> $errors
     */
    public static function fromErrors(array $errors): static
    {
        $message = 'Validation Failed';

        return new static($errors, $message);
    }

    /**
     * Creates an ordinary validation exception without classifying its errors
     *
     * @param array<string, string[]> $errors
     *
     * @deprecated Use fromErrors() instead.
     */
    public static function fromPublicRuleErrors(array $errors): self
    {
        return self::fromErrors($errors);
    }

    /**
     * Returns false because failure visibility is no longer tracked
     *
     * @deprecated Do not use this method to decide whether to present field errors.
     */
    public function hasOnlyPublicRuleFailures(): bool
    {
        return false;
    }
}
