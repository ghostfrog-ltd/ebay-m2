<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Test\Unit\Model\Profit;

use GhostFrog\EbayLedger\Model\Profit\Calculator;
use PHPUnit\Framework\TestCase;

class CalculatorTest extends TestCase
{
    public function testProductProfit(): void
    {
        $result = Calculator::product([
            'sale_price' => '95.00', 'postage_charged' => '4.50', 'refunded' => '5.00', 'allocated_cost' => '20.66',
            'ebay_fees' => '12.08', 'label_fees' => '3.35', 'postage_cost' => null, 'packaging' => '1.20', 'other_costs' => '0',
        ]);
        // 95 + 4.50 - 5 = 94.50 in; 20.66 + 12.08 + 3.35 + 1.20 = 37.29 out.
        $this->assertSame(['income' => 94.5, 'postage_total' => 3.35, 'costs' => 37.29, 'profit' => 57.21], $result);
    }

    /** Everything spent is either in the profit or still in stock. */
    private static function assertAddsUp(float $spent, array $unit): void
    {
        self::assertSame(round((float)$unit['profit'], 2), round($unit['sold_for'] - $unit['fees'] - $spent + $unit['unsold_cost'], 2));
    }

    private static function sold(array $row): array
    {
        return $row + ['sold' => true, 'payout_at' => null] + Calculator::product($row);
    }

    /** A £32.97 console with a £32 card reader, sold for £105 with no fees. */
    public function testWholeItemWithARepair(): void
    {
        $unit = ['total_cost' => '32.97', 'refund_amount' => '0.00', 'status' => 'sold'];
        $result = Calculator::unit($unit, [self::sold(['sale_price' => '105.00', 'allocated_cost' => '32.97'])], 32.00);
        $this->assertSame(['profit' => 40.03, 'complete' => true, 'unsold_cost' => 0.0, 'sold_for' => 105.0, 'fees' => 0.0,
            'sold_cost' => 32.97, 'extra_costs' => 32.0], $result);
        self::assertAddsUp(64.97, $result);
    }

    public function testPartlySoldUnit(): void
    {
        $unit = ['total_cost' => '32.97', 'refund_amount' => '0', 'status' => 'partly_sold'];
        $result = Calculator::unit($unit, [
            self::sold(['sale_price' => 95, 'ebay_fees' => 12, 'allocated_cost' => 20.66, 'packaging' => 1.20]),
            ['sold' => false, 'allocated_cost' => 12.31, 'packaging' => 0.80],
        ], 2.00);
        $this->assertSame([59.14, false, 13.11], [$result['profit'], $result['complete'], $result['unsold_cost']]);
        self::assertAddsUp(32.97 + 2.00 + 1.20 + 0.80, $result);
    }

    public function testPlanningAnItemDoesNotLoseItsRepairFromStock(): void
    {
        $unit = ['total_cost' => '32.97', 'refund_amount' => '0', 'status' => 'planned'];
        foreach ([[], [['sold' => false, 'allocated_cost' => 32.97]]] as $products) {
            $result = Calculator::unit($unit, $products, 32.00);
            $this->assertSame([null, false, 64.97], [$result['profit'], $result['complete'], $result['unsold_cost']]);
            self::assertAddsUp(64.97, $result);
        }
    }

    public function testReturnedUnitIsRefundLessCost(): void
    {
        $unit = ['total_cost' => '32.97', 'refund_amount' => '28.17', 'status' => 'returned_to_seller'];
        $result = Calculator::unit($unit, [], 2.00);
        $this->assertSame([-6.80, true, 0.0], [$result['profit'], $result['complete'], $result['unsold_cost']]);
    }

    public function testWritingOffTheRestKeepsWhatDidSell(): void
    {
        $unit = ['total_cost' => '32.97', 'refund_amount' => '0', 'status' => 'written_off'];
        $result = Calculator::unit($unit, [
            self::sold(['sale_price' => 20, 'allocated_cost' => 20.66]), ['sold' => false, 'allocated_cost' => 12.31, 'packaging' => 1],
        ], 0.0);
        $this->assertSame(-13.97, $result['profit']);
        self::assertAddsUp(33.97, $result);
    }

    public function testReceivedSplitsPaidFromOwed(): void
    {
        $product = static fn(?string $payoutAt) => ['sold' => true, 'income' => 50, 'ebay_fees' => 4, 'label_fees' => 3, 'payout_at' => $payoutAt];
        $this->assertSame(['paid_out' => 43.0, 'owed' => 86.0], Calculator::received(
            [$product('2026-12-16 22:00:00'), $product(null), $product('2026-12-24 09:00:00'), ['sold' => false]], '2026-12-20 00:00:00'));
    }

    public function testDays(): void
    {
        $this->assertSame(2.5, Calculator::days('2026-11-27 00:00:00', '2026-11-29 12:00:00'));
        $this->assertSame(3.0, Calculator::days('2026-11-27', '2026-11-30'));
        $this->assertNull(Calculator::days(null, '2026-11-30'));
        $this->assertSame(2.0, Calculator::average([1.0, null, 3.0]));
    }
}
