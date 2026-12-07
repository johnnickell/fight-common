<?php

declare(strict_types=1);

namespace Fight\Test\Common\Application\Validation;

use ArgumentCountError;
use Error;
use Fight\Common\Application\Validation\Data\ApplicationData;
use Fight\Common\Application\Validation\Data\InputData;
use Fight\Common\Application\Validation\Exception\ValidationException;
use Fight\Common\Application\Validation\ValidationContext;
use Fight\Common\Application\Validation\ValidationCoordinator;
use Fight\Common\Application\Validation\ValidationService;
use Fight\Common\Application\Validation\Validator;
use Fight\Common\Domain\Exception\DomainException;
use Fight\Test\Common\Fixture\ValidationRuleExamples;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Throwable;

#[CoversClass(ValidationService::class)]
class ValidationServiceTest extends UnitTestCase
{
    public function test_that_constructing_without_coordinator_creates_one_internally(): void
    {
        $validationService = new ValidationService();

        $result = $validationService->validate(
            ['name' => 'Alice'],
            [['field' => 'name', 'label' => 'Name', 'rules' => 'alpha']]
        );

        self::assertInstanceOf(ApplicationData::class, $result);
        self::assertSame('Alice', $result->get('name'));
    }

    public function test_that_constructing_with_explicit_coordinator_uses_the_provided_instance(): void
    {
        $coordinator = new ValidationCoordinator();
        $coordinator->addValidator(new class implements Validator {
            public function validate(ValidationContext $context): bool
            {
                $context->addError('custom', 'From injected coordinator');

                return false;
            }
        });

        $validationService = new ValidationService($coordinator);

        $this->expectException(ValidationException::class);
        $validationService->validate([], []);
    }

    public function test_that_validate_returns_application_data_when_all_rules_pass(): void
    {
        $validationService = new ValidationService();

        $result = $validationService->validate(
            ['email' => 'user@example.com'],
            [['field' => 'email', 'label' => 'Email', 'rules' => 'email']]
        );

        self::assertInstanceOf(ApplicationData::class, $result);
        self::assertSame('user@example.com', $result->get('email'));
    }

    public function test_that_validate_returned_application_data_contains_all_input_values(): void
    {
        $validationService = new ValidationService();

        $result = $validationService->validate(
            ['name' => 'Alice', 'age' => 30],
            [['field' => 'name', 'label' => 'Name', 'rules' => 'alpha']]
        );

        self::assertSame('Alice', $result->get('name'));
        self::assertSame(30, $result->get('age'));
    }

    public function test_that_validate_throws_validation_exception_when_rules_fail(): void
    {
        $validationService = new ValidationService();

        $this->expectException(ValidationException::class);

        $validationService->validate(
            ['email' => 'not-an-email'],
            [['field' => 'email', 'label' => 'Email', 'rules' => 'email']]
        );
    }

    public function test_that_validate_throws_validation_exception_with_correct_field_errors(): void
    {
        $validationService = new ValidationService();

        try {
            $validationService->validate(
                ['email' => 'not-an-email'],
                [['field' => 'email', 'label' => 'Email', 'rules' => 'required|email']]
            );
            self::fail('Expected ValidationException was not thrown');
        } catch (ValidationException $validationException) {
            $errors = $validationException->getErrors();
            self::assertArrayHasKey('email', $errors);
        }
    }

    public function test_that_add_validator_registers_a_custom_validator_implementation(): void
    {
        $validationService = new ValidationService();
        $validationService->addValidator(new class implements Validator {
            public function validate(ValidationContext $context): bool
            {
                $context->addError('custom', 'Custom validator failed');

                return false;
            }
        });

        $this->expectException(ValidationException::class);

        $validationService->validate(
            ['name' => 'Alice'],
            [['field' => 'name', 'label' => 'Name', 'rules' => 'alpha']]
        );
    }

    #[TestWith([RuntimeException::class])]
    #[TestWith([Error::class])]
    public function test_that_validator_failure_preserves_throwable_and_isolates_service_reuse(string $failureClass): void
    {
        $coordinator = new ValidationCoordinator();
        $validationService = new ValidationService($coordinator);
        $cause = new Error('Original cause');
        $failure = new $failureClass('Validator failed', 31, $cause);
        $throwing = $this->mock(Validator::class);
        $throwing->shouldReceive('validate')->once()->andThrow($failure);
        $skipped = $this->mock(Validator::class);
        $skipped->shouldNotReceive('validate');
        $coordinator->addRequiredValidation('missing', 'Old error');
        $validationService->addValidator($throwing);
        $validationService->addValidator($skipped);

        try {
            $validationService->validate([], [['field' => 'old', 'label' => 'Old', 'rules' => 'required']]);
            self::fail('Expected validator failure');
        } catch (Throwable $caught) {
            self::assertSame($failure, $caught);
            self::assertSame(31, $caught->getCode());
            self::assertSame($cause, $caught->getPrevious());
        }

        self::assertSame(['new' => 'input'], $validationService->validate(['new' => 'input'], [])->toArray());
        self::assertTrue($coordinator->validate(new InputData([]))->isPassed());

        $custom = $this->mock(Validator::class);
        $custom->shouldReceive('validate')->once()->andReturn(true);
        $coordinator->addValidator($custom);
        self::assertSame(
            ['email' => 'new@example.com'],
            $validationService->validate(
                ['email' => 'new@example.com'],
                [['field' => 'email', 'label' => 'Email', 'rules' => 'required|email']]
            )->toArray()
        );
        self::assertSame([], $validationService->validate([], [])->toArray());
    }

    #[DataProvider('preparationFailures')]
    public function test_that_preparation_failure_discards_queued_work(
        array $input,
        array $rules,
        string $failureClass,
        string $message
    ): void {
        $coordinator = new ValidationCoordinator();
        $validationService = new ValidationService($coordinator);
        $skipped = $this->mock(Validator::class);
        $skipped->shouldNotReceive('validate');
        $validationService->addValidator($skipped);
        $coordinator->addRequiredValidation('old', 'Old error');

        $caught = null;
        try {
            $validationService->validate($input, $rules);
        } catch (Throwable $failure) {
            $caught = $failure;
        }

        self::assertInstanceOf($failureClass, $caught);
        self::assertStringContainsString($message, $caught->getMessage());
        self::assertSame(['fresh' => 'value'], $validationService->validate(['fresh' => 'value'], [])->toArray());
        self::assertTrue($coordinator->validate(new InputData([]))->isPassed());

        // The injected coordinator must still be the service's registration boundary.
        $coordinator->addRequiredValidation('current', 'Current error');
        try {
            $validationService->validate([], []);
            self::fail('Expected current validation error');
        } catch (ValidationException $failure) {
            self::assertSame(['current' => ['Current error']], $failure->getErrors());
        }
        self::assertSame([], $validationService->validate([], [])->toArray());
    }

    public static function preparationFailures(): iterable
    {
        yield 'input keys' => [[0 => 'value'], [], DomainException::class, 'Input keys should be strings'];
        yield 'rule shape' => [[], [['field' => 'old']], DomainException::class, 'Label is required'];
        yield 'rule parsing' => [
            [],
            [['field' => 'old', 'label' => 'Old', 'rules' => 'required|unknown']],
            DomainException::class,
            'Unsupported rule name: unknown'
        ];
        yield 'partial registration' => [
            [],
            [[
                'field' => 'prepared',
                'label' => 'Prepared',
                'rules' => 'required|type',
                'errors' => ['type' => 'Invalid type']
            ]],
            ArgumentCountError::class,
            'ValidationCoordinator::addTypeValidation()'
        ];
    }

    public function test_that_partial_rule_registration_is_discarded_after_preparation_failure(): void
    {
        $validationService = new ValidationService();
        try {
            $validationService->validate([], [[
                'field' => 'prepared',
                'label' => 'Prepared',
                'rules' => 'required|type',
                'errors' => ['type' => 'Invalid type']
            ]]);
            self::fail('Expected missing type argument');
        } catch (ArgumentCountError $failure) {
            self::assertStringContainsString('ValidationCoordinator::addTypeValidation()', $failure->getMessage());
        }

        // The preceding required rule was registered before addTypeValidation rejected its arguments.
        self::assertSame([], $validationService->validate([], [])->toArray());
    }

    public function test_that_normal_service_results_and_errors_remain_isolated_on_reuse(): void
    {
        $validationService = new ValidationService();
        $rules = [['field' => 'email', 'label' => 'Email', 'rules' => 'required|email']];

        self::assertSame(
            ['email' => 'user@example.com', 'extra' => 42],
            $validationService->validate(['email' => 'user@example.com', 'extra' => 42], $rules)->toArray()
        );
        self::assertSame([], $validationService->validate([], [])->toArray());

        $coordinator = new ValidationCoordinator();
        $coordinator->addNotBlankValidation('email', 'Email cannot be blank');
        $coordinator->addEmailValidation('email', 'Email must be valid');
        $coordinator->addRequiredValidation('name', 'Name is required');
        $validationService = new ValidationService($coordinator);
        try {
            $validationService->validate(['email' => ''], []);
            self::fail('Expected accumulated validation errors');
        } catch (ValidationException $failure) {
            self::assertSame([
                'email' => ['Email cannot be blank', 'Email must be valid'],
                'name' => ['Name is required']
            ], $failure->getErrors());
        }

        self::assertSame([], $validationService->validate([], [])->toArray());
        try {
            $validationService->validate([], [['field' => 'new', 'label' => 'New', 'rules' => 'required']]);
            self::fail('Expected only the newly registered rule');
        } catch (ValidationException $failure) {
            self::assertSame(['new' => ['New is required']], $failure->getErrors());
        }
    }

    #[DataProvider('ruleExamples')]
    public function test_that_convenience_and_parsed_rules_retain_expected_results(
        string $type,
        string $rule,
        array $args,
        array $passing,
        array $failing
    ): void {
        $coordinator = new ValidationCoordinator();
        $method = 'add'.$type.'Validation';
        $coordinator->$method('value', 'Value rejected', ...$args);
        $result = $coordinator->validate(new InputData($passing));
        self::assertTrue($result->isPassed());
        self::assertSame($passing, $result->getData()->toArray());

        $coordinator->$method('value', 'Value rejected', ...$args);
        self::assertSame(
            ['value' => ['Value rejected']],
            $coordinator->validate(new InputData($failing))->getErrors()->toArray()
        );
        self::assertTrue($coordinator->validate(new InputData([]))->isPassed());

        $validationService = new ValidationService($coordinator);
        $ruleName = explode('[', $rule)[0];
        $rules = [[
            'field' => 'value', 'label' => 'Value', 'rules' => $rule,
            'errors' => [$ruleName => '%s rejected']
        ]];
        self::assertSame($passing, $validationService->validate($passing, $rules)->toArray());
        try {
            $validationService->validate($failing, $rules);
            self::fail('Expected declared validation error');
        } catch (ValidationException $failure) {
            self::assertSame(['value' => ['Value rejected']], $failure->getErrors());
        }
        self::assertSame([], $validationService->validate([], [])->toArray());
    }

    public static function ruleExamples(): iterable
    {
        yield from ValidationRuleExamples::cases();
    }

    #[TestWith(['equals', 'Equals', true])]
    #[TestWith(['same', 'Same', true])]
    #[TestWith(['not_equals', 'NotEquals', false])]
    #[TestWith(['not_same', 'NotSame', false])]
    public function test_that_cross_field_missing_values_preserve_negation_semantics(
        string $rule,
        string $type,
        bool $passed
    ): void {
        foreach ([[], ['value' => null], ['other' => null]] as $input) {
            $coordinator = new ValidationCoordinator();
            $method = 'add'.$type.'Validation';
            $coordinator->$method('value', 'Comparison failed', 'other');
            $result = $coordinator->validate(new InputData($input));
            self::assertSame($passed, $result->isPassed());
            if (!$passed) {
                self::assertSame(['value' => ['Comparison failed']], $result->getErrors()->toArray());
            }

            $validationService = new ValidationService($coordinator);
            $rules = [[
                'field' => 'value', 'label' => 'Value', 'rules' => $rule.'[other]',
                'errors' => [$rule => 'Comparison failed']
            ]];
            try {
                $data = $validationService->validate($input, $rules);
                self::assertTrue($passed);
                self::assertSame($input, $data->toArray());
            } catch (ValidationException $failure) {
                self::assertFalse($passed);
                self::assertSame(['value' => ['Comparison failed']], $failure->getErrors());
            }
        }
    }

    public function test_that_validate_rejects_a_missing_field_when_required_follows_match(): void
    {
        $validationService = new ValidationService();
        $rules = [['field' => 'color', 'label' => 'Color', 'rules' => 'match[/^(red|blue)$/]|required']];

        try {
            $validationService->validate([], $rules);
            self::fail('Expected the missing color to be rejected');
        } catch (ValidationException $failure) {
            self::assertSame(['color' => ['Color is required']], $failure->getErrors());
        }
    }

    public function test_that_validate_accepts_an_identical_match_literal_in_a_later_list_rule(): void
    {
        $validationService = new ValidationService();
        $input = ['value' => 'match[/x/]'];
        $rules = [['field' => 'value', 'label' => 'Value', 'rules' => 'match[/x/]|required|in_list[match[/x/],y]']];

        self::assertSame($input, $validationService->validate($input, $rules)->toArray());
    }

    #[TestWith(['/^(red|email[0-9])$/', 'email3'])]
    #[TestWith(['/^(red|blue)$(?# ]|note[)/', 'red'])]
    #[TestWith(['/^red$(?# ]|min_length[3]|note[)/', 'red'])]
    #[TestWith(['/^red$(?# ]|note[)/', 'red'])]
    #[TestWith(['#^(red\\#|blue)$#i', 'RED#'])]
    #[TestWith(['{^(r{1}|blue)$}i', 'R'])]
    public function test_that_validate_accepts_rule_like_text_in_a_regex(string $pattern, string $value): void
    {
        $validationService = new ValidationService();
        $input = ['value' => $value];
        $rules = [['field' => 'value', 'label' => 'Value', 'rules' => 'match['.$pattern.']|required']];

        self::assertSame($input, $validationService->validate($input, $rules)->toArray());
    }

    #[TestWith(['/^(red|email[0-9])$/', 'emailX'])]
    #[TestWith(['/^(red|blue)$(?# ]|note[)/', 'green'])]
    public function test_that_validate_reports_only_the_match_error_when_a_regex_with_rule_like_text_fails(
        string $pattern,
        string $value
    ): void {
        $validationService = new ValidationService();
        $rules = [['field' => 'value', 'label' => 'Value', 'rules' => 'match['.$pattern.']|required']];

        try {
            $validationService->validate(['value' => $value], $rules);
            self::fail('Expected the value to fail the match rule');
        } catch (ValidationException $failure) {
            self::assertSame([
                'value' => ['Value must match the regular expression "'.$pattern.'"']
            ], $failure->getErrors());
        }
    }

    public function test_that_validate_accepts_a_value_matching_both_patterns(): void
    {
        $input = ['value' => 'red'];
        $rules = [['field' => 'value', 'label' => 'Value', 'rules' => 'match[/red/]|match[/^(red|blue)$/]|required']];

        self::assertSame($input, (new ValidationService())->validate($input, $rules)->toArray());
    }

    #[TestWith([[], ['Value is required']])]
    #[TestWith([['value' => 'redder'], ['Value must match the regular expression "/^(red|blue)$/"']])]
    #[TestWith([['value' => 'blue'], ['Value must match the regular expression "/red/"']])]
    public function test_that_validate_reports_errors_for_repeated_match_rules(array $input, array $errors): void
    {
        $rules = [['field' => 'value', 'label' => 'Value', 'rules' => 'match[/red/]|match[/^(red|blue)$/]|required']];

        try {
            (new ValidationService())->validate($input, $rules);
            self::fail('Expected the value to fail validation');
        } catch (ValidationException $failure) {
            self::assertSame(['value' => $errors], $failure->getErrors());
        }
    }

    public function test_that_validate_preserves_the_order_of_multiple_match_and_length_errors(): void
    {
        $rules = [[
            'field' => 'value', 'label' => 'Value',
            'rules' => 'match[/first/]|min_length[10]|match[/second/]|max_length[2]'
        ]];

        try {
            (new ValidationService())->validate(['value' => 'no!'], $rules);
            self::fail('Expected ordered length and pattern errors');
        } catch (ValidationException $failure) {
            self::assertSame(['value' => [
                'Value must contain no less than 10 characters',
                'Value must match the regular expression "/second/"',
                'Value must contain no more than 2 characters',
                'Value must match the regular expression "/first/"'
            ]], $failure->getErrors());
        }
    }

    #[TestWith(['/y,z'])]
    #[TestWith(['/y/,z'])]
    #[TestWith(['/y[,z'])]
    #[TestWith(['/'])]
    #[TestWith(['z,/'])]
    public function test_that_validate_reports_list_and_match_errors_for_a_malformed_pattern(string $listValues): void
    {
        $rules = [[
            'field' => 'value', 'label' => 'Value',
            'rules' => 'match[/x]|in_list['.$listValues.']|required'
        ]];
        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $warnings[] = [$severity, $message];

            return true;
        }, E_WARNING);

        try {
            (new ValidationService())->validate(['value' => 'u'], $rules);
            self::fail('Expected separate list and pattern errors');
        } catch (ValidationException $failure) {
            self::assertSame(['value' => [
                'Value must be one of ['.$listValues.']',
                'Value must match the regular expression "/x"'
            ]], $failure->getErrors());
        } finally {
            restore_error_handler();
        }

        self::assertSame([[E_WARNING, "preg_match(): No ending delimiter '/' found"]], $warnings);
    }

    #[TestWith(['/x', '|in_list[/y,z]|required', ['Value must be one of [/y,z]']])]
    #[TestWith(['/x', '|in_list[/y[,z]|required', ['Value must be one of [/y[,z]']])]
    #[TestWith(['/x', '|match[/red/]', ['Value must match the regular expression "/red/"']])]
    #[TestWith(['|x', '', []])]
    #[TestWith(['|x', '|in_list[/y,z]|required', ['Value must be one of [/y,z]']])]
    #[TestWith(['|^u$|', '|required', []])]
    #[TestWith(['|[u]|', '|required', []])]
    public function test_that_validate_preserves_bracketed_rules_after_match(
        string $pattern,
        string $successorRules,
        array $successorErrors
    ): void {
        $rules = [[
            'field' => 'value', 'label' => 'Value',
            'rules' => 'match['.$pattern.']|min_length[3]'.$successorRules
        ]];
        $errors = ['Value must contain no less than 3 characters', ...$successorErrors];
        $expectedWarnings = [];
        if ($pattern === '/x' || $pattern === '|x') {
            $errors[] = 'Value must match the regular expression "'.$pattern.'"';
            $expectedWarnings[] = [E_WARNING, "preg_match(): No ending delimiter '".$pattern[0]."' found"];
        }
        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $warnings[] = [$severity, $message];

            return true;
        }, E_WARNING);

        try {
            (new ValidationService())->validate(['value' => 'u'], $rules);
            self::fail('Expected at least the length error');
        } catch (ValidationException $failure) {
            self::assertSame([['value' => $errors], $expectedWarnings], [$failure->getErrors(), $warnings]);
        } finally {
            restore_error_handler();
        }
    }

    #[TestWith(['match[|x]', ['value' => 'u'], ['Value must match the regular expression "|x"'], '|'])]
    #[TestWith([
        'match[|x]|required|min_length[3]',
        ['value' => 'u'],
        ['Value must contain no less than 3 characters', 'Value must match the regular expression "|x"'],
        '|'
    ])]
    #[TestWith(['required|min_length[3]|match[|x]', [], ['Value is required'], null])]
    #[TestWith(['match[|x]|required|min_length[3]', [], ['Value is required'], null])]
    #[TestWith([
        'match[/^(red|blue)$]|min_length[3]',
        ['value' => 'u'],
        ['Value must contain no less than 3 characters', 'Value must match the regular expression "/^(red|blue)$"'],
        '/'
    ])]
    #[TestWith(['required|min_length[3]|match[/^(red|blue)$]', [], ['Value is required'], null])]
    #[TestWith([
        'match[/^(red|blue)$]|min_length[3]|match[/red/]',
        ['value' => 'u'],
        [
            'Value must contain no less than 3 characters',
            'Value must match the regular expression "/red/"',
            'Value must match the regular expression "/^(red|blue)$"'
        ],
        '/'
    ])]
    #[TestWith([
        'match[/^(red|blue)$]|min_length[3]|in_list[/y[,z]|required',
        ['value' => 'u'],
        [
            'Value must contain no less than 3 characters',
            'Value must be one of [/y[,z]',
            'Value must match the regular expression "/^(red|blue)$"'
        ],
        '/'
    ])]
    #[TestWith(['match[/[x]|required', [], ['Value is required'], null])]
    #[TestWith(['match[/^[a-z]|blue$]|required', [], ['Value is required'], null])]
    #[TestWith(['match[/[|]]|required', ['value' => 'u'], ['Value must match the regular expression "/[|]"'], '/'])]
    #[TestWith([
        'match[/^[[:digit:]|]|blue$]|not_blank',
        ['value' => ''],
        ['Value cannot be blank', 'Value must match the regular expression "/^[[:digit:]|]|blue$"'],
        '/'
    ])]
    #[TestWith(['match[/red\\]|blue]', ['value' => 'u'], ['Value must match the regular expression "/red\\]|blue"'], '/'])]
    #[TestWith([
        'match[/red\\|blue]]|min_length[3]',
        ['value' => 'u'],
        ['Value must contain no less than 3 characters', 'Value must match the regular expression "/red\\|blue]"'],
        '/'
    ])]
    #[TestWith([
        'match[/red|blue\\]|min_length[3]',
        ['value' => 'u'],
        ['Value must contain no less than 3 characters', 'Value must match the regular expression "/red|blue\\"'],
        '/'
    ])]
    #[TestWith(['required|match[/red|blue\\]', [], ['Value is required'], null])]
    #[TestWith(['match[/red|blue\\]|required', [], ['Value is required'], null])]
    #[TestWith([
        'match[/^(red\\]|blue)$/]|min_length[3]',
        ['value' => 'u'],
        ['Value must contain no less than 3 characters', 'Value must match the regular expression "/^(red\\]|blue)$/"'],
        null
    ])]
    #[TestWith(['match[/^(red|blue)\\]|required|in_list[z,/]', [], ['Value is required'], null])]
    #[TestWith([
        'match[/^(red|blue)\\]|min_length[3]|in_list[z,/]',
        ['value' => 'u'],
        [
            'Value must contain no less than 3 characters',
            'Value must be one of [z,/]',
            'Value must match the regular expression "/^(red|blue)\\"'
        ],
        '/'
    ])]
    #[TestWith([
        'match[/^(red|blue)\\]|min_length[3]|in_list[z,y]',
        ['value' => 'u'],
        [
            'Value must contain no less than 3 characters',
            'Value must be one of [z,y]',
            'Value must match the regular expression "/^(red|blue)\\"'
        ],
        '/'
    ])]
    #[TestWith([
        'match[/^(red|blue)\\]|in_list[z]/]|min_length[3]|required',
        ['value' => 'u'],
        [
            'Value must contain no less than 3 characters',
            'Value must match the regular expression "/^(red|blue)\\]|in_list[z]/"'
        ],
        null
    ])]
    public function test_that_validate_preserves_errors_at_match_argument_boundaries(
        string $rules,
        array $input,
        array $errors,
        ?string $missingDelimiter
    ): void {
        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $warnings[] = [$severity, $message];

            return true;
        }, E_WARNING);

        try {
            (new ValidationService())->validate($input, [['field' => 'value', 'label' => 'Value', 'rules' => $rules]]);
            self::fail('Expected structured field errors');
        } catch (ValidationException $failure) {
            self::assertSame(['value' => $errors], $failure->getErrors());
        } finally {
            restore_error_handler();
        }

        self::assertSame(
            $missingDelimiter === null ? [] : [[E_WARNING, "preg_match(): No ending delimiter '$missingDelimiter' found"]],
            $warnings
        );
    }

    #[TestWith([
        'match[red|blue]|min_length[3]',
        ['value' => 'u'],
        ['Value must contain no less than 3 characters', 'Value must match the regular expression "red|blue"']
    ])]
    #[TestWith(['required|min_length[3]|match[red|blue]', [], ['Value is required']])]
    #[TestWith(['match[7|blue]|required', [], ['Value is required']])]
    #[TestWith(['match[7|blue]|required', ['value' => 'u'], ['Value must match the regular expression "7|blue"']])]
    #[TestWith(['match[\\red|blue]', ['value' => 'u'], ['Value must match the regular expression "\\red|blue"']])]
    #[TestWith([
        'match[red[a-z]|blue]|min_length[3]',
        ['value' => 'u'],
        ['Value must contain no less than 3 characters', 'Value must match the regular expression "red[a-z]|blue"']
    ])]
    #[TestWith([
        'match[red|blue\\]|min_length[3]',
        ['value' => 'u'],
        ['Value must contain no less than 3 characters', 'Value must match the regular expression "red|blue\\"']
    ])]
    public function test_that_validate_preserves_errors_for_a_match_with_an_invalid_opening_delimiter(
        string $rules,
        array $input,
        array $errors
    ): void {
        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $warnings[] = [$severity, $message];

            return true;
        }, E_WARNING);

        try {
            (new ValidationService())->validate($input, [['field' => 'value', 'label' => 'Value', 'rules' => $rules]]);
            self::fail('Expected structured field errors');
        } catch (ValidationException $failure) {
            self::assertSame(['value' => $errors], $failure->getErrors());
        } finally {
            restore_error_handler();
        }

        self::assertSame($input === [] ? [] : [[
            E_WARNING,
            'preg_match(): Delimiter must not be alphanumeric, backslash, or NUL byte'
        ]], $warnings);
    }

    public function test_that_parsed_errors_preserve_field_grouping_regex_order_and_custom_formats(): void
    {
        $coordinator = new ValidationCoordinator();
        $coordinator->addRequiredValidation(fieldName: 'custom', errorMessage: 'Custom first');
        $validationService = new ValidationService($coordinator);
        $rules = [
            [
                'field' => 'value', 'label' => 'Value',
                'rules' => 'match[/^(red|blue)$/]|min_length[5]',
                'errors' => ['match' => '%s pattern %s', 'min_length' => '%s length %s']
            ],
            ['field' => 'other', 'label' => 'Other', 'rules' => 'required'],
            ['field' => 'value', 'label' => 'Value', 'rules' => 'not_blank']
        ];
        try {
            $validationService->validate(['value' => ''], $rules);
            self::fail('Expected accumulated errors');
        } catch (ValidationException $failure) {
            self::assertSame([
                'custom' => ['Custom first'],
                'value' => ['Value length 5', 'Value pattern /^(red|blue)$/', 'Value cannot be blank'],
                'other' => ['Other is required']
            ], $failure->getErrors());
        }
        self::assertSame([], $validationService->validate([], [])->toArray());
    }

    public function test_that_validate_rejects_an_unsupported_rule_name(): void
    {
        $validationService = new ValidationService();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Unsupported rule name: unknown');

        $validationService->validate(
            ['name' => 'Alice'],
            [['field' => 'name', 'label' => 'Name', 'rules' => 'unknown']]
        );
    }

    public function test_that_validate_throws_domain_exception_when_rule_entry_is_not_an_array(): void
    {
        $validationService = new ValidationService();

        $this->expectException(DomainException::class);

        $validationService->validate([], ['not-an-array']);
    }

    public function test_that_validate_throws_domain_exception_when_rule_is_missing_field_key(): void
    {
        $validationService = new ValidationService();

        $this->expectException(DomainException::class);

        $validationService->validate(
            [],
            [['label' => 'Name', 'rules' => 'required']]
        );
    }

    public function test_that_validate_throws_domain_exception_when_rule_is_missing_label_key(): void
    {
        $validationService = new ValidationService();

        $this->expectException(DomainException::class);

        $validationService->validate(
            [],
            [['field' => 'name', 'rules' => 'required']]
        );
    }

    public function test_that_validate_throws_domain_exception_when_rule_is_missing_rules_key(): void
    {
        $validationService = new ValidationService();

        $this->expectException(DomainException::class);

        $validationService->validate(
            [],
            [['field' => 'name', 'label' => 'Name']]
        );
    }

    public function test_that_validate_throws_domain_exception_when_rule_field_value_is_not_a_string(): void
    {
        $validationService = new ValidationService();

        $this->expectException(DomainException::class);

        $validationService->validate(
            ['name' => 'Alice'],
            [['field' => 123, 'label' => 'Name', 'rules' => 'alpha']]
        );
    }

    public function test_that_validate_throws_domain_exception_when_input_has_non_string_key(): void
    {
        $validationService = new ValidationService();

        $this->expectException(DomainException::class);

        $validationService->validate([0 => 'value'], []);
    }
}
