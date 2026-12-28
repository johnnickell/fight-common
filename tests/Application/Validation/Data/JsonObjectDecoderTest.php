<?php

declare(strict_types=1);

namespace Fight\Test\Common\Application\Validation\Data;

use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Validation\Data\JsonObjectDecoder;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(JsonObjectDecoder::class)]
final class JsonObjectDecoderTest extends UnitTestCase
{
    public function test_that_decode_preserves_flat_values(): void
    {
        $body = '{"name":"A\" : B","active":true,"count":2,"ratio":1.25,"nickname":null}';

        self::assertSame(
            ['name' => 'A" : B', 'active' => true, 'count' => 2, 'ratio' => 1.25, 'nickname' => null],
            JsonObjectDecoder::decode($body)
        );
    }

    public function test_that_decode_accepts_an_empty_object(): void
    {
        self::assertSame([], JsonObjectDecoder::decode('{}'));
    }

    #[TestWith(['[]'])]
    #[TestWith(['null'])]
    #[TestWith(['{"name":}'])]
    #[TestWith(['{"name":"first","name":"last"}'])]
    #[TestWith(['{"name":"first","na\u006de":"last"}'])]
    #[TestWith(['{"name":{}}'])]
    #[TestWith(['{"name":[]}'])]
    #[TestWith(['{"0":"name"}'])]
    public function test_that_decode_rejects_input_without_a_unique_flat_field_map(string $body): void
    {
        $this->expectException(InvalidInput::class);

        JsonObjectDecoder::decode($body);
    }
}
