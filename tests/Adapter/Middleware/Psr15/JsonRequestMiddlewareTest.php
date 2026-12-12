<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Middleware\Psr15;

use Fight\Common\Adapter\Middleware\Psr15\JsonRequestMiddleware;
use Fight\Test\Common\TestCase\UnitTestCase;
use GuzzleHttp\Psr7\HttpFactory;
use JsonException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(JsonRequestMiddleware::class)]
class JsonRequestMiddlewareTest extends UnitTestCase
{
    #[TestWith(['application/json'])]
    #[TestWith(['application/json; charset=utf-8'])]
    #[TestWith(['Application/JSON; charset=utf-8'])]
    public function test_that_process_decodes_a_json_state_change_into_the_immutable_request(string $contentType): void
    {
        $httpFactory = new HttpFactory();
        $request = $httpFactory->createServerRequest('PATCH', '/access')
            ->withHeader('Content-Type', $contentType)
            ->withBody($httpFactory->createStream('{"role":"editor"}'));
        $response = $httpFactory->createResponse();
        $handler = $this->mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')
            ->once()
            ->withArgs(static function (ServerRequestInterface $handledRequest): bool {
                return $handledRequest->getParsedBody() === ['role' => 'editor'];
            })
            ->andReturn($response);

        self::assertSame($response, (new JsonRequestMiddleware())->process($request, $handler));
    }

    #[TestWith(['GET', 'application/json', '{"role":"editor"}'])]
    #[TestWith(['POST', 'application/json-seq', "\x1e{\"role\":\"editor\"}\n"])]
    public function test_that_process_leaves_requests_outside_json_parsing_unchanged(
        string $method,
        string $contentType,
        string $body
    ): void {
        $httpFactory = new HttpFactory();
        $request = $httpFactory->createServerRequest($method, '/access')
            ->withHeader('Content-Type', $contentType)
            ->withBody($httpFactory->createStream($body));
        $response = $httpFactory->createResponse();
        $handler = $this->mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')->once()->with($request)->andReturn($response);

        self::assertSame($response, (new JsonRequestMiddleware())->process($request, $handler));
    }

    public function test_that_process_throws_for_malformed_json(): void
    {
        $httpFactory = new HttpFactory();
        $request = $httpFactory->createServerRequest('POST', '/access')
            ->withHeader('Content-Type', 'application/json')
            ->withBody($httpFactory->createStream('{'));
        $handler = $this->mock(RequestHandlerInterface::class);
        $handler->shouldNotReceive('handle');

        $this->expectException(JsonException::class);

        (new JsonRequestMiddleware())->process($request, $handler);
    }
}
