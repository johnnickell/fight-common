<?php

declare(strict_types=1);

namespace Fight\Test\Common\Functional;

use Fight\Common\Adapter\Auth\Hmac\HmacAuthenticator;
use Fight\Common\Adapter\Auth\Hmac\HmacRequestService;
use Fight\Common\Adapter\Mcp\Http\DenyAllMcpOriginPolicy;
use Fight\Common\Adapter\Mcp\Http\McpRequestHandler;
use Fight\Common\Adapter\Mcp\Http\McpResponseFactory;
use Fight\Common\Application\Mcp\Capability\McpCapabilityRegistry;
use Fight\Common\Application\Mcp\Http\McpInvocationGuard;
use Fight\Common\Application\Mcp\McpDiagnostics;
use Fight\Common\Application\Mcp\Protocol\McpRequestDecoder;
use Fight\Common\Application\Mcp\Protocol\McpRequestLimits;
use Fight\Common\Application\Mcp\Protocol\McpServerInfo;
use Fight\Common\Domain\Auth\NonceRepository;
use Fight\Test\Common\Fixture\Mcp\EndpointCapability;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

#[CoversNothing]
final class SignedMcpBodyJourneyTest extends TestCase
{
    public function test_that_signed_mcp_ingress_checks_actual_bytes_before_verifying_the_replayable_body(): void
    {
        $limit = 256;
        $capability = new EndpointCapability();
        $nonceConsumed = false;
        $guard = $this->createMock(McpInvocationGuard::class);
        $guard->expects(self::once())->method('allows')->willReturnCallback(static function () use (&$nonceConsumed): bool {
            self::assertTrue($nonceConsumed);

            return true;
        });
        $diagnostics = $this->createMock(McpDiagnostics::class);
        $diagnostics->expects(self::never())->method('record');
        $factory = new HttpFactory();
        $endpoint = new McpRequestHandler(
            new McpCapabilityRegistry(new McpServerInfo('Signed MCP fixture', '1'), [$capability]),
            new DenyAllMcpOriginPolicy(),
            $guard,
            new McpResponseFactory($factory, $factory, $diagnostics),
            new McpRequestDecoder(new McpRequestLimits(maxBytes: $limit))
        );
        $nonceRepository = $this->createMock(NonceRepository::class);
        $nonceRepository->expects(self::once())->method('consume')->willReturnCallback(static function () use (&$nonceConsumed): void {
            $nonceConsumed = true;
        });
        $verifierClockReads = 0;
        $secret = bin2hex(random_bytes(16));
        $signer = new HmacRequestService('fixture', $secret);
        $authenticator = new HmacAuthenticator('fixture', $secret, 60, $nonceRepository, clock: static function () use (&$verifierClockReads): int {
            ++$verifierClockReads;

            return time();
        });

        $handleAtIngress = static function (ServerRequestInterface $request) use ($factory, $limit, $authenticator, $endpoint): ResponseInterface {
            $body = $request->getBody();
            $bytes = Utils::copyToString($body, $limit + 1);
            if (strlen($bytes) > $limit) {
                return $factory->createResponse(413);
            }
            if (!$body->eof()) {
                return $factory->createResponse(400);
            }

            $prepared = $request->withBody($factory->createStream($bytes));
            if (!$authenticator->validate($prepared)) {
                return $factory->createResponse(401);
            }

            return $endpoint->handle($prepared);
        };

        $json = '{"jsonrpc":"2.0","id":"旅","method":"example/echo","params":{"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientCapabilities":{}}}}';
        $exact = str_pad($json, $limit);
        $oversize = $exact . '        ';
        $oversizeStream = new NoSeekStream($factory->createStream($oversize));
        $oversizeRequest = $signer->signRequest($this->request($oversize))->withBody($oversizeStream);
        $rejected = $handleAtIngress($oversizeRequest->withHeader('Content-Length', '1'));

        self::assertSame(413, $rejected->getStatusCode());
        self::assertSame('', (string) $rejected->getBody());
        self::assertSame($limit + 1, $oversizeStream->tell());
        self::assertSame(0, $verifierClockReads);
        self::assertSame(0, $capability->handleCalls);

        $signedRequest = $signer->signRequest($this->request($exact));
        $accepted = $handleAtIngress($signedRequest->withBody(new NoSeekStream($factory->createStream($exact))));

        self::assertSame(200, $accepted->getStatusCode());
        self::assertSame('旅', json_decode((string) $accepted->getBody(), true, flags: JSON_THROW_ON_ERROR)['id']);
        self::assertSame(1, $capability->handleCalls);
    }

    private function request(string $json): ServerRequest
    {
        return new ServerRequest('POST', 'https://server.test/mcp', [
            'Accept' => 'application/json, text/event-stream',
            'Content-Type' => 'application/json',
            'Mcp-Method' => 'example/echo',
            'MCP-Protocol-Version' => '2026-07-28',
        ], $json);
    }
}
