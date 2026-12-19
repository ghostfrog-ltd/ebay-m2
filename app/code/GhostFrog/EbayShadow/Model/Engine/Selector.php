<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Engine;

/**
 * Greedy buying for one pot and one run. Candidates are taken best score first and bought while the pot has
 * free cash and the per-item and per-category limits hold. Pure: no I/O.
 */
final class Selector
{
    public const BOUGHT = 'bought';
    public const SKIPPED = 'skipped';

    /** Reason for a candidate left because the most allowed at once are already bought. */
    public const NO_SLOT = 'no_slot';

    /**
     * @param list<array{key: int|string, category: string, score: float, reserve: float}> $candidates
     * @param array<string, float> $categoryCommitted Cash already committed per category.
     * @param int|null $maxPicks The most to buy; null is no limit.
     * @return array<int|string, array{outcome: string, reason: string}>
     */
    public static function select(
        array $candidates,
        float $freeCash,
        float $capital,
        float $maxItemPercent,
        float $maxCategoryPercent,
        array $categoryCommitted = [],
        ?int $maxPicks = null
    ): array {
        usort($candidates, static fn(array $a, array $b): int => [$b['score'], $a['key']] <=> [$a['score'], $b['key']]);
        $itemCap = $capital * $maxItemPercent / 100;
        $categoryCap = $capital * $maxCategoryPercent / 100;
        $results = [];
        $picks = 0;
        foreach ($candidates as $candidate) {
            $reserve = $candidate['reserve'];
            $category = $candidate['category'];
            $committed = $categoryCommitted[$category] ?? 0.0;
            if ($reserve > $itemCap + 0.005) {
                $reason = 'item_cap';
            } elseif ($reserve > $freeCash + 0.005) {
                // Checked before the category cap so missed profit from a lack of cash is always reported.
                $reason = 'no_cash';
            } elseif ($committed + $reserve > $categoryCap + 0.005) {
                $reason = 'category_cap';
            } elseif ($maxPicks !== null && $picks >= $maxPicks) {
                $reason = self::NO_SLOT;
            } else {
                ++$picks;
                $freeCash -= $reserve;
                $categoryCommitted[$category] = $committed + $reserve;
                $results[$candidate['key']] = ['outcome' => self::BOUGHT, 'reason' => 'bought'];
                continue;
            }
            $results[$candidate['key']] = ['outcome' => self::SKIPPED, 'reason' => $reason];
        }
        return $results;
    }

    /**
     * Like select(), but a reviewer must agree to each pick. Picks are put to it one at a time, best score first,
     * and each is asked once. A refusal frees the pick's cash, so the next candidate gets its turn; an agreement
     * may change the cash the pick holds.
     *
     * @param list<array{key: int|string, category: string, score: float, reserve: float}> $candidates
     * @param array<string, float> $categoryCommitted
     * @param callable(int|string): array{agree: bool, reserve: float, result: array{outcome: string, reason: string}} $review
     * @return array<int|string, array{outcome: string, reason: string}>
     */
    public static function selectAgreed(
        array $candidates,
        float $freeCash,
        float $capital,
        float $maxItemPercent,
        float $maxCategoryPercent,
        array $categoryCommitted,
        callable $review,
        ?int $maxPicks = null
    ): array {
        $answers = [];
        while (true) {
            $pool = [];
            foreach ($candidates as $candidate) {
                $answer = $answers[$candidate['key']] ?? null;
                if ($answer === null) {
                    $pool[] = $candidate;
                } elseif ($answer['agree']) {
                    $pool[] = ['reserve' => $answer['reserve']] + $candidate;
                }
            }
            $results = self::select($pool, $freeCash, $capital, $maxItemPercent, $maxCategoryPercent,
                $categoryCommitted, $maxPicks);
            $next = null;
            foreach ($results as $key => $result) {
                if ($result['outcome'] === self::BOUGHT && !isset($answers[$key])) {
                    $next = $key;
                    break;
                }
            }
            if ($next === null) {
                foreach ($answers as $key => $answer) {
                    if (!$answer['agree']) {
                        $results[$key] = $answer['result'];
                    }
                }
                return $results;
            }
            $answers[$next] = $review($next);
        }
    }
}
