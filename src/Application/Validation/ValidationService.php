<?php

declare(strict_types=1);

namespace Fight\Common\Application\Validation;

use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Validation\Data\ApplicationData;
use Fight\Common\Application\Validation\Data\InputData;
use Fight\Common\Application\Validation\Exception\ValidationException;
use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Utility\Validate;
use Fight\Common\Domain\Utility\VarPrinter;
use SensitiveParameter;

/**
 * Class ValidationService
 *
 * @phpstan-import-type ValidationRule from Validation
 */
final readonly class ValidationService
{
    private ValidationCoordinator $validationCoordinator;

    /**
     * Constructs ValidationService
     */
    public function __construct(?ValidationCoordinator $coordinator = null)
    {
        $this->validationCoordinator = $coordinator ?: new ValidationCoordinator();
    }

    /**
     * Performs validation and clears queued validators even when preparation fails
     *
     * @param array<string, mixed> $input
     * @param array<int, ValidationRule> $rules
     *
     * @throws ValidationException When validation fails
     */
    public function validate(
        array $input,
        array $rules,
        bool $trackPublicRuleFailures = false
    ): ApplicationData {
        try {
            $this->validateInput($input);
            $this->validateRules($rules);
            $publicRules = $this->addValidators($rules, $trackPublicRuleFailures);
            $validationResult = $this->validationCoordinator->validate(new InputData($input), $publicRules);

            if ($validationResult->isFailed()) {
                $errors = $validationResult->getErrors()->toArray();
                if ($validationResult->hasOnlyPublicRuleFailures()) {
                    throw ValidationException::fromPublicRuleErrors($errors);
                }

                throw ValidationException::fromErrors($errors);
            }

            return $validationResult->getData();
        } finally {
            $this->validationCoordinator->resetValidators();
        }
    }

    /**
     * Validates input containing only fields from the resolved declaration
     *
     * @phpstan-param array<array-key, mixed> $input
     * @throws InvalidInput|ValidationException When a field name is invalid or a declared rule fails
     */
    public function validateDeclared(#[SensitiveParameter] array $input, Validation $declaration): ApplicationData
    {
        $rules = $declaration->rules();
        $allowedFields = array_flip(array_column($rules, 'field'));
        if (array_diff_key($input, $allowedFields) !== [] || array_filter(array_keys($input), is_int(...)) !== []) {
            $this->validationCoordinator->resetValidators();
            throw new InvalidInput();
        }

        /**
         * @var array<string, mixed> $input
         */
        return $this->validate($input, $rules, $declaration->formName() !== null);
    }

    /**
     * Adds a custom validator
     */
    public function addValidator(Validator $validator): void
    {
        $this->validationCoordinator->addValidator($validator);
    }

    /**
     * Adds validators to the validation coordinator
     *
     * @param array<int, ValidationRule> $rules
     *
     * @return list<bool>
     * @throws DomainException When rules are formatted incorrectly
     */
    private function addValidators(array $rules, bool $trackPublicRuleFailures): array
    {
        $publicRules = [];
        foreach (RulesParser::parse($rules, $trackPublicRuleFailures) as $fieldName => $fieldRules) {
            foreach ($fieldRules as $rule) {
                $ruleType = $rule['type'];
                $ruleArguments = $rule['args'];
                $errorMessage = $rule['error'];

                $registrationMethod = sprintf('add%sValidation', $ruleType);
                $registrationArguments = array_merge([$fieldName, $errorMessage], $ruleArguments);

                call_user_func_array(
                    [$this->validationCoordinator, $registrationMethod],
                    $registrationArguments
                );
                if ($trackPublicRuleFailures) {
                    $publicRules[] = !($rule['serverOnly'] ?? false);
                }
            }
        }

        return $publicRules;
    }

    /**
     * Validates validation rules
     *
     * @param array<int, ValidationRule> $rules
     *
     * @throws DomainException When rules are formatted incorrectly
     */
    private function validateRules(array $rules): void
    {
        foreach ($rules as $rule) {
            if (!is_array($rule)) { // @phpstan-ignore function.alreadyNarrowedType
                $message = sprintf('Invalid rule definition: %s', VarPrinter::toString($rules));
                throw new DomainException($message);
            }

            // @phpstan-ignore isset.offset
            if (!isset($rule['field'])) {
                $message = sprintf('Field is required: %s', VarPrinter::toString($rule));
                throw new DomainException($message);
            }

            // @phpstan-ignore isset.offset
            if (!isset($rule['label'])) {
                $message = sprintf('Label is required: %s', VarPrinter::toString($rule));
                throw new DomainException($message);
            }

            // @phpstan-ignore isset.offset
            if (!isset($rule['rules'])) {
                $message = sprintf('Rules are required: %s', VarPrinter::toString($rule));
                throw new DomainException($message);
            }
        }
    }

    /**
     * Validates input data
     *
     * @param array<string, mixed> $input
     *
     * @throws DomainException When input is formatted incorrectly
     */
    private function validateInput(array $input): void
    {
        if (!Validate::isListOf(array_keys($input), 'string')) {
            $message = sprintf('Input keys should be strings: %s', VarPrinter::toString($input));
            throw new DomainException($message);
        }
    }
}
