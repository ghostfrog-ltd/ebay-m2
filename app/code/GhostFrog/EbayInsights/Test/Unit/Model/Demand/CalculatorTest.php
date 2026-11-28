<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Test\Unit\Model\Demand;

use GhostFrog\EbayInsights\Model\Demand\Calculator;
use PHPUnit\Framework\TestCase;

final class CalculatorTest extends TestCase
{
    private const NOW = '2026-11-28 12:00:00';

    private static function sale(string $key, string $grade, float $price, string $end, array $extra = []): array
    {
        static $id = 0;
        return $extra + [
            'item_id' => (string)++$id, 'model_key' => $key, 'condition_grade' => $grade,
            'category' => 'ebay-apple', 'final_price' => $price, 'end_time' => $end,
            'sale_type' => 'auction', 'seller' => null, 'created_at' => null,
        ];
    }

    public function testOneRowPerModelAndGrade(): void
    {
        $rows = (new Calculator())->rows([
            self::sale('iphone-13', 'B', 300, '2026-10-01 10:00:00'),
            self::sale('iphone-13', 'B', 320, '2026-10-09 10:00:00'),
            self::sale('iphone-13', 'A', 380, '2026-10-02 10:00:00'),
            self::sale('ipad-9', 'B', 150, '2026-10-03 10:00:00'),
        ], [], 13, '2026-08-28 00:00:00', self::NOW);

        $keys = array_map(static fn(array $r): string => $r['model_key'] . '/' . $r['condition_grade'], $rows);
        sort($keys);
        self::assertSame(['ipad-9/B', 'iphone-13/A', 'iphone-13/B'], $keys);
    }

    public function testCountsWeeksSellersAndSellThrough(): void
    {
        $rows = (new Calculator())->rows([
            self::sale('k', 'B', 100, '2026-08-01 10:00:00', ['seller' => 'Alice']),
            self::sale('k', 'B', 100, '2026-09-01 10:00:00', ['seller' => 'alice']),
            self::sale('k', 'B', 110, '2026-09-02 10:00:00', ['seller' => 'bob']),
            self::sale('k', 'B', 90, '2026-09-20 10:00:00'),
            // Buy It Now: counted as a sale, but not in sell-through.
            self::sale('k', 'B', 95, '2026-09-19 10:00:00', ['sale_type' => 'bin']),
        ], ['k' => ['B' => ['sold' => 1, 'unsold' => 6]]], 13, '2026-08-28 00:00:00', self::NOW);

        $row = $rows[0];
        self::assertSame(5, $row['sales_count']);
        self::assertSame(3, $row['distinct_weeks']);
        self::assertSame(2, $row['distinct_sellers']);
        self::assertSame(3, $row['seller_known_sales']);
        // Three verified auction sales since outcomes began plus one unverified, against six unsold.
        self::assertSame(4, $row['ended_sold']);
        self::assertSame(6, $row['ended_unsold']);
        self::assertSame(40.0, $row['sell_through_percent']);
        self::assertSame(100.0, $row['median_price']);
        self::assertSame('range', $row['spread_basis']);
        self::assertSame(51, $row['days_covered']);
        self::assertSame(self::NOW, $row['rebuilt_at']);
    }

    public function testNoSellThroughFromFewerThanTenEndings(): void
    {
        $rows = (new Calculator())->rows([
            self::sale('k', 'B', 100, '2026-09-01 10:00:00'),
            self::sale('k', 'B', 100, '2026-09-08 10:00:00'),
        ], ['k' => ['B' => ['sold' => 0, 'unsold' => 7]]], 13, '2026-08-28 00:00:00', self::NOW);

        // Nine endings: blank rather than a figure that rests on almost nothing.
        self::assertSame(9, $rows[0]['ended_sold'] + $rows[0]['ended_unsold']);
        self::assertNull($rows[0]['sell_through_percent']);
    }

    public function testDaysToSellUseBuyItNowSalesOnly(): void
    {
        $rows = (new Calculator())->rows([
            self::sale('k', 'B', 100, '2026-09-11 00:00:00', ['sale_type' => 'bin', 'created_at' => '2026-09-01 00:00:00']),
            self::sale('k', 'B', 100, '2026-09-05 00:00:00', ['sale_type' => 'bin', 'created_at' => '2026-09-01 00:00:00']),
            self::sale('k', 'B', 100, '2026-09-08 00:00:00', ['sale_type' => 'auction', 'created_at' => '2026-09-01 00:00:00']),
        ], [], 13, '2026-08-28 00:00:00', self::NOW);

        self::assertSame(7.0, $rows[0]['median_days_to_sell']);
        self::assertSame(2, $rows[0]['days_to_sell_samples']);
    }

    public function testUnknownSellersStayNull(): void
    {
        $rows = (new Calculator())->rows([self::sale('k', 'B', 100, '2026-09-01 10:00:00')], [], 13,
            '2026-08-28 00:00:00', self::NOW);
        self::assertNull($rows[0]['distinct_sellers']);
        self::assertNull($rows[0]['median_days_to_sell']);
    }
}
