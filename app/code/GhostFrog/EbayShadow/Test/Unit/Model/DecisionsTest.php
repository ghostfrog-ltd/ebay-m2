<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model;

use GhostFrog\EbayShadow\Model\Decisions;
use PHPUnit\Framework\TestCase;

final class DecisionsTest extends TestCase
{
    private static function sale(int $daysAgo, int $now): array
    {
        return ['final_price' => 100, 'end_time' => gmdate('Y-m-d H:i:s', $now - $daysAgo * 86400)];
    }

    public function testUsesOnlyRecentSalesWhenThereAreEnough(): void
    {
        $now = strtotime('2026-12-06 12:00:00 UTC');
        $sales = [self::sale(200, $now), self::sale(60, $now), self::sale(10, $now)];
        self::assertCount(2, Decisions::recentOrAll($sales, $now, 2));
    }

    public function testFallsBackToTheYearWhenTooFewRecentSales(): void
    {
        $now = strtotime('2026-12-06 12:00:00 UTC');
        $sales = [self::sale(200, $now), self::sale(150, $now), self::sale(10, $now)];
        self::assertCount(3, Decisions::recentOrAll($sales, $now, 2));
    }

    public function testReviewMarkStopsAWorkingItem(): void
    {
        self::assertTrue(Decisions::needsReview(['text_review' => 1, 'visual_review' => 0], false));
        self::assertTrue(Decisions::needsReview(['text_review' => 0, 'visual_review' => 1], false));
        self::assertFalse(Decisions::needsReview(['text_review' => 0, 'visual_review' => 0], false));
    }

    public function testReviewMarkDoesNotStopARepair(): void
    {
        self::assertFalse(Decisions::needsReview(['text_review' => 1, 'visual_review' => 1], true));
    }

    public function testWaitsUntilCoreHasTheDescription(): void
    {
        self::assertTrue(Decisions::detailsPending([]));
        self::assertTrue(Decisions::detailsPending(['details_at' => null]));
        self::assertTrue(Decisions::detailsPending(['details_at' => '']));
        self::assertFalse(Decisions::detailsPending(['details_at' => '2026-12-21T13:13:07Z']));
    }

    public function testClaudeAnswersCountFromWhenTheDescriptionWasChecked(): void
    {
        self::assertSame('2026-12-21 13:13:07', Decisions::detailsSince(['details_at' => '2026-12-21T13:13:07Z']));
        self::assertNull(Decisions::detailsSince(['details_at' => null]));
    }

    public function testFirstStalePriceWaitsForTheLastHourCheck(): void
    {
        $now = strtotime('2026-12-11 20:10:02 UTC');
        self::assertTrue(Decisions::awaitsPriceCheck('stale_price', '2026-12-11 21:09:23', $now));
    }

    public function testStalePriceNearTheEndIsRecorded(): void
    {
        $now = strtotime('2026-12-11 21:00:02 UTC');
        self::assertFalse(Decisions::awaitsPriceCheck('stale_price', '2026-12-11 21:09:23', $now));
    }

    public function testOtherReasonsAreRecordedAtOnce(): void
    {
        $now = strtotime('2026-12-11 20:10:02 UTC');
        self::assertFalse(Decisions::awaitsPriceCheck('review_needed', '2026-12-11 21:09:23', $now));
        self::assertFalse(Decisions::awaitsPriceCheck(null, '2026-12-11 21:09:23', $now));
    }
}
