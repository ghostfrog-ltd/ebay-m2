<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Review;

/**
 * Splits Claude's questions per day between the Shadows, so one that runs first cannot use them all. Pure, for
 * tests.
 */
final class Allowance
{
    /**
     * Each Shadow's questions per day. A Shadow with its own limit gets that; the others share what is left of the
     * total equally, the odd ones going to the first.
     *
     * @param array<int, ?int> $limits Shadow ID => its own limit, or null for an equal share.
     * @return array<int, int> Shadow ID => questions per day.
     */
    public static function shares(int $total, array $limits): array
    {
        $total = max(0, $total);
        $own = array_map(static fn(int $limit): int => min($total, max(0, $limit)),
            array_filter($limits, static fn(?int $limit): bool => $limit !== null));
        $sharing = array_keys(array_filter($limits, static fn(?int $limit): bool => $limit === null));
        $left = max(0, $total - array_sum($own));
        $shares = $own;
        foreach ($sharing as $index => $id) {
            $shares[$id] = intdiv($left, count($sharing)) + ($index < $left % count($sharing) ? 1 : 0);
        }
        ksort($shares);
        return $shares;
    }

    /** New questions a Shadow may still ask now: within its share, and never past the total for everyone. */
    public static function left(int $total, int $askedByAll, int $share, int $askedByShadow): int
    {
        return max(0, min($total - $askedByAll, $share - $askedByShadow));
    }
}
