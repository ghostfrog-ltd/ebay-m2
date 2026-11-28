<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Test\Unit\Model\Demand;

use GhostFrog\EbayInsights\Model\Demand\Builder;
use PHPUnit\Framework\TestCase;

final class BuilderTest extends TestCase
{
    public function testMaxBuyOfAFewPoundsOnACheapItemHasNoMargin(): void
    {
        // Galaxy A14: £1.17 against a £50 median, which showed as 2,564% ROI.
        self::assertFalse(Builder::hasMargin(1.17, 50.0));
        // iPhone 11: £5.01 against £77.89.
        self::assertFalse(Builder::hasMargin(5.01, 77.89));
        self::assertFalse(Builder::hasMargin(0.0, 50.0));
        // iPhone 11 128GB: £12.80 against £85.75 (15%) read as 391% ROI.
        self::assertFalse(Builder::hasMargin(12.80, 85.75));
        self::assertFalse(Builder::hasMargin(10.0, 400.0));
    }

    public function testMaxBuyWithRealMarginIsKept(): void
    {
        self::assertTrue(Builder::hasMargin(10.0, 40.0));
        self::assertTrue(Builder::hasMargin(125.40, 226.44));
    }
}
