<?php

declare(strict_types=1);

namespace Fight\Common\Application\Attribute;

use Attribute;

/**
 * Class Validation
 *
 * @phpstan-type ValidationRule array{
 *     field: string, label: string, rules: string, errors?: array<string, string>, serverOnly?: bool
 * }
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Validation
{
     /**
      * Constructs Validation
      *
      * @param string|null $formName
      * @param array<int, ValidationRule> $rules
      */
    public function __construct(
        private ?string $formName = null,
        private array $rules = []
    ) {
    }

    /**
     * Retrieves the form name
     */
    public function formName(): ?string
    {
        return $this->formName;
    }

    /**
     * Retrieves the rules
     *
     * @return array<int, ValidationRule>
     */
    public function rules(): array
    {
        return $this->rules;
    }
}
