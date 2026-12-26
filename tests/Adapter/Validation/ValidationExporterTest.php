<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Validation;

use Fight\Common\Adapter\Validation\SchemaProjection;
use Fight\Common\Adapter\Validation\ValidationExporter;
use Fight\Test\Common\Fixture\Validation\ConfirmationAction;
use Fight\Test\Common\Fixture\Validation\LoginAction;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use RuntimeException;

#[CoversClass(ValidationExporter::class)]
#[UsesClass(SchemaProjection::class)]
final class ValidationExporterTest extends UnitTestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().'/validation-export-unit-'.bin2hex(random_bytes(8));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectory($this->root, 'validation-export-unit-');

        parent::tearDown();
    }

    public function test_that_export_replaces_the_complete_generation(): void
    {
        $directory = $this->root.'/storage/validations/';
        ValidationExporter::export([LoginAction::class], $directory);
        ValidationExporter::check([LoginAction::class], $directory);
        ValidationExporter::export([], $directory);
        ValidationExporter::check([], $directory);

        self::assertFileDoesNotExist($directory.'login.validations.json');
    }

    public function test_that_check_reports_missing_stale_and_extra_forms(): void
    {
        $directory = $this->root.'/validations';
        ValidationExporter::export([], $directory);
        file_put_contents($directory.'/login.validations.json', '{}');
        file_put_contents($directory.'/retired.validations.json', '{}');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'missing confirmation.validations.json, stale login.validations.json, extra retired.validations.json'
        );

        ValidationExporter::check([LoginAction::class, ConfirmationAction::class], $directory);
    }

    public function test_that_check_reports_an_absent_parent_without_creating_it(): void
    {
        $parent = $this->root.'/storage';
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Missing validation output directory');

        try {
            ValidationExporter::check([LoginAction::class], $parent.'/validations');
        } finally {
            self::assertDirectoryDoesNotExist($parent);
        }
    }

    public function test_that_check_reports_an_absent_generation_under_an_existing_parent(): void
    {
        $directory = $this->root.'/validations';
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Missing validation output directory');

        ValidationExporter::check([LoginAction::class], $directory);
    }

    public function test_that_export_rejects_non_dedicated_output(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Choose a dedicated validation output directory.');

        ValidationExporter::export([LoginAction::class], $this->root.'/.');
    }

    public function test_that_export_rejects_an_output_path_occupied_by_a_file(): void
    {
        $directory = $this->root.'/validations';
        file_put_contents($directory, 'keep me');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('must be a directory');

        try {
            ValidationExporter::export([LoginAction::class], $directory);
        } finally {
            self::assertSame('keep me', file_get_contents($directory));
        }
    }

    public function test_that_export_rejects_an_output_parent_occupied_by_a_file(): void
    {
        $parent = $this->root.'/storage';
        file_put_contents($parent, 'keep me');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot create validation output parent');

        try {
            ValidationExporter::export([LoginAction::class], $parent.'/validations');
        } finally {
            self::assertSame('keep me', file_get_contents($parent));
        }
    }

    public function test_that_export_preserves_existing_output_if_the_directory_contains_unrelated_files(): void
    {
        $directory = $this->root.'/validations';
        ValidationExporter::export([LoginAction::class], $directory);
        $previous = file_get_contents($directory.'/login.validations.json');
        file_put_contents($directory.'/README', 'keep me');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unexpected file');

        try {
            ValidationExporter::export([], $directory);
        } finally {
            self::assertSame($previous, file_get_contents($directory.'/login.validations.json'));
            self::assertSame('keep me', file_get_contents($directory.'/README'));
        }
    }
}
