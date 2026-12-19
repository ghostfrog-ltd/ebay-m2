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
            'went_for' => null, 'profit' => 27.5, 'cost' => 87.5, 'sold_for' => 130.0, 'owed' => 115.0,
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
        self::assertSame(['lost'], self::types('lost'));
        self::assertSame('pick:7', Events::of(self::item('bidding'))[0]['key']);
    }

    public function testALateMessageStillSaysItWasBoughtAndSold(): void
    {
        self::assertSame(['won'], self::types('listed'));
        self::assertSame(['won', 'sold'], self::types('paid'));
        self::assertSame(['won', 'closed'], self::types('written_off'));
    }

    public function testThePickSaysWhatToTypeAndWhatItCostsInAll(): void
    {
        [$headline, $lines] = Events::describe(Events::of(self::item('bidding'))[0],
            static fn(?string $utc, bool $left): string => 'Sun 14:00');
        self::assertSame('bid up to £82.00', $headline);
        self::assertStringContainsString('Put £82.00 on eBay as your maximum bid', $lines[0]);
        self::assertStringContainsString('£90.00 in all', $lines[1]);
    }

    public function testNotBoughtSaysWhyWhenTheFinalPriceIsKnown(): void
    {
        self::assertStringContainsString('above the max bid', Events::lostLine(self::item('lost', ['went_for' => '95.00'])));
        self::assertStringContainsString('no bid was placed', Events::lostLine(self::item('lost', ['went_for' => '70.00'])));
        self::assertStringContainsString('no order', Events::lostLine(self::item('lost')));
    }
}
