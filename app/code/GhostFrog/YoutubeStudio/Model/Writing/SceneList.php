<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

use GhostFrog\YoutubeStudio\Model\Rendering\Transitions;
use InvalidArgumentException;

/** Adds scenes to an episode and takes them out. In the list a scene is a shot, with any joined to it for what others say in it. Pure. */
final class SceneList
{
    /** An empty scene after another, or the first one. The others keep their IDs, so their pictures and their 3D stay theirs. @return array{0: list<array>, 1: string} The list and the new ID. */
    public static function add(array $shots, string $after): array
    {
        [, $end] = $shots === [] ? [0, 0] : self::find($shots, $after);
        $id = sprintf('s%02d', 1 + max([0, ...array_map(static fn(array $shot): int => (int)substr($shot['id'], 1), $shots)]));
        $new = ['id' => $id, 'same_as' => null, 'joined' => false, 'added' => true, 'transition' => Transitions::CUT, 'narration' => '', 'who' => '', 'take' => null, 'voice' => null, 'seconds' => 4,
            'shows' => [], 'image_prompt' => '', 'moves' => '', 'type' => 'image', 'screen_text' => '', 'items' => [], 'people' => [], 'source' => null] + ($shots[0] ?? StoryShots::blank());
        array_splice($shots, $end, 0, [$new]);
        return [$shots, $id];
    }

    /**
     * Takes a scene out. One that shows its picture again takes the picture over.
     *
     * @return array{0: list<array>, 1: ?string} The list, and who has the picture now.
     */
    public static function remove(array $shots, string $id): array
    {
        [$start, $end] = self::find($shots, $id);
        array_splice($shots, $start, $end - $start);
        $heir = null;
        foreach ($shots as $i => $shot) {
            if (($shot['same_as'] ?? null) === $id) {
                $shots[$i]['same_as'] = $heir;
                $heir ??= $shot['id'];
            }
        }
        return [$shots, $heir];
    }

    /** Puts the scenes in another order, each with what is joined to it. @param string[] $ids Every scene, once. */
    public static function order(array $shots, array $ids): array
    {
        $scenes = [];
        foreach ($shots as $shot) {
            if (($shot['joined'] ?? false) && $scenes !== []) {
                $scenes[array_key_last($scenes)][] = $shot;
            } else {
                $scenes[$shot['id']] = [$shot];
            }
        }
        if (count($ids) !== count($scenes) || array_diff(array_keys($scenes), $ids) !== []) {
            throw new InvalidArgumentException('The scenes have changed since this page was opened. Refresh it and try again.');
        }
        return array_merge(...array_map(static fn(string $id): array => $scenes[$id], array_values($ids)));
    }

    /** What is said in a scene that was added, or how long it is when nobody speaks. */
    public static function say(array $shot, string $words, float $seconds, array $cast, string $voice): array
    {
        $lines = Lines::parse($words);
        // Without a name it is whoever the video belongs to.
        $named = $lines !== [] && $lines[0]['who'] !== Lines::NARRATOR;
        $who = $lines === [] ? '' : ($named || $cast === [] ? $lines[0]['who'] : $cast[0]['name']);
        return ['narration' => implode(' ', array_column($lines, 'says')), 'who' => $who, 'voice' => $lines === [] ? null : Lines::voice($cast, $who, $voice),
            // A number no line of the script has, so it is spoken by itself.
            'take' => $lines === [] ? null : 1000 + (int)substr($shot['id'], 1), 'seconds' => $lines === [] ? round(min(20, max(1, $seconds)), 1) : 0] + $shot;
    }

    /** @return array{0: int, 1: int} Where a scene starts in the list, and where the next one does. */
    private static function find(array $shots, string $id): array
    {
        $start = array_search($id, array_column($shots, 'id'), true);
        if ($start === false) {
            throw new InvalidArgumentException('That scene does not exist. Refresh the page.');
        }
        $end = $start + 1;
        while ($shots[$end]['joined'] ?? false) {
            $end++;
        }
        return [$start, $end];
    }
}
