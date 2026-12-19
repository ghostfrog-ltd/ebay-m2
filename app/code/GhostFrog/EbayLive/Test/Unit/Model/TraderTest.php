<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Test\Unit\Model;

use GhostFrog\EbayLive\Model\Trader;
use PHPUnit\Framework\TestCase;

final class TraderTest extends TestCase
{
    public function testTheLowerOfTheTwoItemLimitsWins(): void
    {
        self::assertSame(20.0, Trader::itemPercent(80.0, 100.0, 500.0));
        self::assertSame(80.0, Trader::itemPercent(80.0, 100.0, 110.0));
    }

    public function testNoMaximumCostLeavesTheShareOfThePot(): void
    {
        self::assertSame(80.0, Trader::itemPercent(80.0, 0.0, 500.0));
    }
}
