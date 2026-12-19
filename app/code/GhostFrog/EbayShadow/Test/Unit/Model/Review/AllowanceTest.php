<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model\Review;

use GhostFrog\EbayShadow\Model\Review\Allowance;
use PHPUnit\Framework\TestCase;

final class AllowanceTest extends TestCase
{
    public function testOneShadowHasTheWholeLimit(): void
    {
        self::assertSame([1 => 25], Allowance::shares(25, [1 => null]));
    }

    public function testShadowsShareEquallyWithTheOddOneToTheFirst(): void
    {
        self::assertSame([1 => 13, 4 => 12], Allowance::shares(25, [1 => null, 4 => null]));
        self::assertSame([1 => 9, 2 => 8, 3 => 8], Allowance::shares(25, [1 => null, 2 => null, 3 => null]));
    }

    public function testAnOwnLimitComesOutOfTheTotalFirst(): void
    {
        self::assertSame([1 => 10, 2 => 5, 3 => 10], Allowance::shares(25, [1 => null, 2 => 5, 3 => null]));
        self::assertSame([1 => 25, 2 => 0], Allowance::shares(25, [1 => null, 2 => 0]));
    }

    public function testOwnLimitsNeverPassTheTotal(): void
    {
        self::assertSame([1 => 0, 2 => 25], Allowance::shares(25, [1 => null, 2 => 40]));
        self::assertSame([], Allowance::shares(25, []));
        self::assertSame([1 => 0], Allowance::shares(0, [1 => null]));
    }

    public function testLeftStopsAtTheShareAndAtTheTotal(): void
    {
        self::assertSame(3, Allowance::left(25, 10, 13, 10));
        self::assertSame(1, Allowance::left(25, 24, 13, 0), 'another Shadow used the rest before this one was added');
        self::assertSame(0, Allowance::left(25, 20, 12, 15));
    }
}
