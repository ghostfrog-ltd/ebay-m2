<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Test\Unit\Model\Enrichment;

use GhostFrog\Ebay\Model\Enrichment\TradingResponse;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TradingResponseTest extends TestCase
{
    /**
     * @dataProvider goneCodes
     */
    public function testGoneListingIsUnavailableNotRetried(array $codes): void
    {
        self::assertSame(
            ['status' => 'unavailable', 'fields' => [], 'raw' => []],
            (new TradingResponse())->parse($this->failure($codes), '123456789012')
        );
    }

    public static function goneCodes(): iterable
    {
        yield 'invalid item' => [[17]];
        yield 'deleted item' => [[1505]];
        yield 'item not accessible' => [[21920397]];
        yield 'both deleted codes' => [[1505, 21920397]];
    }

    public function testOtherFailureNamesTheCodesAndRetries(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('eBay GetItem failed (Ack Failure, codes 10007).');
        (new TradingResponse())->parse($this->failure([10007]), '123456789012');
    }

    private function failure(array $codes): string
    {
        $errors = implode('', array_map(
            static fn(int $code): string => "<Errors><ErrorCode>$code</ErrorCode></Errors>",
            $codes
        ));
        return "<GetItemResponse><Ack>Failure</Ack>$errors</GetItemResponse>";
    }
}
