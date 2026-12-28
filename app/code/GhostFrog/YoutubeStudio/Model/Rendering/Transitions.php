<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Rendering;

/**
 * How a scene follows the one before it. The choice is kept with the scene it leads into, so it moves along with that. The renderer
 * draws them, in transitions.py, which has the same names. Pure, for tests.
 */
final class Transitions
{
    public const CUT = 'cut';
    /** Name => [what it is called, what it is good for]. */
    public const ALL = [
        'cut' => ['Cut', 'Most joins'],
        'crossfade' => ['Crossfade', 'Time passing, or a softer mood'],
        'black' => ['Dip to black', 'The end of a chapter, or a new place'],
        'white' => ['Flash to white', 'A shock, or a memory'],
        'whip' => ['Whip pan', 'Off somewhere else, fast'],
        'zoom' => ['Zoom through', 'Pushing into the next scene'],
        'blur' => ['Blur', 'Dreamy or confused'],
        'glitch' => ['Glitch', 'Goes with your splash screen'],
    ];

    public static function of(array $shot): string
    {
        $name = (string)($shot['transition'] ?? '');
        return isset(self::ALL[$name]) ? $name : self::CUT;
    }

    /** @param array<string, mixed> $typed Scene ID => what was chosen for it. */
    public static function choose(array $shots, array $typed): array
    {
        return array_map(static fn(array $shot): array => isset($typed[$shot['id']]) && is_string($typed[$shot['id']]) && self::of($shot) !== $typed[$shot['id']]
            ? ['transition' => self::of(['transition' => $typed[$shot['id']]])] + $shot : $shot, $shots);
    }

    /** Those that are seen in the video. Nothing comes before the first scene. @return array<string, string> Scene ID => transition. */
    public static function used(array $shots): array
    {
        $used = [];
        foreach (array_slice($shots, 1) as $shot) {
            if (!($shot['joined'] ?? false) && self::of($shot) !== self::CUT) {
                $used[$shot['id']] = self::of($shot);
            }
        }
        return $used;
    }

    /** Whether the picture that was made has the ones chosen now. */
    public static function current(array $episode, array $sheet): bool
    {
        return (array)($sheet['transitions'] ?? []) == self::used($episode['shot_list']);
    }
}
