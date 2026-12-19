<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model;

use GhostFrog\Youtube\Model\Metrics\Maths;

/**
 * The plan's week-six gate: carry on only if making them was enjoyable and at least one held people unusually well.
 * Pure, for tests.
 */
final class Gate
{
    public const VIDEOS = 6;
    private const ENJOYED = 3.5;
    /** "Unusually good" watch time: this many times the usual of the others. */
    private const STANDOUT = 1.25;

    /**
     * @param list<array{enjoyed: ?int, average_viewed: ?float}> $reviews One per published episode.
     * @return array{published: int, enjoyed: ?float, standout: ?float, go: ?bool} go is null until there is enough to say.
     */
    public static function check(array $reviews): array
    {
        $enjoyed = array_filter(array_column($reviews, 'enjoyed'), static fn($v): bool => $v !== null);
        $viewed = array_map('floatval', array_filter(array_column($reviews, 'average_viewed'), static fn($v): bool => $v !== null));
        $liked = $enjoyed === [] ? null : round(array_sum($enjoyed) / count($enjoyed), 1);
        $standout = null;
        if (count($viewed) >= 3) {
            rsort($viewed);
            $others = Maths::median(array_slice($viewed, 1));
            $standout = $others > 0 ? round($viewed[0] / $others, 2) : null;
        }
        $ready = count($reviews) >= self::VIDEOS && $liked !== null && $standout !== null;
        return ['published' => count($reviews), 'enjoyed' => $liked, 'standout' => $standout,
            'go' => $ready ? $liked >= self::ENJOYED && $standout >= self::STANDOUT : null];
    }
}
