<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model\Engine;

use GhostFrog\EbayShadow\Model\Engine\BuyNowOutcome;
use PHPUnit\Framework\TestCase;

final class BuyNowOutcomeTest extends TestCase
{
    private const DECIDED = '2026-12-13 15:00:00';

    private static function outcome(string $status, ?string $end, array $extra = []): array
    {
        return $extra + ['status' => $status, 'end_time' => $end, 'final_price_shown' => null, 'last_seen_at' => null,
            'checked_at' => null];
    }

    private static function now(string $at = '2026-12-14 12:00:00'): int
    {
        return strtotime($at . ' UTC');
    }

    public function testSoldBeforeShadowCouldBuyIsLost(): void
    {
        $result = BuyNowOutcome::resolve(self::DECIDED, 90.0,
            self::outcome('sold', '2026-12-13 15:01:00', ['final_price_shown' => 90.0]), self::now(), 7);
        self::assertSame(['result' => 'lost', 'reason' => 'sold_first', 'price' => null, 'final_price' => 90.0], $result);
    }

    public function testSoldLaterMeansShadowBoughtItAtTheAskingPrice(): void
    {
        $result = BuyNowOutcome::resolve(self::DECIDED, 89.99,
            self::outcome('sold', '2026-12-13 18:00:00', ['final_price_shown' => 89.99]), self::now(), 7);
        self::assertSame('won', $result['result']);
        self::assertSame(89.99, $result['price']);
    }

    public function testEndedLaterWithoutAVerifiedPriceStillCounts(): void
    {
        $result = BuyNowOutcome::resolve(self::DECIDED, 50.0, self::outcome('ended', '2026-12-15 09:00:00'),
            self::now(), 7);
        self::assertSame('won', $result['result']);
    }

    public function testSeenLiveAfterTheDecisionIsBought(): void
    {
        $result = BuyNowOutcome::resolve(self::DECIDED, 50.0,
            self::outcome('live', null, ['checked_at' => '2026-12-15 10:00:00']), self::now(), 7);
        self::assertSame('won', $result['result']);
    }

    public function testLiveButNotCheckedSinceWaits(): void
    {
        $result = BuyNowOutcome::resolve(self::DECIDED, 50.0,
            self::outcome('live', null, ['checked_at' => '2026-12-13 15:01:00']), self::now(), 7);
        self::assertSame('pending', $result['result']);
    }

    public function testSeenInSearchAfterTheDecisionIsNotEnough(): void
    {
        // Search lags eBay: listing 733942 sold at 10:07 and was still in search results at 10:08.
        foreach (['live', 'unknown'] as $status) {
            $result = BuyNowOutcome::resolve(self::DECIDED, 50.0,
                self::outcome($status, null, ['last_seen_at' => '2026-12-13 15:03:00']), self::now(), 7);
            self::assertSame('pending', $result['result'], $status);
        }
    }

    public function testNoOutcomeAfterTheVoidPeriodIsVoid(): void
    {
        $result = BuyNowOutcome::resolve(self::DECIDED, 50.0, self::outcome('unknown', null),
            self::now('2026-12-21 12:00:00'), 7);
        self::assertSame(['result' => 'void', 'reason' => 'no_outcome', 'price' => null, 'final_price' => null], $result);
    }

    public function testMissingListingIsVoid(): void
    {
        self::assertSame('void', BuyNowOutcome::resolve(self::DECIDED, 50.0, null, self::now(), 7)['result']);
    }
}
