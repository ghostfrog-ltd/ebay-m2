<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Test\Unit\Model\Demand;

use GhostFrog\EbayInsights\Model\Demand\Statistics;
use PHPUnit\Framework\TestCase;

final class StatisticsTest extends TestCase
{
    public function testMedianOfOddAndEvenCounts(): void
    {
        self::assertSame(3.0, Statistics::median([5, 1, 3]));
        self::assertSame(2.5, Statistics::median([4, 1, 3, 2]));
    }

    public function testQuartilesUseMedianOfHalves(): void
    {
        self::assertSame([2.5, 6.5], Statistics::quartiles([1, 2, 3, 4, 5, 6, 7, 8]));
        // Odd count: the middle value (5) is in neither half.
        self::assertSame([2.0, 8.0], Statistics::quartiles([1, 2, 3, 5, 7, 8, 9]));
    }

    public function testSpreadUsesRangeBelowEightSales(): void
    {
        $spread = Statistics::spread([90.0, 100.0, 120.0]);
        self::assertSame(['low' => 90.0, 'high' => 120.0, 'basis' => 'range', 'percent' => 30.0], $spread);
    }

    public function testSpreadUsesIqrFromEightSales(): void
    {
        $spread = Statistics::spread([10.0, 95, 98, 100, 100, 102, 105, 500]);
        self::assertSame('iqr', $spread['basis']);
        self::assertSame(96.5, $spread['low']);
        self::assertSame(103.5, $spread['high']);
    }

    public function testTrendComparesEarlierAndLaterHalvesInSaleOrder(): void
    {
        $sales = [
            ['2026-11-01 10:00:00', 120.0], ['2026-09-01 10:00:00', 100.0], ['2026-09-08 10:00:00', 100.0],
            ['2026-10-15 10:00:00', 110.0], ['2026-11-05 10:00:00', 120.0], ['2026-09-15 10:00:00', 100.0],
        ];
        self::assertSame(20.0, Statistics::trend($sales));
    }

    public function testNoTrendFromFewSales(): void
    {
        self::assertNull(Statistics::trend([['2026-09-01', 1.0], ['2026-09-02', 2.0], ['2026-09-03', 3.0]]));
    }

    public function testIsoWeekAndDaysCovered(): void
    {
        self::assertSame('2026-W53', Statistics::week('2027-01-01 12:00:00'));
        self::assertSame(1, Statistics::daysCovered('2026-11-28 01:00:00', '2026-11-28 23:00:00'));
        self::assertSame(91, Statistics::daysCovered('2026-08-30 00:00:00', '2026-11-28 23:59:59'));
    }
}
