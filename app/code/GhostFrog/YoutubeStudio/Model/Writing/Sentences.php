<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

/** Splits an approved script into sentences, so shots can be planned against it without rewording it. */
final class Sentences
{
    private const ABBREVIATIONS = ['mr', 'mrs', 'ms', 'dr', 'st', 'vs', 'etc', 'e.g', 'i.e', 'no', 'approx', 'prof'];

    /** @return list<string> */
    public static function split(string $script): array
    {
        $sentences = [];
        foreach (preg_split('/\R\s*\R|\R/u', Plain::text($script), -1, PREG_SPLIT_NO_EMPTY) as $paragraph) {
            $open = '';
            // Up to closing punctuation with a space after it, so "3.5" stays whole.
            preg_match_all('/.+?[.!?…]+["”’)]*(?=\s|$)|.+$/us', trim($paragraph), $parts);
            foreach ($parts[0] as $part) {
                $open = trim($open . ' ' . trim($part));
                if (!self::unfinished($open)) {
                    $sentences[] = $open;
                    $open = '';
                }
            }
            if ($open !== '') {
                $sentences[] = $open;
            }
        }
        return $sentences;
    }

    public static function words(string $text): int
    {
        return count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY));
    }

    /** "Dr." or "e.g." at the end is not the end of a sentence. */
    private static function unfinished(string $text): bool
    {
        return preg_match('/(?:^|[\s(])([\p{L}.]+)\.$/u', $text, $match) === 1
            && in_array(mb_strtolower($match[1]), self::ABBREVIATIONS, true);
    }
}
