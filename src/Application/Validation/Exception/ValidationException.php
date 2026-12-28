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
    private bool $publicRuleFailures = false;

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
     * Records failures attributed only to public declaration rules
     *
     * @param array<string, string[]> $errors
     *
     * @internal The message map still requires public schema projection
     */
    public static function fromPublicRuleErrors(array $errors): self
    {
        $exception = self::fromErrors($errors);
        $exception->publicRuleFailures = true;

        return $exception;
    }

    /**
     * Checks whether any private or custom validator contributed to this failure
     *
     * @internal The message map still requires public schema projection
     */
    public function hasOnlyPublicRuleFailures(): bool
    {
        return $this->publicRuleFailures;
    }
}
