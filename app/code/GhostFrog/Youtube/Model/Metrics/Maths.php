<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Metrics;

/** How the scores are worked out. Pure, for tests. */
final class Maths
{
    /** Views have mostly settled by then, so a new video is never compared with old ones. */
    public const SETTLED_DAYS = 7;
    private const BASELINE_VIDEOS = 30;
    private const BASELINE_MIN = 5;
    private const VELOCITY_HOURS = 48;
    /** A first reading minutes after publishing would give a wild rate. */
    private const VELOCITY_MIN_HOURS = 3;

    public static function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $middle = intdiv(count($values), 2);
        return count($values) % 2 ? (float)$values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    /**
     * A channel's usual views for one format: the median of its last 30 settled videos, or null below 5.
     *
     * @param list<array{published: int, views: ?int}> $videos
     * @return array{median: float, size: int}|null
     */
    public static function baseline(array $videos, int $now): ?array
    {
        $videos = array_filter($videos, static fn(array $v): bool => $v['views'] !== null
            && self::settled($v['published'], $now));
        usort($videos, static fn($a, $b) => $b['published'] <=> $a['published']);
        $views = array_column(array_slice($videos, 0, self::BASELINE_VIDEOS), 'views');
        return count($views) < self::BASELINE_MIN ? null : ['median' => self::median($views), 'size' => count($views)];
    }

    public static function settled(int $published, int $now): bool
    {
        return $now - $published >= self::SETTLED_DAYS * 86400;
    }

    /** Views over the channel's median, once settled. */
    public static function outlier(?int $views, int $published, ?float $median, int $now): ?float
    {
        return $views === null || !$median || !self::settled($published, $now) ? null : round($views / $median, 2);
    }

    /**
     * Views an hour since publishing, at the last reading in the first 48 hours.
     *
     * @param array<int, int> $readings Time => views.
     */
    public static function velocity(int $published, array $readings): ?float
    {
        ksort($readings);
        $rate = null;
        foreach ($readings as $time => $views) {
            $hours = ($time - $published) / 3600;
            if ($hours >= self::VELOCITY_MIN_HOURS && $hours <= self::VELOCITY_HOURS) {
                $rate = round($views / $hours, 2);
            }
        }
        return $rate;
    }

    /** Likes and comments over views. Hidden likes leave it unknown; comments switched off count as none. */
    public static function engagement(?int $views, ?int $likes, ?int $comments): ?float
    {
        return !$views || $likes === null ? null : round(($likes + (int)$comments) / $views, 5);
    }
}
