<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Test\Unit\Model\Metrics;

use GhostFrog\Youtube\Model\Metrics\Maths;
use PHPUnit\Framework\TestCase;

final class MathsTest extends TestCase
{
    private const NOW = 1766000000;

    private static function videos(array $views, int $firstAge = 10): array
    {
        return array_map(static fn(int $count, int $i): array =>
            ['published' => self::NOW - ($firstAge + $i) * 86400, 'views' => $count], $views, array_keys($views));
    }

    public function testMedian(): void
    {
        self::assertSame(3.0, Maths::median([5, 1, 3]));
        self::assertSame(2.5, Maths::median([4, 1, 2, 3]));
        self::assertNull(Maths::median([]));
    }

    public function testBaselineUsesOnlySettledVideosAndNeedsFive(): void
    {
        self::assertSame(['median' => 300.0, 'size' => 5], Maths::baseline(self::videos([100, 200, 300, 400, 90000]), self::NOW));
        self::assertNull(Maths::baseline(self::videos([100, 200, 300, 400]), self::NOW));
        // Ages 4 to 8 days: only two are a week old.
        self::assertNull(Maths::baseline(self::videos([100, 200, 300, 400, 500], 4), self::NOW));
    }

    public function testBaselineStopsAtTheLastThirty(): void
    {
        $result = Maths::baseline(self::videos([...array_fill(0, 30, 100), ...array_fill(0, 40, 9000)]), self::NOW);
        self::assertSame(['median' => 100.0, 'size' => 30], $result);
    }

    public function testOutlierIsTimesUsualOnceSettled(): void
    {
        self::assertSame(4.2, Maths::outlier(4200, self::NOW - 8 * 86400, 1000.0, self::NOW));
        self::assertNull(Maths::outlier(4200, self::NOW - 3 * 86400, 1000.0, self::NOW));
        self::assertNull(Maths::outlier(4200, self::NOW - 8 * 86400, null, self::NOW));
        self::assertNull(Maths::outlier(4200, self::NOW - 8 * 86400, 0.0, self::NOW));
    }

    public function testVelocityUsesTheLastReadingWithinTwoDays(): void
    {
        $hour = static fn(float $h): int => self::NOW + (int)($h * 3600);
        self::assertSame(50.0, Maths::velocity(self::NOW, [$hour(6) => 600, $hour(40) => 2000, $hour(60) => 90000]));
        self::assertNull(Maths::velocity(self::NOW, [$hour(1) => 600]));
        self::assertNull(Maths::velocity(self::NOW, [$hour(60) => 600]));
    }

    public function testEngagement(): void
    {
        self::assertSame(0.05, Maths::engagement(1000, 45, 5));
        self::assertSame(0.045, Maths::engagement(1000, 45, null));
        self::assertNull(Maths::engagement(1000, null, 5));
        self::assertNull(Maths::engagement(0, 0, 0));
    }
}
