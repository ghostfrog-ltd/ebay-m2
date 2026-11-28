<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Test\Unit\Model\Demand;

use GhostFrog\EbayInsights\Model\Demand\Score;
use PHPUnit\Framework\TestCase;

final class ScoreTest extends TestCase
{
    public function testSteadyRegularSellerScoresHigh(): void
    {
        // 30 sales in all 13 weeks, 25 sellers, 70% sell-through, 20% spread, +5% trend.
        self::assertEqualsWithDelta(90.3, Score::calculate(30, 13, 13, 25, 70.0, 20.0, 5.0), 0.2);
    }

    public function testOneOffSaleScoresLow(): void
    {
        self::assertLessThan(25.0, Score::calculate(1, 1, 13, 1, 100.0, 0.0, null));
    }

    public function testMoreSalesScoreHigherAllElseEqual(): void
    {
        self::assertGreaterThan(Score::calculate(10, 6, 13, 8, 60.0, 15.0, 0.0),
            Score::calculate(40, 6, 13, 8, 60.0, 15.0, 0.0));
    }

    public function testSalesSpreadOverMoreWeeksScoreHigher(): void
    {
        // Same 20 sales: bunched into two weeks is a spike, spread over twelve is repeat demand.
        self::assertGreaterThan(Score::calculate(20, 2, 13, 15, 60.0, 15.0, 0.0),
            Score::calculate(20, 12, 13, 15, 60.0, 15.0, 0.0));
    }

    public function testMoreSellersScoreHigher(): void
    {
        self::assertGreaterThan(Score::calculate(20, 10, 13, 2, 60.0, 15.0, 0.0),
            Score::calculate(20, 10, 13, 18, 60.0, 15.0, 0.0));
    }

    public function testHigherSellThroughScoresHigher(): void
    {
        self::assertGreaterThan(Score::calculate(20, 10, 13, 15, 30.0, 15.0, 0.0),
            Score::calculate(20, 10, 13, 15, 80.0, 15.0, 0.0));
    }

    public function testUnstablePriceScoresLower(): void
    {
        $steady = Score::calculate(20, 10, 13, 15, 60.0, 10.0, 0.0);
        self::assertGreaterThan(Score::calculate(20, 10, 13, 15, 60.0, 80.0, 0.0), $steady);
        self::assertGreaterThan(Score::calculate(20, 10, 13, 15, 60.0, 10.0, -40.0), $steady);
    }

    public function testUnknownSellersAndSellThroughAreNeutral(): void
    {
        $parts = Score::parts(20, 10, 13, null, null, 10.0, null);
        self::assertSame(Score::UNKNOWN, $parts['sellers']);
        self::assertSame(Score::UNKNOWN, $parts['sell_through']);
        self::assertGreaterThan(0.0, Score::calculate(20, 10, 13, null, null, 10.0, null));
    }

    public function testNoSellThroughScoresZero(): void
    {
        self::assertSame(0.0, Score::calculate(20, 10, 13, 15, 0.0, 10.0, 0.0));
    }

    public function testScoreStaysWithinZeroToHundred(): void
    {
        self::assertLessThanOrEqual(100.0, Score::calculate(10000, 50, 13, 10000, 100.0, 0.0, 0.0));
        self::assertGreaterThanOrEqual(0.0, Score::calculate(0, 0, 13, 0, 0.0, 500.0, 300.0));
    }

    public function testWeightsSumToOne(): void
    {
        self::assertEqualsWithDelta(1.0, array_sum(Score::WEIGHTS), 1e-9);
    }
}
