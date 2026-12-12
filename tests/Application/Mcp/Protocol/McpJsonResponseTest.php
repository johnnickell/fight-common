<?php

declare(strict_types=1);

namespace Fight\Test\Common\Application\Mcp\Protocol;

use Fight\Common\Application\Mcp\Protocol\McpJsonResponse;
use Fight\Common\Application\Mcp\Protocol\McpProtocolError;
use Fight\Common\Application\Mcp\Protocol\McpResult;
use Fight\Common\Application\Mcp\Protocol\McpTaskWireJson;
use Fight\Test\Common\TestCase\UnitTestCase;
use JsonException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(McpJsonResponse::class)]
#[CoversClass(McpTaskWireJson::class)]
final class McpJsonResponseTest extends UnitTestCase
{
    public function test_that_success_and_error_responses_encode_their_semantic_envelopes(): void
    {
        self::assertSame(
            '{"jsonrpc":"2.0","id":"id-1","result":{"resultType":"complete","message":"hello"}}',
            McpJsonResponse::success('id-1', McpResult::complete(['message' => 'hello']))->toJson(),
        );
        self::assertSame(
            ['jsonrpc' => '2.0', 'error' => ['code' => -32600, 'message' => 'Invalid request.']],
            McpJsonResponse::error(null, McpProtocolError::invalidRequest())->toArray(),
        );
    }

    public function test_that_task_response_encoding_restores_precision_on_failure(): void
    {
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '3');
        try {
            $this->expectException(JsonException::class);
            $result = McpResult::complete(['value' => NAN])->withResponseLimit(1024);
            McpJsonResponse::success(1, $result, preserveTaskNumbers: true);
        } finally {
            $restored = ini_get('serialize_precision');
            ini_set('serialize_precision', $precision);
            self::assertSame('3', $restored);
        }
    }

    public function test_that_other_responses_keep_their_existing_number_encoding(): void
    {
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '3');
        try {
            $response = McpJsonResponse::success(1, McpResult::complete(['numbers' => [1.23456, 2.0]]));
            self::assertSame([1.23, 2], json_decode($response->toJson(), true, flags: JSON_THROW_ON_ERROR)['result']['numbers']);
        } finally {
            ini_set('serialize_precision', $precision);
        }
    }

    public function test_that_response_encoding_surfaces_json_errors(): void
    {
        $this->expectException(JsonException::class);
        McpJsonResponse::success(1, McpResult::complete(['value' => NAN]))->toJson();
    }
}
