<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Templating\Laravel;

use Fight\Common\Application\Templating\Exception\DuplicateHelperException;
use Fight\Common\Application\Templating\Exception\TemplateNotFoundException;
use Fight\Common\Application\Templating\Exception\TemplatingException;
use Fight\Common\Application\Templating\TemplateEngine;
use Fight\Common\Application\Templating\TemplateHelper;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\View\Factory;
use Illuminate\View\View;
use Illuminate\View\ViewName;
use Throwable;

/**
 * Class LaravelBladeTemplateEngine
 *
 * Renders Fight templates through Laravel Blade.
 */
final class LaravelBladeTemplateEngine implements TemplateEngine
{
    /**
     * @var array<string, TemplateHelper>
     */
    private array $helpers = [];
    private readonly ViewFactory $viewFactory;

    /**
     * Constructs LaravelBladeTemplateEngine
     */
    public function __construct(
        ViewFactory $view,
        private readonly string $templatesPath
    ) {
        $this->viewFactory = $view;
    }

    /**
     * @inheritDoc
     */
    public function render(string $template, array $data = []): string
    {
        $templatePath = $this->resolveTemplatePath($template);
        if ($templatePath === null) {
            throw TemplateNotFoundException::fromName($template);
        }

        try {
            if (!$this->viewFactory instanceof Factory) {
                return $this->viewFactory->file($templatePath, $data)->render();
            }

            // Select the engine by the requested suffix, but render only the verified canonical file.
            $view = new View(
                $this->viewFactory,
                $this->viewFactory->getEngineFromPath($this->templatesPath.'/'.$template),
                $this->viewName($template),
                $templatePath,
                $data
            );
            $this->viewFactory->callCreator($view);

            return $view->render();
        } catch (Throwable $throwable) {
            throw new TemplatingException($throwable->getMessage(), $throwable->getCode(), $throwable);
        }
    }

    /**
     * @inheritDoc
     */
    public function exists(string $template): bool
    {
        return $this->resolveTemplatePath($template) !== null;
    }

    /**
     * @inheritDoc
     */
    public function supports(string $template): bool
    {
        return str_ends_with($template, '.blade.php');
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
        $this->viewFactory->share($name, $helper);
    }

    /**
     * @inheritDoc
     */
    public function hasHelper(TemplateHelper $helper): bool
    {
        return isset($this->helpers[$helper->getName()]);
    }

    /**
     * Resolves a supported template file beneath the configured root
     */
    private function resolveTemplatePath(string $template): ?string
    {
        if (!$this->supports($template)) {
            return null;
        }

        $templatesPath = realpath($this->templatesPath);
        $templatePath = realpath($this->templatesPath.'/'.$template);
        if ($templatesPath === false || $templatePath === false || !is_file($templatePath)) {
            return null;
        }

        $templatesPrefix = rtrim($templatesPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        return str_starts_with($templatePath, $templatesPrefix) ? $templatePath : null;
    }

    /**
     * Returns the Laravel view name for a verified template
     */
    private function viewName(string $template): string
    {
        $name = substr($template, 0, -strlen('.blade.php'));

        return ViewName::normalize(str_replace(['/', '\\'], '.', $name));
    }
}
