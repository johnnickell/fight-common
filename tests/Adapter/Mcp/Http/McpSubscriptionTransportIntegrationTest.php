<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Mcp\Http;

use Doctrine\DBAL\DriverManager;
use Fight\Common\Adapter\Mcp\CodeIgniter\McpResponse;
use Fight\Common\Adapter\Mcp\Http\McpResponseEmitter;
use Fight\Common\Adapter\Mcp\Symfony\McpResponseFactory;
use Fight\Test\Common\Fixture\Mcp\SapiDouble;
use Fight\Test\Common\TestCase\Mcp\LifecycleTables;
use Fight\Test\Common\TestCase\Mcp\Notice\NoticeFixture;
use Fight\Test\Common\TestCase\Mcp\SubscriptionFixture;
use GuzzleHttp\Psr7\HttpFactory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\App;
use Yiisoft\Di\Container;
use Yiisoft\Middleware\Dispatcher\MiddlewareFactory;
use Yiisoft\Router\CurrentRoute;
use Yiisoft\Router\FastRoute\UrlMatcher;
use Yiisoft\Router\Middleware\Router;
use Yiisoft\Router\Route;
use Yiisoft\Router\RouteCollection;
use Yiisoft\Router\RouteCollector;

#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class McpSubscriptionTransportIntegrationTest extends TestCase
{
    #[DataProvider('compositions')]
    public function test_that_subscription_flushes_live_notice_and_closes_on_idle_disconnect(string $composition, bool $configured): void
    {
        require dirname(__DIR__, 3).'/Fixture/Mcp/SapiDouble.php';
        if ($composition === 'codeigniter') {
            require dirname(__DIR__, 3).'/Fixture/Mcp/codeigniter.php';
        }

        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $tables = $configured ? LifecycleTables::configured() : new LifecycleTables();
        $fixture = new SubscriptionFixture($connection, lifetime: 30, noticeTables: $tables->notice, subscriptionTables: $tables->subscription);
        $tracking = $tables->sql($connection, 'SELECT closed_at FROM fight_mcp_subscriptions');
        $writer = new NoticeFixture($connection, $tables->notice);
        $closedAtPublication = null;
        $fixture->queryPolicy = static function () use ($connection, $tracking, $writer, &$closedAtPublication): void {
            // Publish on the first query after acknowledgment, not while capturing the opening baseline.
            if (SapiDouble::$flushes === 1 && $closedAtPublication === null) {
                $closedAtPublication = (string) $connection->fetchOne($tracking);
                $writer->record(['id' => 'native', 'type' => 'mcp.tools.list_changed']);
            }
        };
        SapiDouble::$abortAfter = 3; // Ack, live Notice, then an idle keepalive write detects closure.
        $response = $this->response($fixture, $composition);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/event-stream', $response->getHeaderLine('Content-Type'));

        ob_start();
        try {
            match ($composition) {
                'symfony' => new McpResponseFactory()->fromResponse($response)->sendContent(),
                'codeigniter' => new McpResponse($response)->send(),
                default => new McpResponseEmitter()->emit($response)
            };
            $wire = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        self::assertSame([], $fixture->diagnostics, $wire);
        self::assertSame('0', $closedAtPublication);
        preg_match_all('/^data: (.+)$/m', $wire, $matches);
        $frames = array_map(static fn (string $json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR), $matches[1]);
        self::assertCount(2, $frames);
        self::assertSame(['notifications/subscriptions/acknowledged', 'notifications/tools/list_changed'], array_column($frames, 'method'));
        self::assertSame(3, SapiDouble::$flushes);
        self::assertStringEndsWith(": keepalive\n\n", $wire);
        self::assertGreaterThan(0, (int) $connection->fetchOne($tracking));
        self::assertTrue($response->getBody()->eof());
    }

    public static function compositions(): iterable
    {
        yield 'psr-default' => ['psr', false];
        yield 'symfony-and-laravel-configured' => ['symfony', true];
        yield 'yii-configured' => ['yii', true];
        yield 'slim-default' => ['slim', false];
        yield 'codeigniter-configured' => ['codeigniter', true];
    }

    private function response(SubscriptionFixture $fixture, string $composition): ResponseInterface
    {
        $request = SubscriptionFixture::request();
        if ($composition === 'slim') {
            $app = new App(new HttpFactory());
            $app->post('/mcp', $fixture->endpoint->handle(...));

            return $app->handle($request);
        }
        if ($composition === 'yii') {
            $routes = new RouteCollector();
            $routes->addRoute(Route::post('/mcp')->action($fixture->endpoint->handle(...)));
            $router = new Router(new UrlMatcher(new RouteCollection($routes)), new HttpFactory(), new MiddlewareFactory(new Container()), new CurrentRoute());

            return $router->process($request, $fixture->endpoint);
        }

        return $fixture->endpoint->handle($request);
    }
}
