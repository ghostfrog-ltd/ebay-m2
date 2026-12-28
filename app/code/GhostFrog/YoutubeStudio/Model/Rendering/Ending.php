<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Rendering;

/**
 * The words on the black screen after a story, saying what it was about. Kept with the sound of the episode, as both go onto the
 * finished picture together. Pure, for tests.
 */
final class Ending
{
    /** Letters, and lines with the empty ones. More would be too small to read. */
    public const MOST = 300;
    private const LINES = 12;
    /** Seconds the screen stays: [least, most]. */
    public const SECONDS = [2, 20];
    /** Words read in a second, and the seconds the words take to come and go. The page has the same, in web/js/ending.js. */
    private const READ = 4;
    private const AROUND = 1.5;
    private const SHORTEST = 4;

    /** What to keep of what was typed. @return array{text: string, seconds: ?float}|null Nothing without words. */
    public static function typed(string $text, mixed $seconds = null): ?array
    {
        $lines = array_map(static fn(string $line): string => trim(preg_replace('/\s+/u', ' ', $line) ?? ''), preg_split('/\r\n|\r|\n/', trim($text)));
        $text = trim(implode("\n", array_slice(explode("\n", preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines))), 0, self::LINES)));
        return $text === '' ? null : ['text' => rtrim(mb_substr($text, 0, self::MOST)),
            'seconds' => is_numeric($seconds) && $seconds > 0 ? min(self::SECONDS[1], max(self::SECONDS[0], round((float)$seconds, 1))) : null];
    }

    /** How long it takes to read, to the half second. */
    public static function reading(string $text): float
    {
        $words = count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY));
        return min(self::SECONDS[1], max(self::SHORTEST, round(($words / self::READ + self::AROUND) * 2) / 2));
    }

    /** For the renderer. @param array $mixer What is kept with the sound. @return array{text: string, seconds: float}|null */
    public static function shown(array $mixer): ?array
    {
        $ending = $mixer['ending'] ?? null;
        return $ending === null ? null : ['text' => $ending['text'], 'seconds' => $ending['seconds'] ?? self::reading($ending['text'])];
    }

    /** Whether the finished video ends the way it would if it were finished now. */
    public static function current(array $mixer, array $sheet): bool
    {
        return ($sheet['ended'] ?? null) == self::shown($mixer);
    }
}
