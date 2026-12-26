<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Validation;

use Fight\Common\Adapter\Validation\SchemaProjection;
use Fight\Common\Application\Attribute\Validation;
use Fight\Test\Common\Fixture\Validation\ConfirmationAction;
use Fight\Test\Common\Fixture\Validation\LoginAction;
use Fight\Test\Common\Fixture\Validation\UnpublishedAction;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * Class SchemaProjectionTest
 */
#[CoversClass(SchemaProjection::class)]
final class SchemaProjectionTest extends UnitTestCase
{
    /**
     * Tests that projection retains qualified rules and joins comparison dependencies from actual Actions
     */
    public function test_that_projection_uses_names_rules_messages_and_dependencies_from_php(): void
    {
        $files = SchemaProjection::generate([ConfirmationAction::class, LoginAction::class]);
        self::assertSame(['confirmation.validations.json', 'login.validations.json'], array_keys($files));

        /** @var array{schema_version: int, revision: string, form_name: string, fields: array<string, mixed>} $login */
        $login = json_decode($files['login.validations.json'], true, 16, JSON_THROW_ON_ERROR);
        self::assertSame(1, $login['schema_version']);
        self::assertSame('login', $login['form_name']);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $login['revision']);
        self::assertSame([
            'email'    => ['client_field' => 'email', 'rules' => [
                ['type' => 'Required', 'args' => [], 'message' => 'Email is required', 'depends_on' => []],
                ['type' => 'Type', 'args' => ['string'], 'message' => 'Email must be a value of type: string',
                    'depends_on' => []],
                ['type' => 'MinLength', 'args' => ['1'], 'message' => 'Email must contain no less than 1 characters',
                    'depends_on' => []],
                ['type' => 'MaxLength', 'args' => ['254'], 'message' => 'Email must contain no more than 254 characters',
                    'depends_on' => []]
            ]],
            'password' => ['client_field' => 'password', 'rules' => [
                ['type' => 'Required', 'args' => [], 'message' => 'Password is required', 'depends_on' => []],
                ['type' => 'Type', 'args' => ['string'], 'message' => 'Password must be a value of type: string',
                    'depends_on' => []]
            ]]
        ], $login['fields']);

        /** @var array{revision: string, fields: array<string, array<string, mixed>>} $confirmation */
        $confirmation = json_decode($files['confirmation.validations.json'], true, 16, JSON_THROW_ON_ERROR);
        self::assertSame($login['revision'], $confirmation['revision']);
        self::assertSame([
            'client_field' => 'passwordConfirmation',
            'rules'        => [[
                'type'       => 'Same',
                'args'       => ['password'],
                'message'    => 'Passwords must match.',
                'depends_on' => ['password']
            ]]
        ], $confirmation['fields']['password_confirmation']);
    }

    /**
     * Tests that unnamed methods create no output
     */
    public function test_that_projection_ignores_unnamed_methods(): void
    {
        self::assertSame([], SchemaProjection::generate([UnpublishedAction::class]));
    }

    /**
     * Tests that duplicate names identify the ambiguous form
     */
    public function test_that_projection_rejects_a_second_definition_of_the_same_name(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Duplicate public form name "login".');

        SchemaProjection::generate([LoginAction::class, LoginAction::class]);
    }

    /**
     * Tests that unintended public rules fail export with an actionable reason
     *
     * @param class-string $action
     */
    #[DataProvider('invalidDeclarations')]
    public function test_that_projection_reports_invalid_declarations(string $action, string $reason): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($reason);

        SchemaProjection::generate([$action]);
    }

    /**
     * Supplies declarations incompatible with the public form contract
     *
     * @phpstan-return iterable<string, array{class-string, string}>
     */
    public static function invalidDeclarations(): iterable
    {
        yield 'Bad-Name' => [InvalidNameAction::class, 'Invalid public form name'];
        yield 'unknown_rule' => [UnknownRuleAction::class, 'Invalid rules for public form "unknown_rule": Unsupported rule name: unknown'];
        yield 'empty_form' => [ServerOnlyAction::class, 'requires 1–64 public fields'];
        yield 'invalid_field' => [InvalidFieldAction::class, 'Invalid public field "Code"'];
        yield 'ambiguous_field' => [AmbiguousFieldAction::class, 'Ambiguous client field names'];
        yield 'rule_limit' => [RuleLimitAction::class, 'requires 1–16 rules'];
        yield 'unsupported_type' => [UnsupportedTypeAction::class, 'Unsupported public rule "Type" or arguments on "unsupported_type.code"'];
        yield 'unsupported_length' => [UnsupportedLengthAction::class, 'Unsupported public rule "MinLength"'];
        yield 'unsupported_rule' => [UnsupportedRuleAction::class, 'Unsupported public rule "Email"'];
        yield 'missing_peer' => [MissingPeerAction::class, 'Unsupported public rule "Same"'];
        yield 'plain_text' => [PlainTextAction::class, 'needs a short plain-text message'];
    }
}

/**
 * Class InvalidNameAction
 */
final class InvalidNameAction
{
    /**
     * Handles the fixture request
     */
    #[Validation(formName: 'Bad-Name', rules: [
        ['field' => 'code', 'label' => 'Input', 'rules' => 'required']
    ])]
    public function handle(): void
    {
    }
}

/**
 * Class UnknownRuleAction
 */
final class UnknownRuleAction
{
    /**
     * Handles the fixture request
     */
    #[Validation(formName: 'unknown_rule', rules: [
        ['field' => 'code', 'label' => 'Input', 'rules' => 'required|unknown']
    ])]
    public function handle(): void
    {
    }
}

/**
 * Class ServerOnlyAction
 */
final class ServerOnlyAction
{
    /**
     * Handles the fixture request
     */
    #[Validation(formName: 'empty_form', rules: [
        ['field' => 'code', 'label' => 'Input', 'rules' => 'required', 'serverOnly' => true]
    ])]
    public function handle(): void
    {
    }
}

/**
 * Class InvalidFieldAction
 */
final class InvalidFieldAction
{
    /**
     * Handles the fixture request
     */
    #[Validation(formName: 'invalid_field', rules: [
        ['field' => 'Code', 'label' => 'Input', 'rules' => 'required']
    ])]
    public function handle(): void
    {
    }
}

/**
 * Class AmbiguousFieldAction
 */
final class AmbiguousFieldAction
{
    /**
     * Handles the fixture request
     */
    #[Validation(formName: 'ambiguous_field', rules: [
        ['field' => 'pass_word', 'label' => 'Input', 'rules' => 'required'],
        ['field' => 'pass__word', 'label' => 'Input', 'rules' => 'required']
    ])]
    public function handle(): void
    {
    }
}

/**
 * Class RuleLimitAction
 */
final class RuleLimitAction
{
    /**
     * Handles the fixture request
     */
    #[Validation(formName: 'rule_limit', rules: [
        ['field' => 'code', 'label' => 'Input', 'rules' => 'required|required|required|required|required|required|required|required|required|required|required|required|required|required|required|required|required']
    ])]
    public function handle(): void
    {
    }
}

/**
 * Class UnsupportedTypeAction
 */
final class UnsupportedTypeAction
{
    /**
     * Handles the fixture request
     */
    #[Validation(formName: 'unsupported_type', rules: [
        ['field' => 'code', 'label' => 'Input', 'rules' => 'type[bool]']
    ])]
    public function handle(): void
    {
    }
}

/**
 * Class UnsupportedLengthAction
 */
final class UnsupportedLengthAction
{
    /**
     * Handles the fixture request
     */
    #[Validation(formName: 'unsupported_length', rules: [
        ['field' => 'code', 'label' => 'Input', 'rules' => 'min_length[-1]']
    ])]
    public function handle(): void
    {
    }
}

/**
 * Class UnsupportedRuleAction
 */
final class UnsupportedRuleAction
{
    /**
     * Handles the fixture request
     */
    #[Validation(formName: 'unsupported_rule', rules: [
        ['field' => 'code', 'label' => 'Input', 'rules' => 'email']
    ])]
    public function handle(): void
    {
    }
}

/**
 * Class MissingPeerAction
 */
final class MissingPeerAction
{
    /**
     * Handles the fixture request
     */
    #[Validation(formName: 'missing_peer', rules: [
        ['field' => 'confirm_code', 'label' => 'Input', 'rules' => 'same[code]'],
        ['field' => 'code', 'label' => 'Input', 'rules' => 'required', 'serverOnly' => true]
    ])]
    public function handle(): void
    {
    }
}

/**
 * Class PlainTextAction
 */
final class PlainTextAction
{
    /**
     * Handles the fixture request
     */
    #[Validation(formName: 'plain_text', rules: [
        ['field' => 'code', 'label' => 'Input', 'rules' => 'required', 'errors' => ['required' => '<Enter code>']]
    ])]
    public function handle(): void
    {
    }
}
