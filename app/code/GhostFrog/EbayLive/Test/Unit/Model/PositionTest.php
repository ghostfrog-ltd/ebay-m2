<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Test\Unit\Model;

use GhostFrog\EbayLive\Model\Position;
use PHPUnit\Framework\TestCase;

final class PositionTest extends TestCase
{
    private const END = '2026-12-20 14:00:00';

    private static function pick(array $changes = []): array
    {
        return $changes + ['pick_id' => 7, 'decided_at' => '2026-12-20 13:05:00', 'act_by' => self::END,
            'reserve' => '90.00', 'cautious_profit' => '20.00', 'cautious_net' => '110.00', 'repair_cost' => '0',
            'max_bid' => '82.00', 'category' => 'ebay-consoles', 'sale_type' => 'auction',
            'bid_status' => 'none', 'bid_checked_at' => '2026-12-20 14:10:00'];
    }

    private static function unit(array $changes = []): array
    {
        return $changes + ['stock_unit_id' => 3, 'reference' => 'GF-000003', 'status' => 'purchased',
            'cancelled' => false, 'purchased_at' => self::END, 'received_at' => null, 'item_price' => 75.0,
            'cost' => 83.0, 'other_costs' => 0.0, 'sold_for' => 0.0, 'paid_out' => 0.0, 'owed' => 0.0, 'stock' => 83.0,
            'profit' => null, 'last_sold_at' => null];
    }

    private static function at(string $time): int
    {
        return (int)strtotime("$time UTC");
    }

    public function testMoneyIsHeldWhileThereIsTimeToBid(): void
    {
        $position = Position::of(self::pick(), [], '2026-12-20 13:30:00', self::at('2026-12-20 13:31:00'));
        self::assertSame('bidding', $position['stage']);
        self::assertSame(90.0, $position['held']);
        self::assertSame(410.0, Position::pot(500.0, [$position])['cash']);
        self::assertSame(500.0, Position::pot(500.0, [$position])['value']);
    }

    public function testIsNotLostUntilLedgerHasLookedAfterTheEnd(): void
    {
        $now = self::at('2026-12-20 14:40:00');
        foreach ([null, '2026-12-20 13:30:00', '2026-12-20 14:05:00'] as $known) {
            $position = Position::of(self::pick(), [], $known, $now);
            self::assertSame('checking', $position['stage']);
            self::assertSame(90.0, $position['held']);
        }
        $noBid = Position::of(self::pick(), [], '2026-12-20 14:30:00', $now);
        self::assertSame('no_bid', $noBid['stage']);
        self::assertSame(500.0, Position::pot(500.0, [$noBid])['cash']);
    }

    public function testABidKeepsItsMoneyHeldUntilTheAuctionIsLost(): void
    {
        $outbid = self::pick(['bid_status' => 'outbid', 'bid_checked_at' => '2026-12-20 13:30:00']);
        $running = Position::of($outbid, [], null, self::at('2026-12-20 13:31:00'));
        self::assertSame(['bid_placed', 90.0], [$running['stage'], $running['held']]);

        $ended = self::at('2026-12-20 14:40:00');
        foreach (['outbid', 'winning', 'placed', 'lost'] as $status) {
            $pick = ['bid_status' => $status] + $outbid;
            self::assertSame('checking', Position::of($pick, [], '2026-12-20 14:00:00', $ended)['stage']);
            $lost = Position::of($pick, [], '2026-12-20 14:30:00', $ended);
            self::assertSame(['lost', 0.0], [$lost['stage'], $lost['held']]);
            self::assertSame(1, Position::pot(500.0, [$lost])['lost']);
        }
    }

    public function testAWinKeepsItsMoneyHeldUntilLedgerHasTheOrder(): void
    {
        $won = self::pick(['bid_status' => 'won']);
        $position = Position::of($won, [], '2026-12-20 18:00:00', self::at('2026-12-20 18:05:00'));
        self::assertSame(['checking', 90.0], [$position['stage'], $position['held']]);
        self::assertSame('inbound', Position::of($won, [self::unit()], null, self::at('2026-12-20 18:05:00'))['stage']);
    }

    public function testNoBidIsOnlySaidOnceEbayWasAskedAfterTheEnd(): void
    {
        foreach ([null, '2026-12-20 13:55:00', '2026-12-20 14:05:00'] as $checked) {
            $pick = self::pick(['bid_status' => $checked === null ? null : 'none', 'bid_checked_at' => $checked]);
            self::assertSame('checking',
                Position::of($pick, [], '2026-12-20 14:30:00', self::at('2026-12-20 14:40:00'))['stage']);
            self::assertSame('not_bought',
                Position::of($pick, [], '2026-12-20 16:00:00', self::at('2026-12-20 16:05:00'))['stage']);
        }
    }

    public function testABuyItNowYouLeftWasNotBought(): void
    {
        $pick = self::pick(['sale_type' => 'bin', 'bid_status' => null, 'bid_checked_at' => null]);
        self::assertSame('not_bought',
            Position::of($pick, [], '2026-12-20 14:30:00', self::at('2026-12-20 14:40:00'))['stage']);
    }

    public function testBuyingTakesWhatLedgerSaysItCost(): void
    {
        $position = Position::of(self::pick(), [self::unit()], null, self::at('2026-12-20 15:00:00'));
        self::assertSame('inbound', $position['stage']);
        self::assertSame(0.0, $position['held']);
        self::assertSame(27.0, $position['expected_profit']);
        $pot = Position::pot(500.0, [$position]);
        self::assertSame([417.0, 83.0, 500.0, 0.0], [$pot['cash'], $pot['stock'], $pot['value'], $pot['profit']]);
    }

    public function testASaleShowsAsOwedThenPaid(): void
    {
        $sold = ['status' => 'sold', 'stock' => 0.0, 'other_costs' => 4.5, 'sold_for' => 130.0, 'owed' => 115.0,
            'profit' => 27.5, 'last_sold_at' => '2026-12-28 10:00:00'];
        $now = self::at('2026-12-29 10:00:00');
        $owed = Position::of(self::pick(), [self::unit($sold)], null, $now);
        self::assertSame('sold', $owed['stage']);
        $pot = Position::pot(500.0, [$owed]);
        self::assertSame([412.5, 115.0, 527.5, 27.5], [$pot['cash'], $pot['owed'], $pot['value'], $pot['profit']]);

        $paid = Position::of(self::pick(), [self::unit(['owed' => 0.0, 'paid_out' => 115.0] + $sold)], null, $now);
        self::assertSame('paid', $paid['stage']);
        self::assertSame('2026-12-28 10:00:00', $paid['finished_at']);
        $pot = Position::pot(500.0, [$paid]);
        self::assertSame([527.5, 527.5], [$pot['cash'], $pot['value']]);
    }

    public function testACancelledOrderGivesTheMoneyBack(): void
    {
        $unit = self::unit(['cancelled' => true, 'cost' => 0.0, 'stock' => 0.0]);
        $position = Position::of(self::pick(), [$unit], null, self::at('2026-12-20 15:00:00'));
        self::assertSame('cancelled', $position['stage']);
        self::assertSame(500.0, Position::pot(500.0, [$position])['cash']);
    }

    public function testAnItemBoughtBeforeThePickIsNotLives(): void
    {
        $unit = self::unit(['purchased_at' => '2026-12-01 10:00:00']);
        $position = Position::of(self::pick(), [$unit], '2026-12-20 13:30:00', self::at('2026-12-20 13:31:00'));
        self::assertSame('bidding', $position['stage']);
        self::assertSame(0.0, $position['cost']);
    }

    public function testAReturnedItemLosesWhatWasNotRefunded(): void
    {
        $unit = self::unit(['status' => 'returned_to_seller', 'cost' => 3.0, 'stock' => 0.0, 'profit' => -3.0,
            'received_at' => '2026-12-23']);
        $position = Position::of(self::pick(), [$unit], null, self::at('2026-12-29 10:00:00'));
        self::assertSame(['returned', '2026-12-23'], [$position['stage'], $position['finished_at']]);
        self::assertSame(497.0, Position::pot(500.0, [$position])['value']);
    }

    public function testTheRepairIsCountedOnceItsCostIsEntered(): void
    {
        $pick = self::pick(['repair_cost' => '25']);
        $now = self::at('2026-12-22 10:00:00');
        self::assertSame(2.0, Position::of($pick, [self::unit()], null, $now)['expected_profit']);
        self::assertSame(-3.0, Position::of($pick, [self::unit(['other_costs' => 30.0])], null, $now)['expected_profit']);
    }

    public function testTheUnitFurthestFromSoldSpeaksForSeveral(): void
    {
        $units = [self::unit(['status' => 'sold', 'profit' => 10.0]), self::unit(['status' => 'received'])];
        self::assertSame('received', Position::of(self::pick(), $units, null, self::at('2026-12-29 10:00:00'))['stage']);
    }
}
