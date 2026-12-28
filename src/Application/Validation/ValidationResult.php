<?php

declare(strict_types=1);

namespace Fight\Common\Application\Validation;

use Fight\Common\Application\Validation\Data\ApplicationData;
use Fight\Common\Application\Validation\Data\ErrorData;
use Fight\Common\Domain\Exception\MethodCallException;

/**
 * Class ValidationResult
 */
final class ValidationResult
{
    public const string PASSED = 'passed';
    public const string FAILED = 'failed';

    private ?ApplicationData $applicationData = null;
    private ?ErrorData $errorData = null;

    /**
     * Constructs ValidationResult
     */
    private function __construct(private readonly string $state, private readonly bool $publicFailures = false)
    {
    }

    /**
     * Creates ValidationResult for passed state
     */
    public static function passed(ApplicationData $applicationData): static
    {
        $result = new static(static::PASSED);
        $result->applicationData = $applicationData;

        return $result;
    }

    /**
     * Creates ValidationResult for failed state
     */
    public static function failed(ErrorData $errorData, bool $publicFailures = false): static
    {
        $result = new static(static::FAILED, $publicFailures);
        $result->errorData = $errorData;

        return $result;
    }

    /**
     * Checks if validation passed
     */
    public function isPassed(): bool
    {
        return $this->state === static::PASSED;
    }

    /**
     * Checks if validation failed
     */
    public function isFailed(): bool
    {
        return $this->state === static::FAILED;
    }

    /**
     * Checks whether all failures came from public declaration rules
     *
     * @internal The presenter must still apply its public schema policy
     */
    public function hasOnlyPublicRuleFailures(): bool
    {
        return $this->publicFailures;
    }

    /**
     * Retrieves the validated application data
     *
     * @throws MethodCallException When the validation state is not passed
     */
    public function getData(): ApplicationData
    {
        if ($this->state !== static::PASSED) {
            throw new MethodCallException('Data not available for the current state');
        }

        return $this->applicationData;
    }

    /**
     * Retrieves the validation error data
     *
     * @throws MethodCallException When the validation state is not failed
     */
    public function getErrors(): ErrorData
    {
        if ($this->state !== static::FAILED) {
            throw new MethodCallException('Errors not available for the current state');
        }

        return $this->errorData;
    }
}
