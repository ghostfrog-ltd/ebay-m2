<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Test\Unit\Model\PriceRefresh;

use DateTimeImmutable;
use DateTimeZone;
use GhostFrog\Ebay\Model\Collection\ListingSummary;
use GhostFrog\Ebay\Model\PriceRefresh\Observation;
use GhostFrog\Ebay\Model\PriceRefresh\TradingItem;
use GhostFrog\Ebay\Model\PriceRefresh\TradingItemUnsupported;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TradingItemTest extends TestCase
{
    private const NOW = '2026-12-06T10:00:00Z';

    /**
     * Pairs taken from live Browse and Trading replies for the same listings.
     *
     * @dataProvider fees
     */
    public function testBuyerProtectionFeeMatchesBrowse(int $pence, int $fee): void
    {
        self::assertSame($fee, TradingItem::buyerProtectionFee($pence));
    }

    public static function fees(): iterable
    {
        yield 'under £20' => [978, 78];
        yield '£20 to £300' => [3000, 190];
        yield 'over £300' => [33657, 1343];
        yield 'free' => [0, 0];
    }

    public function testPrivateFixedPriceAddsFeeAndKeepsBestOffer(): void
    {
        $fields = $this->fields($this->xml([
            'ListingType' => 'FixedPriceItem', 'ListingDuration' => 'GTC',
            'ConvertedCurrentPrice' => '336.57', 'BestOffer' => 'true',
        ]));
        self::assertSame('live', $fields['status']);
        self::assertSame('bin', $fields['sale_type']);
        self::assertSame(1, $fields['best_offer']);
        self::assertSame('350.00', $fields['price_current']);
        self::assertSame('350.00', $fields['price_bin_current']);
        self::assertNull($fields['end_time'], 'Good \'Til Cancelled listings have no end date in Browse.');
    }

    public function testCommercialSellerPaysNoFee(): void
    {
        $fields = $this->fields($this->xml([
            'ListingType' => 'StoresFixedPrice', 'ConvertedCurrentPrice' => '73.50', 'SellerType' => 'Commercial',
        ]));
        self::assertSame('73.50', $fields['price_current']);
        self::assertSame(0, $fields['best_offer']);
    }

    public function testAuctionWithBidsDropsBuyItNow(): void
    {
        $fields = $this->fields($this->xml([
            'ListingType' => 'Chinese', 'ListingDuration' => 'Days_3', 'ConvertedCurrentPrice' => '9.78',
            'BidCount' => '4', 'BuyItNow' => '45.00', 'MinimumToBid' => '10.28',
        ]));
        self::assertSame('auction', $fields['sale_type']);
        self::assertSame('10.56', $fields['price_bid_current']);
        self::assertNull($fields['price_bin_current']);
        self::assertSame(4, $fields['bids_count']);
        self::assertSame('2026-12-07 19:11:17', $fields['end_time']);
    }

    public function testAuctionWithoutBidsKeepsBuyItNow(): void
    {
        $fields = $this->fields($this->xml([
            'ListingType' => 'Chinese', 'ListingDuration' => 'Days_7', 'ConvertedCurrentPrice' => '30.00',
            'BidCount' => '0', 'BuyItNow' => '45.00', 'MinimumToBid' => '30.00',
        ]));
        self::assertSame('both', $fields['sale_type']);
        self::assertSame('31.90', $fields['price_bid_current']);
        self::assertSame('47.50', $fields['price_bin_current']);
        self::assertSame(0, $fields['best_offer'], 'Offers apply only to a fixed price, not an auction start.');
    }

    public function testSoldListingIsNotLive(): void
    {
        $fields = $this->fields($this->xml([
            'ListingType' => 'FixedPriceItem', 'ConvertedCurrentPrice' => '45.00',
            'ListingStatus' => 'Completed', 'QuantitySold' => '1',
        ]));
        self::assertSame('unknown', $fields['status']);
    }

    /** @dataProvider goneCodes */
    public function testGoneListingReturnsNull(array $codes): void
    {
        self::assertNull((new TradingItem())->parse($this->failure($codes), '123456789012'));
    }

    public static function goneCodes(): iterable
    {
        yield 'invalid' => [[17]];
        yield 'deleted' => [[1505]];
        yield 'not accessible' => [[21920397]];
    }

    public function testQuotaErrorIsRaisedAs429(): void
    {
        $this->expectExceptionCode(429);
        (new TradingItem())->parse($this->failure([518]), '123456789012');
    }

    public function testOtherErrorNamesItsCodes(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('codes 10007');
        (new TradingItem())->parse($this->failure([10007]), '123456789012');
    }

    /** @dataProvider unsupported */
    public function testRepliesBrowseMustHandle(array $values): void
    {
        $this->expectException(TradingItemUnsupported::class);
        (new TradingItem())->parse($this->xml(['ListingType' => 'FixedPriceItem', 'ConvertedCurrentPrice' => '10.00'] + $values), '123456789012');
    }

    public static function unsupported(): iterable
    {
        yield 'abroad' => [['Country' => 'US', 'Currency' => 'USD']];
        yield 'unknown seller type' => [['SellerType' => '']];
        yield 'variations' => [['Variations' => true]];
    }

    public function testDifferentItemIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        (new TradingItem())->parse($this->xml(['ListingType' => 'FixedPriceItem', 'ConvertedCurrentPrice' => '1.00']), '999');
    }

    private function fields(string $xml): array
    {
        $item = (new TradingItem())->parse($xml, '123456789012');
        return (new Observation(new ListingSummary()))->fields(
            'v1|123456789012|0',
            $item,
            new DateTimeImmutable(self::NOW, new DateTimeZone('UTC'))
        );
    }

    private function xml(array $v): string
    {
        $v += [
            'ListingDuration' => 'GTC', 'BidCount' => '0', 'MinimumToBid' => $v['ConvertedCurrentPrice'] ?? '0',
            'BuyItNow' => '0.0', 'ListingStatus' => 'Active', 'QuantitySold' => '0', 'SellerType' => 'Private',
            'BestOffer' => 'false', 'Country' => 'GB', 'Currency' => 'GBP',
        ];
        $currency = $v['Currency'];
        $variations = empty($v['Variations']) ? '' : '<Variations><Variation/></Variations>';
        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <GetItemResponse xmlns="urn:ebay:apis:eBLBaseComponents">
              <Ack>Success</Ack>
              <Item>
                <ItemID>123456789012</ItemID>
                <Country>{$v['Country']}</Country>
                <Currency>{$currency}</Currency>
                <ListingDuration>{$v['ListingDuration']}</ListingDuration>
                <ListingType>{$v['ListingType']}</ListingType>
                <Quantity>1</Quantity>
                <ListingDetails>
                  <ConvertedBuyItNowPrice currencyID="GBP">{$v['BuyItNow']}</ConvertedBuyItNowPrice>
                  <HasReservePrice>false</HasReservePrice>
                  <EndTime>2026-12-07T19:11:17.000Z</EndTime>
                </ListingDetails>
                <Seller><SellerInfo><SellerBusinessType>{$v['SellerType']}</SellerBusinessType></SellerInfo></Seller>
                <SellingStatus>
                  <BidCount>{$v['BidCount']}</BidCount>
                  <ConvertedCurrentPrice currencyID="GBP">{$v['ConvertedCurrentPrice']}</ConvertedCurrentPrice>
                  <MinimumToBid currencyID="GBP">{$v['MinimumToBid']}</MinimumToBid>
                  <QuantitySold>{$v['QuantitySold']}</QuantitySold>
                  <ReserveMet>true</ReserveMet>
                  <ListingStatus>{$v['ListingStatus']}</ListingStatus>
                </SellingStatus>
                <BestOfferDetails><BestOfferEnabled>{$v['BestOffer']}</BestOfferEnabled></BestOfferDetails>
                {$variations}
              </Item>
            </GetItemResponse>
            XML;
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
