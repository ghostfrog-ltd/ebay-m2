<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model\Review;

use GhostFrog\EbayShadow\Model\Review\Spend;
use PHPUnit\Framework\TestCase;

final class SpendTest extends TestCase
{
    public function testTokensAndSearchesArePricedByModel(): void
    {
        self::assertEqualsWithDelta(0.054, Spend::cost('claude-opus-5-5', 10000, 700, 0, 0, 0), 1e-9);
        self::assertEqualsWithDelta(0.084, Spend::cost('claude-opus-5-5', 10000, 700, 0, 0, 3), 1e-9);
        self::assertEqualsWithDelta(0.027, Spend::cost('claude-sonnet-5-5', 10000, 700, 0, 0, 0), 1e-9);
    }

    public function testCachedTokensAreInsideTheInputTotal(): void
    {
        // 6,000 at full price, 4,000 read from the cache; then the same 4,000 written for an hour.
        self::assertEqualsWithDelta(0.0248, Spend::cost('claude-opus-5-5', 10000, 0, 4000, 0, 0), 1e-9);
        self::assertEqualsWithDelta(0.056, Spend::cost('claude-opus-5-5', 10000, 0, 0, 4000, 0), 1e-9);
    }

    public function testAnUnknownModelIsNeverUnderstated(): void
    {
        self::assertGreaterThan(Spend::cost('claude-fable-5-2', 10000, 700, 0, 0, 0),
            Spend::cost('claude-next', 10000, 700, 0, 0, 0));
    }
}
