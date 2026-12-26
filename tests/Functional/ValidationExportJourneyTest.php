<?php

declare(strict_types=1);

namespace Fight\Test\Common\Functional;

use Fight\Common\Adapter\Validation\ValidationExporter;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Validation\Exception\ValidationException;
use Fight\Common\Application\Validation\RulesParser;
use Fight\Common\Application\Validation\ValidationService;
use Fight\Test\Common\Fixture\Validation\ConfirmationAction;
use Fight\Test\Common\Fixture\Validation\LoginAction;
use Fight\Test\Common\Fixture\Validation\UnpublishedAction;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use ReflectionMethod;
use RuntimeException;

/**
 * Class ValidationExportJourneyTest
 */
#[CoversNothing]
final class ValidationExportJourneyTest extends UnitTestCase
{
    /**
     * Tests export and check using real Action attributes and a private output directory
     */
    public function test_that_named_actions_export_one_current_generation(): void
    {
        $root = sys_get_temp_dir().'/validation-export-'.bin2hex(random_bytes(8));
        $directory = $root.'/storage/validations';
        $loginFile = $directory.'/login.validations.json';
        $confirmationFile = $directory.'/confirmation.validations.json';
        $actions = [LoginAction::class, ConfirmationAction::class, UnpublishedAction::class];

        mkdir($root);
        try {
            ValidationExporter::export($actions, $directory);
            $first = [file_get_contents($loginFile), file_get_contents($confirmationFile)];
            self::assertIsString($first[1]);
            $schema = json_decode($first[1], true, 16, JSON_THROW_ON_ERROR);
            $actionMethod = new ReflectionMethod(ConfirmationAction::class, 'handle');
            $validation = $actionMethod->getAttributes(Validation::class)[0]->newInstance();
            $sameRule = RulesParser::parse($validation->rules())['password_confirmation'][0];
            self::assertSame([
                'type'       => $sameRule['type'],
                'args'       => $sameRule['args'],
                'message'    => $sameRule['error'],
                'depends_on' => ['password']
            ], $schema['fields']['password_confirmation']['rules'][0]);
            ValidationExporter::check(array_reverse($actions), $directory);
            ValidationExporter::export(array_reverse($actions), $directory);
            self::assertSame($first, [file_get_contents($loginFile), file_get_contents($confirmationFile)]);

            try {
                ValidationExporter::export([LoginAction::class, LoginAction::class], $directory);
                self::fail('Duplicate forms must fail before replacing output.');
            } catch (RuntimeException $exception) {
                self::assertSame('Duplicate public form name "login".', $exception->getMessage());
            }
            self::assertSame($first, [file_get_contents($loginFile), file_get_contents($confirmationFile)]);

            try {
                ValidationExporter::check([LoginAction::class], $directory);
                self::fail('Removing a form must invalidate the generation.');
            } catch (RuntimeException $exception) {
                self::assertSame(
                    'Validation output differs: stale login.validations.json, extra confirmation.validations.json.'.' Run export.',
                    $exception->getMessage()
                );
            }
            self::assertSame($first, [file_get_contents($loginFile), file_get_contents($confirmationFile)]);

            ValidationExporter::export([LoginAction::class], $directory);
            ValidationExporter::check([LoginAction::class], $directory);
            self::assertFileDoesNotExist($confirmationFile);
        } finally {
            $this->removeTemporaryDirectory($root, 'validation-export-');
        }
    }

    /**
     * Tests that private login rules still apply and comparison messages come from the server parser
     */
    public function test_that_server_validation_is_independent_of_publication(): void
    {
        $login = (new ReflectionMethod(LoginAction::class, 'handle'))->getAttributes(Validation::class)[0]->newInstance();
        $service = new ValidationService();
        $input = ['email' => 'jane@example.test', 'password' => 'example-password', 'remember' => false];
        $service->validate($input, $login->rules());

        try {
            $service->validate(['email' => 'invalid'] + $input, $login->rules());
            self::fail('Email format validation must still run on the server.');
        } catch (ValidationException $exception) {
            self::assertSame(['email' => ['Email must be a valid email address']], $exception->getErrors());
        }

        $method = new ReflectionMethod(ConfirmationAction::class, 'handle');
        $confirmation = $method->getAttributes(Validation::class)[0]->newInstance();
        $expected = RulesParser::parse($confirmation->rules())['password_confirmation'][0]['error'];

        $this->expectException(ValidationException::class);
        try {
            $service->validate([
                'password'              => 'example-password',
                'password_confirmation' => 'different-password',
                'reset_token'           => 'test-only'
            ], $confirmation->rules());
        } catch (ValidationException $exception) {
            self::assertSame(['password_confirmation' => [$expected]], $exception->getErrors());

            throw $exception;
        }
    }
}
