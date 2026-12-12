<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Templating;

use Fight\Common\Application\Templating\Exception\DuplicateHelperException;
use Fight\Common\Application\Templating\Exception\TemplateNotFoundException;
use Fight\Common\Application\Templating\Exception\TemplatingException;
use Fight\Common\Application\Templating\TemplateEngine;
use Fight\Common\Application\Templating\TemplateHelper;
use Throwable;

/**
 * Class PhpEngine
 */
final class PhpEngine implements TemplateEngine
{
    /**
     * @var array<string, TemplateHelper>
     */
    private array $helpers = [];
    /**
     * @var array<string, string>
     */
    private array $cache = [];
    private ?string $parentTemplate = null;
    /**
     * @var array<string, string>
     */
    private array $blocks = [];
    /**
     * @var array<string, string>|null
     */
    private ?array $programmaticBlocks = null;
    /**
     * @var string[]
     */
    private array $openBlocks = [];
    /**
     * @var int[]
     */
    private array $blockBufferLevels = [];

    /**
     * Constructs PhpEngine
     *
     * @param string[] $paths
     * @param TemplateHelper[] $helpers
     *
     * @throws Throwable
     */
    public function __construct(private readonly array $paths, array $helpers = [])
    {
        foreach ($helpers as $helper) {
            $this->addHelper($helper);
        }
    }

    /**
     * Retrieves a helper
     *
     * @throws TemplatingException When the helper is not defined
     */
    public function get(string $name): TemplateHelper
    {
        if (!isset($this->helpers[$name])) {
            $message = sprintf('Template helper "%s" is not defined', $name);
            throw new TemplatingException($message);
        }

        return $this->helpers[$name];
    }

    /**
     * Checks if a helper is defined
     */
    public function has(string $name): bool
    {
        return isset($this->helpers[$name]);
    }

    /**
     * Encodes HTML content
     */
    public function escape(string $value): string
    {
        return htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
            false
        );
    }

    /**
     * Sets the parent of the current template
     */
    public function extends(string $template): void
    {
        $this->parentTemplate = $template;
    }

    /**
     * @inheritDoc
     */
    public function render(string $template, array $data = []): string
    {
        $previousBlocks = $this->blocks;
        $previousProgrammaticBlocks = $this->programmaticBlocks;
        $previousOpenBlocks = $this->openBlocks;
        $previousBlockBufferLevels = $this->blockBufferLevels;
        $previousParentTemplate = $this->parentTemplate;

        $this->programmaticBlocks ??= $previousBlocks;
        $this->blocks = $this->programmaticBlocks;
        $this->openBlocks = [];
        $this->blockBufferLevels = [];

        try {
            do {
                $this->parentTemplate = null;
                $output = $this->evaluate($this->loadTemplate($template), $data);
                $template = $this->parentTemplate;
            } while ($template !== null);

            return $output;
        } finally {
            $this->blocks = $previousBlocks;
            $this->programmaticBlocks = $previousProgrammaticBlocks;
            $this->openBlocks = $previousOpenBlocks;
            $this->blockBufferLevels = $previousBlockBufferLevels;
            $this->parentTemplate = $previousParentTemplate;
        }
    }

    /**
     * Starts a block
     *
     * @throws TemplatingException When the block is already started
     */
    public function startBlock(string $name): void
    {
        if (in_array($name, $this->openBlocks)) {
            $message = sprintf('Block "%s" is already started', $name);
            throw new TemplatingException($message);
        }

        $this->openBlocks[] = $name;
        $this->blocks[$name] ??= '';

        ob_start();
        ob_implicit_flush(false);
        $this->blockBufferLevels[] = ob_get_level();
    }

    /**
     * Ends a block
     *
     * @throws TemplatingException When there is no block started
     */
    public function endBlock(): void
    {
        if (!$this->openBlocks) {
            throw new TemplatingException('No block started');
        }

        $name = array_pop($this->openBlocks);
        $bufferLevel = array_pop($this->blockBufferLevels);

        $content = ob_get_level() < $bufferLevel ? false : ob_get_clean();

        if ($content === false) {
            throw new TemplatingException('Output buffering is not active');
        }

        if (empty($this->blocks[$name])) {
            $this->blocks[$name] = $content;
        }

        $this->outputContent($name);
    }

    /**
     * Checks if a block exists
     */
    public function hasBlock(string $name): bool
    {
        return isset($this->blocks[$name]);
    }

    /**
     * Sets block content
     */
    public function setContent(string $name, string $content): void
    {
        $this->blocks[$name] = $content;
    }

    /**
     * Retrieves block content
     */
    public function getContent(string $name, ?string $default = null): ?string
    {
        if (!isset($this->blocks[$name])) {
            return $default;
        }

        return $this->blocks[$name];
    }

    /**
     * @inheritDoc
     */
    public function exists(string $template): bool
    {
        $resolved = str_replace(':', DIRECTORY_SEPARATOR, $template);

        foreach ($this->paths as $path) {
            $file = $path.DIRECTORY_SEPARATOR.$resolved;
            if (is_file($file) && is_readable($file)) {
                $real = realpath($file);
                $realPath = realpath($path);
                if ($real !== false && $realPath !== false && str_starts_with($real, $realPath.DIRECTORY_SEPARATOR)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @inheritDoc
     */
    public function supports(string $template): bool
    {
        return pathinfo($template, PATHINFO_EXTENSION) === 'php';
    }

    /**
     * @inheritDoc
     */
    public function addHelper(TemplateHelper $helper): void
    {
        $name = $helper->getName();

        if (isset($this->helpers[$name])) {
            throw DuplicateHelperException::fromName($name);
        }

        $this->helpers[$name] = $helper;
    }

    /**
     * @inheritDoc
     */
    public function hasHelper(TemplateHelper $helper): bool
    {
        $name = $helper->getName();

        if (isset($this->helpers[$name])) {
            return true;
        }

        return false;
    }

    /**
     * Writes a block to the output buffer
     */
    public function outputContent(string $name, ?string $default = null): bool
    {
        if (!isset($this->blocks[$name])) {
            if ($default !== null) {
                echo $default;

                return true;
            }

            return false;
        }

        echo $this->blocks[$name];

        return true;
    }

    /**
     * Evaluates a PHP template
     *
     * @param string $file
     * @param array<string, mixed> $data
     *
     * @phpstan-impure
     *
     * @throws TemplatingException When data is not valid
     */
    private function evaluate(string $file, array $data = []): string
    {
        $evalFile = $file;
        $evalData = $data;
        unset($file, $data);

        if (isset($evalData['this'])) {
            throw new TemplatingException('Invalid data key: this');
        }

        extract($evalData, EXTR_SKIP);
        $evalData = null;

        ob_start();
        $bufferLevel = ob_get_level();
        try {
            require $evalFile;
            $content = $this->openBlocks || ob_get_level() !== $bufferLevel ? false : ob_get_clean();
        } finally {
            // Discard unclosed buffers without touching anything that predates this evaluation.
            while (ob_get_level() >= $bufferLevel && ob_end_clean()) {
            }
        }

        if ($content === false) {
            throw new TemplatingException('Output buffering is not active');
        }

        return $content;
    }

    /**
     * Loads the given template
     *
     * @throws TemplateNotFoundException
     */
    private function loadTemplate(string $template): string
    {
        if (!isset($this->cache[$template])) {
            $file = $this->getTemplatePath($template);
            $this->cache[$template] = $file;
        }

        return $this->cache[$template];
    }

    /**
     * Retrieves the absolute path to the template
     *
     * @throws TemplateNotFoundException When the template is not found
     */
    private function getTemplatePath(string $template): string
    {
        $resolved = str_replace(':', DIRECTORY_SEPARATOR, $template);

        foreach ($this->paths as $path) {
            $file = $path.DIRECTORY_SEPARATOR.$resolved;
            if (is_file($file) && is_readable($file)) {
                $real = realpath($file);
                $realPath = realpath($path);
                if ($real === false || $realPath === false || !str_starts_with($real, $realPath.DIRECTORY_SEPARATOR)) {
                    throw TemplateNotFoundException::fromName($template);
                }

                return $real;
            }
        }

        throw TemplateNotFoundException::fromName($template);
    }
}
