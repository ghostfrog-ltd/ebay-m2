<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Model\Sale;

/**
 * Which of your items a sale with no SKU most likely is, from the words its title shares with theirs. It is only
 * ever offered to you to confirm, never acted on. Pure, for tests.
 */
final class Suggestion
{
    private const MIN_SHARED = 0.5;

    /**
     * @param list<array> $choices title and purchased_at (UTC) at least.
     * @return array|null The choice, or null when none is close or two are equally close.
     */
    public static function best(string $title, string $soldAt, array $choices): ?array
    {
        $words = self::words($title);
        $best = null;
        $bestScore = 0.0;
        foreach ($choices as $choice) {
            if ((string)$choice['purchased_at'] > $soldAt) {
                continue;
            }
            $theirs = self::words((string)$choice['title']);
            $score = count(array_intersect($words, $theirs)) / max(1, count($words), count($theirs));
            if ($score > $bestScore) {
                [$best, $bestScore] = [$choice, $score];
            } elseif ($score === $bestScore) {
                $best = null;
            }
        }
        return $bestScore >= self::MIN_SHARED ? $best : null;
    }

    /** @return list<string> */
    private static function words(string $title): array
    {
        return array_values(array_unique(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($title), -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }
}
