<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Test\Unit\Model\Bid;

use GhostFrog\EbayLedger\Model\Bid\TradingBids;
use GhostFrog\EbayLedger\Model\Ebay\Xml;
use PHPUnit\Framework\TestCase;

final class TradingBidsTest extends TestCase
{
    private static function parse(string $lists): array
    {
        return TradingBids::parse(Xml::toArray(simplexml_load_string(
            '<GetMyeBayBuyingResponse><Ack>Success</Ack>' . $lists . '</GetMyeBayBuyingResponse>')), 'me-the-buyer');
    }

    private static function item(string $id, string $bidding, string $selling): string
    {
        return "<Item><BiddingDetails>$bidding</BiddingDetails><ItemID>$id</ItemID>"
            . "<SellingStatus>$selling</SellingStatus></Item>";
    }

    public function testARunningBidIsWinningOrOutbid(): void
    {
        $price = '<CurrentPrice currencyID="GBP">40.0</CurrentPrice>';
        $max = '<MaxBid currencyID="GBP">50.0</MaxBid>';
        $bids = self::parse('<BidList><ItemArray>'
            . self::item('111', "$max<Winning>true</Winning>", $price)
            . self::item('222', "$max<Winning>false</Winning>", $price)
            . self::item('333', $max, "$price<HighBidder><UserID>Me-The-Buyer</UserID></HighBidder>")
            . self::item('444', $max, "$price<HighBidder><UserID>a***b</UserID></HighBidder>")
            . self::item('555', $max, $price) . '</ItemArray></BidList>');
        self::assertSame([111 => true, 222 => false, 333 => true, 444 => false, 555 => null],
            array_map(static fn(array $bid): ?bool => $bid['winning'], $bids));
        self::assertSame('running', $bids['111']['state']);
        self::assertSame(1.25, $bids['111']['price_share']);
    }

    public function testALostBidInDollarsIsStillTheRightShareOfThePrice(): void
    {
        // GBP 50.00 and 80.00 at 1.25 dollars.
        $bids = self::parse('<LostList><ItemArray>' . self::item('111', '<MaxBid currencyID="USD">62.5</MaxBid>'
            . '<Winning>false</Winning>', '<CurrentPrice currencyID="USD">100.0</CurrentPrice>') . '</ItemArray></LostList>');
        self::assertSame(['111' => ['state' => 'lost', 'winning' => false, 'price_share' => 0.625]], $bids);
    }

    public function testAShareOfTwoCurrenciesIsNotKnown(): void
    {
        $bids = self::parse('<LostList><ItemArray>' . self::item('111', '<MaxBid currencyID="USD">62.5</MaxBid>',
            '<CurrentPrice currencyID="GBP">80.0</CurrentPrice>') . '</ItemArray></LostList>');
        self::assertNull($bids['111']['price_share']);
    }

    public function testWonItemsComeAloneOrPaidForTogether(): void
    {
        $transaction = static fn(string $id): string => "<Transaction><Item><ItemID>$id</ItemID></Item></Transaction>";
        $bids = self::parse('<WonList><OrderTransactionArray>'
            . '<OrderTransaction>' . $transaction('111') . '</OrderTransaction>'
            . '<OrderTransaction><Order><TransactionArray>' . $transaction('222') . $transaction('333')
            . '</TransactionArray></Order></OrderTransaction></OrderTransactionArray></WonList>');
        self::assertSame(['won', 'won', 'won'], array_column($bids, 'state'));
        self::assertSame([111, 222, 333], array_keys($bids));
    }

    public function testNoBidsAtAll(): void
    {
        self::assertSame([], self::parse('<BidList><PaginationResult><TotalNumberOfPages>0</TotalNumberOfPages>'
            . '</PaginationResult></BidList><LostList/>'));
    }
}
