<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Metrics;

/** A rough match on what a title is about, by the words in it. Pure, for tests. */
final class Topics
{
    private const IGNORE = ['the', 'and', 'for', 'with', 'this', 'that', 'you', 'your', 'are', 'was', 'were', 'what',
        'why', 'how', 'when', 'who', 'does', 'did', 'not', 'but', 'from', 'all', 'can', 'cant', 'dont', 'its', 'his', 'her',
        'our', 'out', 'has', 'have', 'had', 'will', 'just', 'they', 'them', 'their', 'about', 'into', 'more', 'most',
        'than', 'then', 'there', 'these', 'every', 'ever', 'never', 'one', 'two', 'get', 'got', 'make', 'made', 'making',
        'new', 'best', 'worst', 'video', 'shorts', 'short', 'official', 'explained', 'part', 'episode', 'full', 'actually',
        'really', 'things', 'thing', 'know', 'nobody', 'everyone', 'secret', 'insane', 'amazing', 'work', 'works'];

    /** @return string[] The words that say what it is about. */
    public static function words(string $title): array
    {
        $title = str_replace(['\'', '’'], '', mb_strtolower($title));
        $words = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', $title, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (mb_strlen($word) < 3 || in_array($word, self::IGNORE, true) || ctype_digit($word)) {
                continue;
            }
            // Plurals match their singular.
            $words[mb_strlen($word) > 3 && str_ends_with($word, 's') && !str_ends_with($word, 'ss')
                ? mb_substr($word, 0, -1) : $word] = true;
        }
        return array_map('strval', array_keys($words));
    }

    /** Whether two titles are about the same thing: two words in common, or the only one when a title has just one. */
    public static function same(array $a, array $b): bool
    {
        return $a !== [] && $b !== [] && count(array_intersect($a, $b)) >= min(2, count($a), count($b));
    }

    /**
     * How open the niche's hits are. Each outlier counts 1 when no other channel has a decent recent video on its
     * topic, a half when one has, a third when two have, and so on.
     *
     * @param list<array{channel: int, words: string[]}> $outliers
     * @param list<array{channel: int, words: string[]}> $decent Recent videos that did at least their channel's usual.
     * @return array{score: float, covered: ?float} The total, and the usual number of other videos on each topic.
     */
    public static function openness(array $outliers, array $decent): array
    {
        $score = 0.0;
        $covered = [];
        foreach ($outliers as $outlier) {
            $others = count(array_filter($decent, static fn(array $video): bool =>
                $video['channel'] !== $outlier['channel'] && self::same($outlier['words'], $video['words'])));
            $covered[] = $others;
            $score += 1 / (1 + $others);
        }
        return ['score' => round($score, 1), 'covered' => Maths::median($covered)];
    }
}
