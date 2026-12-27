<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Rendering;

use GhostFrog\YoutubeStudio\Model\Writing\Assets;
use GhostFrog\YoutubeStudio\Model\Writing\Lines;

/**
 * What is set on the Mixer tab. How somebody sounds is kept with them in the cast, so new scenes do not lose it; the music
 * and single lines are kept with the episode. All in percent. Pure, for tests.
 */
final class Mixer
{
    /** Below 100 is deeper. The renderer keeps a sample of each, in tryouts.py. */
    public const DEPTHS = [112 => 'Much higher', 106 => 'Higher', 100 => 'As it is', 92 => 'A bit deeper', 84 => 'Deep', 76 => 'Very deep'];
    /** Setting => [usual, least, most]. */
    public const PERSON = ['speed' => [100, 70, 140], 'depth' => [100, 76, 112], 'volume' => [100, 0, 200], 'echo' => [0, 0, 100]];
    public const LINE = [100, 0, 200];
    public const DUCK = [75, 0, 100];

    /** How somebody sounds, with the usual for what was never set. @return array{speed: int, depth: int, volume: int, echo: int} */
    public static function person(array $person): array
    {
        $sound = [];
        foreach (self::PERSON as $field => $limits) {
            $sound[$field] = self::number($person[$field] ?? null, $limits);
        }
        return $sound;
    }

    /** Only what is not as usual, for keeping in the cast. */
    public static function kept(array $person): array
    {
        return array_filter(self::person($person), static fn(int $value, string $field): bool => $value !== self::PERSON[$field][0], ARRAY_FILTER_USE_BOTH);
    }

    /** @param array<string, array> $typed Asset key => what was set. */
    public static function cast(array $cast, array $typed): array
    {
        return array_map(static function (array $person) use ($typed): array {
            $new = $typed[Assets::key(Assets::PERSON, $person['name'])] ?? null;
            if (!is_array($new)) {
                return $person;
            }
            $voice = (string)($new['voice'] ?? '');
            return ['voice' => isset(Lines::VOICES[$voice]) ? $voice : $person['voice']] + self::kept($new + $person)
                + array_diff_key($person, self::PERSON);
        }, $cast);
    }

    /** @return array{music_volume: int, duck: int, lines: array<string, int>} */
    public static function settings(array $saved, float $usualVolume): array
    {
        $lines = [];
        foreach ((array)($saved['lines'] ?? []) as $id => $volume) {
            $volume = self::number($volume, self::LINE);
            if (preg_match('/^s\d{2,3}$/', (string)$id) === 1 && $volume !== self::LINE[0]) {
                $lines[$id] = $volume;
            }
        }
        return ['music_volume' => self::number($saved['music_volume'] ?? null, [(int)round($usualVolume * 100), 0, 100]),
            'duck' => self::number($saved['duck'] ?? null, self::DUCK), 'lines' => $lines];
    }

    /** Everybody who says something, in the order they are first heard. @return list<array> Their place in the cast. */
    public static function speakers(array $episode): array
    {
        $cast = array_combine(array_map(static fn(array $person): string => mb_strtolower($person['name']), $episode['cast_list']), $episode['cast_list']);
        $heard = [];
        foreach ($episode['shot_list'] as $shot) {
            $who = mb_strtolower((string)($shot['who'] ?? ''));
            if (trim((string)$shot['narration']) !== '' && isset($cast[$who])) {
                $heard[$who] = $cast[$who];
            }
        }
        return array_values($heard);
    }

    /** What has to be spoken again when it changes. @return array<string, array{voice: string, speed: int, depth: int}> Name => how they speak. */
    public static function spoken(array $episode): array
    {
        $said = [];
        foreach (self::speakers($episode) as $person) {
            $said[$person['name']] = ['voice' => $person['voice']] + array_intersect_key(self::person($person), ['speed' => 1, 'depth' => 1]);
        }
        return $said;
    }

    /** Whether a recording is what it would be if it were made now. */
    public static function current(array $episode, array $sheet): bool
    {
        return ($sheet['people'] ?? null) == self::spoken($episode);
    }

    /** @param array{0: int, 1: int, 2: int} $limits */
    private static function number(mixed $value, array $limits): int
    {
        return is_numeric($value) ? min($limits[2], max($limits[1], (int)round((float)$value))) : $limits[0];
    }
}
