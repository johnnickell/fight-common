<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Routing;

use Fight\Common\Adapter\Routing\Symfony\SymfonyUrlGenerator;
use Fight\Common\Application\Routing\Exception\InvalidParameterException;
use Fight\Common\Application\Routing\Exception\MissingParametersException;
use Fight\Common\Application\Routing\Exception\RouteNotFoundException;
use Fight\Common\Application\Routing\Exception\UrlGenerationException;
use Fight\Common\Application\Routing\UrlGenerator;
use Fight\Test\Common\TestCase\Routing\UrlGeneratorConformanceTestCase;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Routing\Exception\InvalidParameterException as ParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException as MissingException;
use Symfony\Component\Routing\Exception\RouteNotFoundException as RouteException;
use Symfony\Component\Routing\Generator\UrlGenerator as NativeUrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(SymfonyUrlGenerator::class)]
class SymfonyUrlGeneratorTest extends UrlGeneratorConformanceTestCase
{
    protected function urlGenerator(): UrlGenerator
    {
        $routes = new RouteCollection();
        $routes->add('account.show', new Route('/accounts/{id}', requirements: ['id' => '\\d+']));

        return new SymfonyUrlGenerator(
            new NativeUrlGenerator($routes, new RequestContext('', 'GET', 'fight.example', 'https'))
        );
    }

    protected function expectedRelativeUrl(): string
    {
        return '/accounts/42?view=summary';
    }

    protected function expectedAbsoluteUrl(): string
    {
        return 'https://fight.example/accounts/42';
    }

    public function test_that_generate_returns_relative_path(): void
    {
        /** @var MockInterface|UrlGeneratorInterface $symfony */
        $symfony = $this->mock(UrlGeneratorInterface::class);
        $symfony->shouldReceive('generate')
            ->once()
            ->with('route_name', ['id' => 1], UrlGeneratorInterface::ABSOLUTE_PATH)
            ->andReturn('/route/1');

        $generator = new SymfonyUrlGenerator($symfony);

        self::assertSame('/route/1', $generator->generate('route_name', ['id' => 1]));
    }

    public function test_that_generate_returns_absolute_url(): void
    {
        /** @var MockInterface|UrlGeneratorInterface $symfony */
        $symfony = $this->mock(UrlGeneratorInterface::class);
        $symfony->shouldReceive('generate')
            ->once()
            ->with('home', [], UrlGeneratorInterface::ABSOLUTE_URL)
            ->andReturn('https://example.com/');

        $generator = new SymfonyUrlGenerator($symfony);

        self::assertSame('https://example.com/', $generator->generate('home', [], [], true));
    }

    public function test_that_generate_appends_query_parameters(): void
    {
        /** @var MockInterface|UrlGeneratorInterface $symfony */
        $symfony = $this->mock(UrlGeneratorInterface::class);
        $symfony->shouldReceive('generate')
            ->once()
            ->with('search', ['q' => 'test'], UrlGeneratorInterface::ABSOLUTE_PATH)
            ->andReturn('/search');

        $generator = new SymfonyUrlGenerator($symfony);

        self::assertSame('/search?page=1&sort=asc', $generator->generate('search', ['q' => 'test'], ['page' => 1, 'sort' => 'asc']));
    }

    /**
     * @return iterable<string, array{string, array<string, int|string>, bool, string, array<string, string>}>
     */
    public static function nativeQueryCases(): iterable
    {
        yield 'plain path' => [
            'account.show',
            ['id' => 42],
            false,
            '/accounts/42?filter=open+%26+new%23',
            ['filter' => 'open & new#']
        ];
        yield 'native query' => [
            'account.show',
            ['id' => 42, 'view' => 'old & new'],
            false,
            '/accounts/42?view=old%20%26%20new&filter=open+%26+new%23',
            ['view' => 'old & new', 'filter' => 'open & new#']
        ];
        yield 'default fragment' => [
            'account.details',
            ['id' => 42],
            false,
            '/accounts/42?filter=open+%26+new%23#details?tab%3Dall%23more',
            ['filter' => 'open & new#']
        ];
        yield 'absolute URL with native query and default fragment' => [
            'account.details',
            ['id' => 42, 'view' => 'old & new'],
            true,
            'https://fight.example/accounts/42?view=old%20%26%20new&filter=open+%26+new%23#details?tab%3Dall%23more',
            ['view' => 'old & new', 'filter' => 'open & new#']
        ];
    }

    /**
     * @param array<string, int|string> $routeParameters
     * @param array<string, string> $expectedQuery
     */
    #[DataProvider('nativeQueryCases')]
    public function test_that_generate_places_extra_query_before_the_native_fragment(
        string $routeName,
        array $routeParameters,
        bool $absolute,
        string $expectedUrl,
        array $expectedQuery
    ): void {
        $routes = new RouteCollection();
        $routes->add('account.show', new Route('/accounts/{id}'));
        $routes->add('account.details', new Route('/accounts/{id}', defaults: ['_fragment' => 'details?tab=all#more']));
        $generator = new SymfonyUrlGenerator(
            new NativeUrlGenerator($routes, new RequestContext('', 'GET', 'fight.example', 'https'))
        );

        $url = $generator->generate($routeName, $routeParameters, ['filter' => 'open & new#'], $absolute);

        self::assertSame($expectedUrl, $url);
        $queryString = parse_url($url, PHP_URL_QUERY);
        self::assertIsString($queryString);
        parse_str($queryString, $decodedQuery);
        self::assertSame($expectedQuery, $decodedQuery);
    }

    public function test_that_generate_throws_route_not_found_exception(): void
    {
        /** @var MockInterface|UrlGeneratorInterface $symfony */
        $symfony = $this->mock(UrlGeneratorInterface::class);
        $symfony->shouldReceive('generate')->once()->andThrow(new RouteException('Route not found'));

        $generator = new SymfonyUrlGenerator($symfony);

        $this->expectException(RouteNotFoundException::class);
        $this->expectExceptionMessage('Route not found');

        $generator->generate('missing');
    }

    public function test_that_generate_throws_missing_parameters_exception(): void
    {
        /** @var MockInterface|UrlGeneratorInterface $symfony */
        $symfony = $this->mock(UrlGeneratorInterface::class);
        $symfony->shouldReceive('generate')->once()->andThrow(new MissingException('Missing params'));

        $generator = new SymfonyUrlGenerator($symfony);

        $this->expectException(MissingParametersException::class);
        $this->expectExceptionMessage('Missing params');

        $generator->generate('route');
    }

    public function test_that_generate_throws_invalid_parameter_exception(): void
    {
        /** @var MockInterface|UrlGeneratorInterface $symfony */
        $symfony = $this->mock(UrlGeneratorInterface::class);
        $symfony->shouldReceive('generate')->once()->andThrow(new ParameterException('Bad param'));

        $generator = new SymfonyUrlGenerator($symfony);

        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage('Bad param');

        $generator->generate('route');
    }

    public function test_that_generate_throws_url_generation_exception_for_unknown_error(): void
    {
        /** @var MockInterface|UrlGeneratorInterface $symfony */
        $symfony = $this->mock(UrlGeneratorInterface::class);
        $symfony->shouldReceive('generate')->once()->andThrow(new RuntimeException('Unexpected'));

        $generator = new SymfonyUrlGenerator($symfony);

        $this->expectException(UrlGenerationException::class);
        $this->expectExceptionMessage('Unexpected');

        $generator->generate('route');
    }
}
