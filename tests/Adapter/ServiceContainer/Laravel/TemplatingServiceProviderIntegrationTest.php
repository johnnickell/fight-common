<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\ServiceContainer\Laravel;

use Fight\Common\Adapter\Http\Laravel\JSendResponse;
use Fight\Common\Adapter\Templating\Laravel\LaravelBladeTemplateEngine;
use Fight\Common\Adapter\Messaging\Handler\CommandMessageHandler;
use Fight\Common\Adapter\Messaging\Handler\EventMessageHandler;
use Fight\Common\Adapter\ServiceContainer\Laravel\TemplatingServiceProvider;
use Fight\Common\Application\Auth\Security\PasswordHasher;
use Fight\Common\Application\Auth\Security\PasswordValidator;
use Fight\Common\Application\Cache\Cache;
use Fight\Common\Application\Cache\MutableCache;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Application\Routing\UrlGenerator;
use Fight\Common\Application\Templating\Exception\TemplateNotFoundException;
use Fight\Common\Application\Templating\TemplateEngine;
use Fight\Common\Application\Templating\TemplateHelper;
use Fight\Test\Common\TestCase\UnitTestCase;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\Engines\CompilerEngine;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Engines\PhpEngine;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;
use Illuminate\View\View;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
final class TemplatingServiceProviderIntegrationTest extends UnitTestCase
{
    private string $templatesDirectory;
    private string $compiledTemplatesDirectory;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->templatesDirectory = sys_get_temp_dir().'/laravel-provider-templates-'.bin2hex(random_bytes(8));
        $this->compiledTemplatesDirectory = sys_get_temp_dir().'/laravel-provider-compiled-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->templatesDirectory));
        self::assertTrue(mkdir($this->compiledTemplatesDirectory));
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->removeTemporaryDirectory($this->templatesDirectory, 'laravel-provider-templates-');
        $this->removeTemporaryDirectory($this->compiledTemplatesDirectory, 'laravel-provider-compiled-');

        parent::tearDown();
    }

    public function test_that_templating_provider_binds_only_templating_in_a_booted_real_laravel_application(): void
    {
        $application = new Application(__DIR__);
        $application->instance('view', $this->viewFactory());
        $application->instance('fight.templates_path', $this->templatesDirectory);
        $application->register(TemplatingServiceProvider::class);
        $application->boot();

        self::assertTrue($application->bound(TemplateEngine::class));
        self::assertFalse($application->bound(PasswordHasher::class));
        self::assertFalse($application->bound(PasswordValidator::class));
        self::assertFalse($application->bound(Cache::class));
        self::assertFalse($application->bound(MutableCache::class));
        self::assertFalse($application->bound(JSendResponse::class));
        self::assertFalse($application->bound(UrlGenerator::class));
        self::assertFalse($application->bound(CommandMessageHandler::class));
        self::assertFalse($application->bound(EventMessageHandler::class));
        self::assertFalse($application->bound(TransactionalUnitOfWork::class));
        self::assertFalse($application->bound('db'));
        self::assertFalse($application->bound('db.connection'));
        self::assertTrue($application->bound('router'));
        self::assertFalse($application->resolved('router'));
        self::assertFalse($application->bound('mailer'));
        self::assertFalse($application->bound('queue'));
        self::assertInstanceOf(LaravelBladeTemplateEngine::class, $application->make(TemplateEngine::class));
    }

    public function test_that_blade_renders_the_configured_file_without_changing_laravel_view_order(): void
    {
        $otherViewsDirectory = $this->compiledTemplatesDirectory.'/other-views';
        self::assertTrue(mkdir($otherViewsDirectory));
        self::assertIsInt(file_put_contents($otherViewsDirectory.'/greeting.blade.php', 'Laravel greeting'));
        self::assertIsInt(file_put_contents($otherViewsDirectory.'/other.blade.php', 'Another Laravel view'));
        self::assertIsInt(file_put_contents(
            $this->templatesDirectory.'/greeting.blade.php',
            'Fight greeting: {{ $name }} ({{ $fight_helper->getName() }})'
        ));

        $viewFactory = $this->viewFactory($otherViewsDirectory, $this->templatesDirectory);
        $application = new Application(__DIR__);
        $application->instance('view', $viewFactory);
        $application->instance('fight.templates_path', $this->templatesDirectory);
        $application->register(TemplatingServiceProvider::class);
        $application->boot();

        $engine = $application->make(TemplateEngine::class);
        $helper = $this->mock(TemplateHelper::class);
        $helper->allows('getName')->andReturn('fight_helper');
        $engine->addHelper($helper);

        self::assertSame('Fight greeting: Ada (fight_helper)', $engine->render('greeting.blade.php', ['name' => 'Ada']));
        self::assertSame('Laravel greeting', $viewFactory->make('greeting')->render());
        self::assertSame('Another Laravel view', $viewFactory->make('other')->render());
        self::assertFalse($engine->exists('other.blade.php'));
        $this->expectException(TemplateNotFoundException::class);
        $engine->render('other.blade.php');
    }

    public function test_that_blade_runs_the_named_creator_before_the_composer(): void
    {
        self::assertIsInt(file_put_contents(
            $this->templatesDirectory.'/greeting.blade.php',
            '{{ $greeting }}'
        ));

        $viewFactory = $this->viewFactory();
        $viewFactory->creator('greeting', static function (View $view): void {
            $view->with('greeting', 'Hello');
        });
        $viewFactory->composer('greeting', static function (View $view): void {
            $view->with('greeting', $view->getData()['greeting'].' Ada');
        });
        $engine = new LaravelBladeTemplateEngine($viewFactory, $this->templatesDirectory);

        self::assertSame('Hello Ada', $engine->render('greeting.blade.php', ['greeting' => 'Fallback']));
    }

    public function test_that_blade_compiles_an_alias_for_a_file_in_the_same_root(): void
    {
        self::assertIsInt(file_put_contents($this->templatesDirectory.'/shared.php', 'Hello {{ $name }}'));
        self::assertTrue(symlink('shared.php', $this->templatesDirectory.'/greeting.blade.php'));
        $engine = new LaravelBladeTemplateEngine($this->viewFactory(), $this->templatesDirectory);

        self::assertTrue($engine->exists('greeting.blade.php'));
        self::assertSame('Hello Ada', $engine->render('greeting.blade.php', ['name' => 'Ada']));
    }

    private function viewFactory(string ...$viewPaths): Factory
    {
        $filesystem = new Filesystem();
        $resolver = new EngineResolver();
        $resolver->register('php', static fn (): PhpEngine => new PhpEngine($filesystem));
        $resolver->register(
            'blade',
            fn (): CompilerEngine => new CompilerEngine(new BladeCompiler($filesystem, $this->compiledTemplatesDirectory))
        );

        return new Factory(
            $resolver,
            new FileViewFinder($filesystem, $viewPaths ?: [$this->templatesDirectory]),
            new Dispatcher()
        );
    }
}
