<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Test\Unit\Model\Profit;

use GhostFrog\EbayLedger\Model\Profit\Calculator;
use GhostFrog\EbayLedger\Model\Profit\PurchaseResults;
use PHPUnit\Framework\TestCase;

final class PurchaseResultsTest extends TestCase
{
    private static function unitResult(array $products, float $unitCosts = 0.0, array $changes = []): array
    {
        $unit = $changes + ['stock_unit_id' => 3, 'reference' => 'GF-000003', 'status' => 'listed', 'item_price' => 75,
            'total_cost' => 83, 'refund_amount' => 0, 'ebay_order_status' => 'Completed', 'received_at' => null,
            'purchased_at' => '2026-12-20 14:00:00', 'last_sold_at' => null];
        return PurchaseResults::result($unit + Calculator::unit($unit, $products, $unitCosts), $products, $unitCosts,
            '2026-12-30 00:00:00');
    }

    private static function product(bool $sold, ?string $payoutAt = null, float $cost = 83.0): array
    {
        $row = ['sale_price' => 125, 'postage_charged' => 5, 'refunded' => 0, 'allocated_cost' => $cost,
            'ebay_fees' => 12, 'label_fees' => 3, 'postage_cost' => 0, 'packaging' => 2, 'other_costs' => 0,
            'sold' => $sold, 'payout_at' => $payoutAt];
        return $row + ($sold ? Calculator::product($row) : ['income' => null, 'profit' => null]);
    }

    /** What the pot is up or down by: what came in or is owed, plus stock, less everything spent. */
    private static function change(array $result): float
    {
        return round($result['paid_out'] + $result['owed'] + $result['stock'] - $result['cost'] - $result['other_costs'], 2);
    }

    public function testBeforeASaleEverythingSpentIsStock(): void
    {
        foreach ([[], [self::product(false)]] as $products) {
            $result = self::unitResult($products, 6.0);
            self::assertNull($result['profit']);
            self::assertSame(0.0, self::change($result));
        }
    }

    public function testASaleChangesThePotByLedgersProfit(): void
    {
        $owed = self::unitResult([self::product(true)], 6.0);
        self::assertSame([115.0, 0.0, 0.0], [$owed['owed'], $owed['paid_out'], $owed['stock']]);
        self::assertSame(24.0, $owed['profit']);
        self::assertSame(24.0, self::change($owed));

        $paid = self::unitResult([self::product(true, '2026-12-29 09:00:00')], 6.0);
        self::assertSame([0.0, 115.0], [$paid['owed'], $paid['paid_out']]);
        self::assertSame(24.0, self::change($paid));
    }

    public function testAPayoutStillToComeIsOwed(): void
    {
        self::assertSame(115.0, self::unitResult([self::product(true, '2027-01-02 09:00:00')])['owed']);
    }

    public function testPartsSoldSoFarChangeThePotByTheirProfit(): void
    {
        $result = self::unitResult([self::product(true, null, 40.0), self::product(false, null, 43.0)], 6.0);
        self::assertSame(67.0, $result['profit']);
        self::assertSame(67.0, self::change($result));
    }

    public function testACancelledOrderCostsNothing(): void
    {
        $result = self::unitResult([], 0.0, ['ebay_order_status' => 'Cancelled']);
        self::assertTrue($result['cancelled']);
        self::assertSame([0.0, 0.0], [$result['cost'], $result['stock']]);
    }

    public function testAReturnLosesWhatWasNotRefunded(): void
    {
        $result = self::unitResult([], 0.0, ['status' => 'returned_to_seller', 'refund_amount' => 80]);
        self::assertSame([3.0, -3.0], [$result['cost'], $result['profit']]);
        self::assertSame(-3.0, self::change($result));
    }
}
