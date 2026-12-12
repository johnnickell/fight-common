<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\HttpClient\Psr18;

use Fight\Common\Adapter\HttpClient\Guzzle\GuzzleClient;
use Fight\Common\Adapter\HttpClient\Guzzle\GuzzlePromise;
use Fight\Common\Adapter\HttpClient\Psr18\Psr18Client;
use Fight\Common\Adapter\HttpClient\Psr18\Exception\ClientException;
use Fight\Common\Adapter\HttpClient\Psr18\Exception\NetworkException;
use Fight\Common\Adapter\HttpClient\Psr18\Exception\RequestException;
use Fight\Common\Application\HttpClient\Exception\HttpException;
use Fight\Common\Application\HttpClient\Exception\NetworkException as FightNetworkException;
use Fight\Common\Application\HttpClient\Exception\RequestException as FightRequestException;
use Fight\Common\Application\HttpClient\Exception\TransferException;
use Fight\Common\Application\HttpClient\Transport\HttpClient;
use Fight\Test\Common\TestCase\UnitTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\ResponseInterface;

#[CoversClass(Psr18Client::class)]
#[CoversClass(ClientException::class)]
#[CoversClass(NetworkException::class)]
#[CoversClass(RequestException::class)]
#[UsesClass(GuzzleClient::class)]
#[UsesClass(GuzzlePromise::class)]
#[UsesClass(HttpException::class)]
#[UsesClass(FightRequestException::class)]
class Psr18ClientTest extends UnitTestCase
{
    private Request $request;

    protected function setUp(): void
    {
        parent::setUp();

        $this->request = new Request('GET', 'https://example.com');
    }

    public function test_that_send_request_returns_4xx_responses_normally(): void
    {
        $response = new Response(404);

        /** @var HttpClient&MockInterface $httpClient */
        $httpClient = $this->mock(HttpClient::class);
        $httpClient->shouldReceive('send')->with($this->request)->andReturn($response);

        $client = new Psr18Client($httpClient);
        $result = $client->sendRequest($this->request);

        self::assertSame($response, $result);
        self::assertSame(404, $result->getStatusCode());
    }

    public function test_that_send_request_returns_5xx_responses_normally(): void
    {
        $response = new Response(500);

        /** @var HttpClient&MockInterface $httpClient */
        $httpClient = $this->mock(HttpClient::class);
        $httpClient->shouldReceive('send')->with($this->request)->andReturn($response);

        $client = new Psr18Client($httpClient);
        $result = $client->sendRequest($this->request);

        self::assertSame($response, $result);
        self::assertSame(500, $result->getStatusCode());
    }

    /**
     * @return array<string, array{int}>
     */
    public static function httpErrorStatuses(): array
    {
        return [
            'client error' => [404],
            'server error' => [503],
        ];
    }

    #[DataProvider('httpErrorStatuses')]
    public function test_that_send_request_returns_responses_rejected_by_default_guzzle_http_error_handling(
        int $statusCode
    ): void {
        $response = new Response($statusCode, ['Content-Type' => 'text/plain'], 'Error details');
        $guzzle = new Client(['handler' => HandlerStack::create(new MockHandler([$response]))]);
        $client = new Psr18Client(new GuzzleClient($guzzle));

        self::assertSame($response, $client->sendRequest($this->request));
    }

    public function test_that_send_request_maps_fight_network_exceptions_to_psr_network_exceptions(): void
    {
        /** @var HttpClient&MockInterface $httpClient */
        $httpClient = $this->mock(HttpClient::class);
        $httpClient->shouldReceive('send')->with($this->request)->andThrow(
            new FightNetworkException('Connection refused', $this->request)
        );

        $client = new Psr18Client($httpClient);

        try {
            $client->sendRequest($this->request);
            self::fail('Expected a PSR network exception.');
        } catch (NetworkExceptionInterface $exception) {
            self::assertSame($this->request, $exception->getRequest());
            self::assertSame('Connection refused', $exception->getMessage());
        }
    }

    public function test_that_send_request_maps_fight_request_exceptions_to_psr_request_exceptions(): void
    {
        /** @var HttpClient&MockInterface $httpClient */
        $httpClient = $this->mock(HttpClient::class);
        $httpClient->shouldReceive('send')->with($this->request)->andThrow(
            new FightRequestException('Request body is invalid', $this->request)
        );

        $client = new Psr18Client($httpClient);

        try {
            $client->sendRequest($this->request);
            self::fail('Expected a PSR request exception.');
        } catch (RequestExceptionInterface $exception) {
            self::assertSame($this->request, $exception->getRequest());
            self::assertSame('Request body is invalid', $exception->getMessage());
        }
    }

    /**
     * @return array<string, array{int}>
     */
    public static function statusesOutsideHttpErrorRange(): array
    {
        return [
            'below error range' => [399],
            'above error range' => [600],
        ];
    }

    #[DataProvider('statusesOutsideHttpErrorRange')]
    public function test_that_send_request_keeps_request_failure_for_statuses_outside_the_http_error_range(
        int $statusCode
    ): void {
        $response = self::createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn($statusCode);
        $failure = new HttpException('No usable error response', $this->request, $response);

        /** @var HttpClient&MockInterface $httpClient */
        $httpClient = $this->mock(HttpClient::class);
        $httpClient->shouldReceive('send')->with($this->request)->andThrow($failure);

        $client = new Psr18Client($httpClient);

        try {
            $client->sendRequest($this->request);
            self::fail('Expected a PSR request exception.');
        } catch (RequestExceptionInterface $exception) {
            self::assertSame($this->request, $exception->getRequest());
            self::assertSame($failure, $exception->getPrevious());
        }
    }

    public function test_that_send_request_maps_other_fight_transfer_exceptions_to_psr_client_exceptions(): void
    {
        /** @var HttpClient&MockInterface $httpClient */
        $httpClient = $this->mock(HttpClient::class);
        $httpClient->shouldReceive('send')->with($this->request)->andThrow(
            new TransferException('Transport failed')
        );

        $client = new Psr18Client($httpClient);

        $this->expectException(ClientExceptionInterface::class);
        $this->expectExceptionMessage('Transport failed');

        $client->sendRequest($this->request);
    }

    public function test_that_psr_client_does_not_implement_fight_http_client(): void
    {
        /** @var HttpClient&MockInterface $httpClient */
        $httpClient = $this->mock(HttpClient::class);
        $client = new Psr18Client($httpClient);

        self::assertInstanceOf(ClientInterface::class, $client);
        self::assertNotInstanceOf(HttpClient::class, $client);
        self::assertFalse(method_exists($client, 'sendAsync'));
    }
}
