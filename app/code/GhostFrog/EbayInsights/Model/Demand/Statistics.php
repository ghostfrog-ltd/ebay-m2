<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model\Demand;

/** Price and timing statistics for one cohort of sales. Pure functions. */
final class Statistics
{
    /** Below this many sales the spread is min to max instead of the interquartile range. */
    public const IQR_MIN_SALES = 8;

    /** Below this many sales there is no trend: two halves of one or two sales say nothing. */
    public const TREND_MIN_SALES = 6;

    /** @param list<float> $values */
    public static function median(array $values): float
    {
        if ($values === []) {
            throw new \InvalidArgumentException('Median of no values');
        }
        sort($values, SORT_NUMERIC);
        $count = count($values);
        return ($values[intdiv($count - 1, 2)] + $values[intdiv($count, 2)]) / 2;
    }

    /**
     * Lower and upper quartile by the median-of-halves method; the middle value of an odd count is left out.
     *
     * @param list<float> $values
     * @return array{0: float, 1: float}
     */
    public static function quartiles(array $values): array
    {
        sort($values, SORT_NUMERIC);
        $half = intdiv(count($values), 2);
        if ($half === 0) {
            return [$values[0], $values[0]];
        }
        return [self::median(array_slice($values, 0, $half)), self::median(array_slice($values, -$half))];
    }

    /**
     * Price spread: interquartile range from IQR_MIN_SALES sales, min to max below that.
     *
     * @param list<float> $prices
     * @return array{low: float, high: float, basis: string, percent: float}
     */
    public static function spread(array $prices): array
    {
        if (count($prices) >= self::IQR_MIN_SALES) {
            [$low, $high] = self::quartiles($prices);
            $basis = 'iqr';
        } else {
            [$low, $high] = [min($prices), max($prices)];
            $basis = 'range';
        }
        $median = self::median($prices);
        return [
            'low' => round($low, 2),
            'high' => round($high, 2),
            'basis' => $basis,
            'percent' => $median > 0 ? round(100 * ($high - $low) / $median, 1) : 0.0,
        ];
    }

    /**
     * Percent change from the median of the earlier half of the sales to the median of the later half, in sale
     * order. With an odd count the middle sale is in neither half. Null below TREND_MIN_SALES.
     *
     * @param list<array{0: string, 1: float}> $sales [end time, price]
     */
    public static function trend(array $sales): ?float
    {
        if (count($sales) < self::TREND_MIN_SALES) {
            return null;
        }
        usort($sales, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        $half = intdiv(count($sales), 2);
        $earlier = self::median(array_column(array_slice($sales, 0, $half), 1));
        $later = self::median(array_column(array_slice($sales, -$half), 1));
        return $earlier > 0 ? round(100 * ($later - $earlier) / $earlier, 1) : null;
    }

    /** ISO year and week of a UTC datetime, such as 2026-W48. */
    public static function week(string $utc): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->format('o-\WW');
    }

    /** Whole days from the first to the last datetime, counting both days. */
    public static function daysCovered(string $firstUtc, string $lastUtc): int
    {
        $utc = new \DateTimeZone('UTC');
        $first = new \DateTimeImmutable(substr($firstUtc, 0, 10), $utc);
        $last = new \DateTimeImmutable(substr($lastUtc, 0, 10), $utc);
        return (int)$first->diff($last)->days + 1;
    }
}
