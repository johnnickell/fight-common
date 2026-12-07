<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Templating;

use RuntimeException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Fight\Common\Adapter\Templating\PhpEngine;
use Fight\Common\Application\Templating\Exception\DuplicateHelperException;
use Fight\Common\Application\Templating\Exception\TemplateNotFoundException;
use Fight\Common\Application\Templating\Exception\TemplatingException;
use Fight\Common\Application\Templating\TemplateHelper;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PhpEngine::class)]
class PhpEngineTest extends UnitTestCase
{
    private string $templateDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->templateDir = sys_get_temp_dir() . '/php_engine_test_' . bin2hex(random_bytes(8));
        mkdir($this->templateDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $dirIterator = new RecursiveDirectoryIterator($this->templateDir, RecursiveDirectoryIterator::SKIP_DOTS);
        $files = new RecursiveIteratorIterator($dirIterator, RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getRealPath()) : unlink($file->getRealPath());
        }

        rmdir($this->templateDir);
        parent::tearDown();
    }

    private function createTemplate(string $name, string $content): string
    {
        $path = $this->templateDir . '/' . $name;
        file_put_contents($path, $content);
        return $path;
    }

    public function test_that_render_returns_evaluated_template(): void
    {
        $this->createTemplate('hello.php', 'Hello <?= $name ?>');
        $engine = new PhpEngine([$this->templateDir]);

        $result = $engine->render('hello.php', ['name' => 'World']);

        self::assertSame('Hello World', $result);
    }

    public function test_that_render_throws_template_not_found_exception(): void
    {
        $engine = new PhpEngine([$this->templateDir]);

        $this->expectException(TemplateNotFoundException::class);

        $engine->render('missing.php');
    }

    public function test_that_render_caches_loaded_template(): void
    {
        $this->createTemplate('cached.php', 'cached');
        $engine = new PhpEngine([$this->templateDir]);

        $first = $engine->render('cached.php');
        $second = $engine->render('cached.php');

        self::assertSame('cached', $first);
        self::assertSame('cached', $second);
    }

    public function test_that_independent_renders_can_define_the_same_block(): void
    {
        $this->createTemplate(
            'page.php',
            '<?php $this->startBlock("content"); ?><?= $message ?><?php $this->endBlock(); ?>'
        );
        $engine = new PhpEngine([$this->templateDir]);

        self::assertSame('first', $engine->render('page.php', ['message' => 'first']));
        self::assertSame('second', $engine->render('page.php', ['message' => 'second']));
    }

    public function test_that_template_inheritance_renders_parent_structure(): void
    {
        $this->createTemplate('layout.php', '<html><?php $this->outputContent(\'content\') ?></html>');
        $this->createTemplate('child.php', '<?php $this->extends(\'layout.php\') ?><?php $this->startBlock(\'content\') ?>Hello<?php $this->endBlock() ?>');
        $engine = new PhpEngine([$this->templateDir]);

        $result = $engine->render('child.php');

        self::assertSame('<html>Hello</html>', $result);
    }

    public function test_that_inheritance_shares_blocks_only_within_one_render(): void
    {
        $this->createTemplate('base.php', '[<?php $this->outputContent("content"); ?>]');
        $this->createTemplate('middle.php', <<<'PHP'
            <?php $this->extends('base.php'); ?>
            <?php $this->startBlock('content'); ?>default<?php $this->endBlock(); ?>
            PHP);
        $this->createTemplate('child.php', <<<'PHP'
            <?php $this->extends('middle.php'); ?>
            <?php $this->startBlock('content'); ?>child<?php $this->endBlock(); ?>
            PHP);
        $engine = new PhpEngine([$this->templateDir]);

        self::assertSame('[child]', $engine->render('child.php'));
        self::assertSame('[default]', $engine->render('middle.php'));
    }

    public function test_that_render_preserves_programmatic_blocks(): void
    {
        $this->createTemplate('page.php', <<<'PHP'
            <?php $this->outputContent('preset'); ?>
            <?php $this->setContent('preset', 'local'); ?>
            <?php $this->outputContent('preset'); ?>
            PHP);
        $engine = new PhpEngine([$this->templateDir]);
        $engine->setContent('preset', 'caller');
        $levelBefore = ob_get_level();
        ob_start();
        try {
            $engine->startBlock('capture');
            echo $engine->render('page.php');
            $engine->endBlock();

            self::assertSame('callerlocal', ob_get_contents());
            self::assertSame('callerlocal', $engine->getContent('capture'));
            self::assertSame('caller', $engine->getContent('preset'));
        } finally {
            while (ob_get_level() > $levelBefore) {
                ob_end_clean();
            }
        }
    }

    public function test_that_nested_render_does_not_change_outer_render_state(): void
    {
        $this->createTemplate('layout.php', '[<?php $this->outputContent("content"); ?>]');
        $this->createTemplate('inner.php', '<?php $this->outputContent("content", "inner"); ?>');
        $this->createTemplate('outer.php', <<<'PHP'
            <?php $this->extends('layout.php'); ?>
            <?php $this->startBlock('content'); ?>outer:<?= $this->render('inner.php') ?><?php $this->endBlock(); ?>
            PHP);
        $engine = new PhpEngine([$this->templateDir]);

        self::assertSame('[outer:inner]', $engine->render('outer.php'));
    }

    public function test_that_template_inheritance_discards_child_body(): void
    {
        $this->createTemplate('layout.php', '<<?php $this->outputContent(\'body\') ?>>');
        $this->createTemplate('child.php', '<?php $this->extends(\'layout.php\') ?>ignored<?php $this->startBlock(\'body\') ?>inner<?php $this->endBlock() ?>');
        $engine = new PhpEngine([$this->templateDir]);

        $result = $engine->render('child.php');

        self::assertSame('<inner>', $result);
    }

    public function test_that_output_buffer_is_cleaned_on_exception_during_render(): void
    {
        $this->createTemplate('throws.php', '<?php throw new \RuntimeException(\'template error\') ?>');
        $engine = new PhpEngine([$this->templateDir]);

        $levelBefore = ob_get_level();

        try {
            $engine->render('throws.php');
        } catch (RuntimeException) {
        }

        self::assertSame($levelBefore, ob_get_level());
    }

    public function test_that_render_recovers_from_exception_with_open_blocks(): void
    {
        $this->createTemplate('child.php', '<?php $this->extends("throws.php"); $this->setContent("content", "child"); ?>');
        $this->createTemplate('throws.php', <<<'PHP'
            <?php
            $this->startBlock('content');
            echo 'discard content';
            $this->startBlock('nested');
            echo 'discard nested';
            throw new \RuntimeException('template error');
            PHP);
        $this->createTemplate('next.php', '<?php $this->startBlock("content"); ?>fresh<?php $this->endBlock(); ?>');
        $engine = new PhpEngine([$this->templateDir]);
        $levelBefore = ob_get_level();
        ob_start();
        $callerLevel = ob_get_level();

        try {
            echo 'caller output';
            try {
                $engine->render('child.php');
                self::fail('Expected the template exception');
            } catch (RuntimeException $exception) {
                self::assertSame('template error', $exception->getMessage());
            }

            self::assertSame($callerLevel, ob_get_level());
            self::assertFalse($engine->hasBlock('nested'));
            self::assertSame('fresh', $engine->render('next.php'));
            self::assertSame('caller output', ob_get_contents());
        } finally {
            while (ob_get_level() > $levelBefore) {
                ob_end_clean();
            }
        }
    }

    public function test_that_render_rejects_an_unfinished_block(): void
    {
        $this->createTemplate('unfinished.php', '<?php $this->startBlock("content"); ?>unfinished');
        $engine = new PhpEngine([$this->templateDir]);
        $levelBefore = ob_get_level();

        $this->expectException(TemplatingException::class);

        try {
            $engine->render('unfinished.php');
        } finally {
            self::assertSame($levelBefore, ob_get_level());
        }
    }

    public function test_that_render_throws_when_its_output_buffer_is_not_active(): void
    {
        $this->createTemplate('closes-buffer.php', '<?php ob_end_clean(); ?>');
        $engine = new PhpEngine([$this->templateDir]);
        $levelBefore = ob_get_level();

        ob_start();
        $callerLevel = ob_get_level();

        try {
            try {
                $engine->render('closes-buffer.php');
                self::fail('Expected the lost output buffer to be reported');
            } catch (TemplatingException $exception) {
                self::assertSame('Output buffering is not active', $exception->getMessage());
            }

            self::assertSame($callerLevel, ob_get_level());
        } finally {
            while (ob_get_level() > $levelBefore) {
                ob_end_clean();
            }
        }
    }

    public function test_that_path_traversal_via_dot_dot_is_rejected(): void
    {
        $outsideFile = sys_get_temp_dir() . '/php_engine_outside_' . bin2hex(random_bytes(8)) . '.php';
        file_put_contents($outsideFile, 'leaked');
        $traversal = '../' . basename($outsideFile);

        $engine = new PhpEngine([$this->templateDir]);

        try {
            $this->expectException(TemplateNotFoundException::class);

            $engine->render($traversal);
        } finally {
            unlink($outsideFile);
        }
    }

    public function test_that_exists_returns_false_for_path_traversal(): void
    {
        $outsideFile = sys_get_temp_dir() . '/php_engine_outside2_' . bin2hex(random_bytes(8)) . '.php';
        file_put_contents($outsideFile, 'leaked');
        $traversal = '../' . basename($outsideFile);

        $engine = new PhpEngine([$this->templateDir]);

        try {
            self::assertFalse($engine->exists($traversal));
        } finally {
            unlink($outsideFile);
        }
    }

    public function test_that_escape_html_encodes_special_chars(): void
    {
        $engine = new PhpEngine([$this->templateDir]);

        $result = $engine->escape('<script>alert("xss")</script>');

        self::assertSame('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $result);
    }

    public function test_that_exists_returns_true_when_template_file_exists(): void
    {
        $this->createTemplate('exists.php', 'exists');
        $engine = new PhpEngine([$this->templateDir]);

        self::assertTrue($engine->exists('exists.php'));
    }

    public function test_that_exists_returns_false_when_template_not_found(): void
    {
        $engine = new PhpEngine([$this->templateDir]);

        self::assertFalse($engine->exists('nonexistent.php'));
    }

    public function test_that_supports_returns_true_for_php_extension(): void
    {
        $engine = new PhpEngine([$this->templateDir]);

        self::assertTrue($engine->supports('template.php'));
    }

    public function test_that_supports_returns_false_for_non_php_extension(): void
    {
        $engine = new PhpEngine([$this->templateDir]);

        self::assertFalse($engine->supports('template.twig'));
        self::assertFalse($engine->supports('template.html'));
    }

    public function test_that_add_helper_stores_and_retrieves_helper(): void
    {
        $helper = new class implements TemplateHelper {
            public function getName(): string { return 'test'; }
        };

        $engine = new PhpEngine([$this->templateDir], [$helper]);

        self::assertTrue($engine->has('test'));
        self::assertSame($helper, $engine->get('test'));
    }

    public function test_that_add_helper_throws_on_duplicate(): void
    {
        $helper = new class implements TemplateHelper {
            public function getName(): string { return 'dup'; }
        };

        $engine = new PhpEngine([$this->templateDir], [$helper]);

        $this->expectException(DuplicateHelperException::class);

        $engine->addHelper($helper);
    }

    public function test_that_get_throws_when_helper_not_defined(): void
    {
        $engine = new PhpEngine([$this->templateDir]);

        $this->expectException(TemplatingException::class);
        $this->expectExceptionMessage('Template helper "missing" is not defined');

        $engine->get('missing');
    }

    public function test_that_has_helper_returns_false_for_unknown(): void
    {
        $engine = new PhpEngine([$this->templateDir]);

        self::assertFalse($engine->has('unknown'));
    }

    public function test_that_has_helper_returns_false_for_unregistered(): void
    {
        $helper = new class implements TemplateHelper {
            public function getName(): string { return 'no'; }
        };

        $engine = new PhpEngine([$this->templateDir]);

        self::assertFalse($engine->hasHelper($helper));
    }

    public function test_that_start_block_and_end_block_capture_content(): void
    {
        $engine = new PhpEngine([$this->templateDir]);

        ob_start();
        $engine->startBlock('content');
        echo 'block content';
        $engine->endBlock();
        ob_end_clean();

        self::assertTrue($engine->hasBlock('content'));
        self::assertSame('block content', $engine->getContent('content'));
    }

    public function test_that_start_block_throws_when_already_started(): void
    {
        $engine = new PhpEngine([$this->templateDir]);
        $levelBefore = ob_get_level();
        $engine->startBlock('content');

        $this->expectException(TemplatingException::class);
        $this->expectExceptionMessage('Block "content" is already started');

        try {
            $engine->startBlock('content');
        } finally {
            while (ob_get_level() > $levelBefore) {
                ob_end_clean();
            }
        }
    }

    public function test_that_end_block_throws_when_no_block_started(): void
    {
        $engine = new PhpEngine([$this->templateDir]);

        $this->expectException(TemplatingException::class);
        $this->expectExceptionMessage('No block started');

        $engine->endBlock();
    }

    public function test_that_end_block_throws_when_its_output_buffer_is_not_active(): void
    {
        $engine = new PhpEngine([$this->templateDir]);
        $levelBefore = ob_get_level();

        ob_start();
        $callerLevel = ob_get_level();

        try {
            $engine->startBlock('content');
            ob_end_clean();

            try {
                $engine->endBlock();
                self::fail('Expected the lost output buffer to be reported');
            } catch (TemplatingException $exception) {
                self::assertSame('Output buffering is not active', $exception->getMessage());
            }

            self::assertSame($callerLevel, ob_get_level());
        } finally {
            while (ob_get_level() > $levelBefore) {
                ob_end_clean();
            }
        }
    }

    public function test_that_set_content_sets_block_content(): void
    {
        $engine = new PhpEngine([$this->templateDir]);

        $engine->setContent('sidebar', 'sidebar content');

        self::assertTrue($engine->hasBlock('sidebar'));
        self::assertSame('sidebar content', $engine->getContent('sidebar'));
    }

    public function test_that_get_content_returns_default_when_block_not_found(): void
    {
        $engine = new PhpEngine([$this->templateDir]);

        self::assertNull($engine->getContent('missing'));
        self::assertSame('default', $engine->getContent('missing', 'default'));
    }

    public function test_that_output_content_echoes_block_content(): void
    {
        $engine = new PhpEngine([$this->templateDir]);
        $engine->setContent('test', 'echoed content');

        ob_start();
        $result = $engine->outputContent('test');
        $output = ob_get_clean();

        self::assertTrue($result);
        self::assertSame('echoed content', $output);
    }

    public function test_that_output_content_echoes_default_when_block_not_found(): void
    {
        $engine = new PhpEngine([$this->templateDir]);

        ob_start();
        $result = $engine->outputContent('missing', 'default output');
        $output = ob_get_clean();

        self::assertTrue($result);
        self::assertSame('default output', $output);
    }

    public function test_that_output_content_returns_false_when_block_not_found_and_no_default(): void
    {
        $engine = new PhpEngine([$this->templateDir]);

        ob_start();
        $result = $engine->outputContent('missing');
        ob_end_clean();

        self::assertFalse($result);
    }

    public function test_that_has_helper_returns_true_when_helper_registered(): void
    {
        $helper = new class implements TemplateHelper {
            public function getName(): string { return 'registered'; }
        };

        $engine = new PhpEngine([$this->templateDir], [$helper]);

        self::assertTrue($engine->hasHelper($helper));
    }

    public function test_that_end_block_overwrites_only_first_block_content(): void
    {
        $engine = new PhpEngine([$this->templateDir]);

        ob_start();
        $engine->startBlock('content');
        echo 'first';
        $engine->endBlock();

        $engine->startBlock('content');
        echo 'second';
        $engine->endBlock();
        ob_end_clean();

        self::assertSame('first', $engine->getContent('content'));
    }

    public function test_that_render_exposes_data_to_template(): void
    {
        $this->createTemplate('data.php', '<?= json_encode($items) ?>');
        $engine = new PhpEngine([$this->templateDir]);

        $result = $engine->render('data.php', ['items' => ['a', 'b']]);

        self::assertSame('["a","b"]', $result);
    }

    public function test_that_evaluate_throws_for_invalid_this_key(): void
    {
        $this->createTemplate('bad.php', 'nothing');
        $engine = new PhpEngine([$this->templateDir]);

        $this->expectException(TemplatingException::class);
        $this->expectExceptionMessage('Invalid data key: this');

        $engine->render('bad.php', ['this' => 'bad']);
    }

    public function test_that_template_with_colon_separator_is_resolved(): void
    {
        mkdir($this->templateDir . '/sub');
        file_put_contents($this->templateDir . '/sub/template.php', 'nested');
        $engine = new PhpEngine([$this->templateDir]);

        $result = $engine->render('sub:template.php');

        self::assertSame('nested', $result);
    }

    public function test_that_construct_with_helpers_adds_them(): void
    {
        $helper = new class implements TemplateHelper {
            public function getName(): string { return 'helper1'; }
        };

        $engine = new PhpEngine([$this->templateDir], [$helper]);

        self::assertTrue($engine->has('helper1'));
    }
}
