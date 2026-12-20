<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Test\Unit\Model\Email;

use GhostFrog\EbayLive\Model\Email\Events;
use PHPUnit\Framework\TestCase;

final class EventsTest extends TestCase
{
    private static function item(string $stage, array $changes = []): array
    {
        return $changes + ['pick_id' => 7, 'stage' => $stage, 'sale_type' => 'auction', 'max_bid' => '82.00',
            'reserve' => '90.00', 'current_price' => '60.00', 'act_by' => '2026-12-20 14:00:00',
            'predicted_resale' => '130.00', 'cautious_profit' => '20.00', 'condition_grade' => 'B', 'comp_count' => 22,
            'went_for' => null, 'bid_status' => null, 'bid_price_share' => null, 'profit' => 27.5, 'cost' => 87.5, 'sold_for' => 130.0, 'owed' => 115.0,
            'expected_profit' => 22.5, 'price_paid' => 75.0, 'reference' => 'GF-000003'];
    }

    private static function types(string $stage): array
    {
        return array_column(Events::of(self::item($stage)), 'type');
    }

    public function testBidNowIsOnlySaidWhileThereIsTime(): void
    {
        self::assertSame(['pick'], self::types('bidding'));
        self::assertSame([], self::types('checking'));
        self::assertSame([], self::types('bid_placed'));
        self::assertSame([['lost'], ['lost'], ['lost']],
            [self::types('lost'), self::types('no_bid'), self::types('not_bought')]);
        self::assertSame('pick:7', Events::of(self::item('bidding'))[0]['key']);
    }

    public function testALateMessageStillSaysItWasBoughtAndSold(): void
    {
        self::assertSame(['won'], self::types('listed'));
        self::assertSame(['won', 'sold'], self::types('paid'));
        self::assertSame(['won', 'closed'], self::types('written_off'));
    }

    public function testThePicksHeadlineSaysWhatToBidAndByWhen(): void
    {
        $headline = static fn(array $changes): string => Events::headline(Events::of(self::item('bidding', $changes))[0],
            static fn(?string $utc): string => 'Sun 20 Dec 14:00');
        self::assertSame('bid up to £82.00 by 14:00', $headline([]));
        self::assertSame('buy it now at £82.00', $headline(['sale_type' => 'bin']));
    }

    public function testNotBoughtSaysWhyWhenTheFinalPriceIsKnown(): void
    {
        $line = static fn(array $changes): string => Events::lostLine(self::item('not_bought', $changes));
        self::assertStringContainsString('above the max bid', $line(['went_for' => '95.00']));
        self::assertStringContainsString('no bid was placed', $line(['went_for' => '70.00']));
        self::assertStringContainsString('no order', $line([]));
    }

    public function testALostBidSaysWhatYouBidInPounds(): void
    {
        $line = static fn(array $changes): string => Events::lostLine(self::item('lost', $changes));
        self::assertSame('You bid £50.00 and it went for £80.00. Live\'s limit was £82.00.',
            $line(['went_for' => '80.00', 'bid_price_share' => '0.625000']));
        self::assertSame('You bid, and it went for £80.00. Live\'s limit was £82.00.', $line(['went_for' => '80.00']));
        self::assertSame('You bid, and somebody bid higher. Live\'s limit was £82.00.', $line(['bid_price_share' => '0.625']));
    }

    public function testNoBidIsSaidPlainly(): void
    {
        self::assertSame('eBay shows no bid from you. It went for £70.00, and Live\'s limit was £82.00.',
            Events::lostLine(self::item('no_bid', ['went_for' => '70.00'])));
        self::assertSame('you did not bid', Events::headline(Events::of(self::item('no_bid'))[0], static fn(): string => ''));
    }

    public function testTheSubjectSaysWhatYouReallyPaidAndMade(): void
    {
        $headline = static fn(string $stage, int $event, array $changes = []): string =>
            Events::headline(Events::of(self::item($stage, $changes))[$event], static fn(): string => '');
        self::assertSame('you bought it, £87.50 in all', $headline('inbound', 0));
        self::assertSame('sold for £130.00, profit £27.50', $headline('sold', 1));
        self::assertSame('sold for £130.00, loss £4.00', $headline('paid', 1, ['profit' => -4.0]));
    }
}
