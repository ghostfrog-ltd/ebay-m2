<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

/**
 * The short clips each scene is made of: one thing happening, seen from one angle, about 5 seconds each, as the model falls
 * apart when it has to do more. Each goes from a starting picture to a rough clip to one at full size. Pure.
 */
final class ClipList
{
    /** What is made, in order. Also the kinds of job for the renderer. */
    public const STARTS = 'starts';
    public const ROUGH = 'rough';
    public const FULL = 'full';
    /** Every stage of each clip, one after another, without stopping for a look. */
    public const WHOLE = 'whole';
    public const STAGES = [self::STARTS, self::ROUGH, self::FULL];
    /** What a finished one is kept as. */
    public const KEPT_AS = [self::STARTS => 'start', self::ROUGH => 'rough', self::FULL => 'clip'];
    public const LONGEST = 5.0;

    /** The scenes a person sees: lines that carry on over the same picture are one. @return list<array{id: string, about: float, shot: array, said: list<array>}> */
    public static function scenes(array $shots): array
    {
        $scenes = [];
        foreach ($shots as $i => $shot) {
            $said = ['who' => $shot['who'] ?? '', 'text' => $shot['narration']];
            if (($shot['joined'] ?? false) && $scenes !== []) {
                $scenes[array_key_last($scenes)]['said'][] = $said;
            } else {
                $scenes[] = ['id' => $shot['id'], 'about' => ShotList::seconds($shots, $i), 'shot' => $shot, 'said' => [$said]];
            }
        }
        return $scenes;
    }

    /** A scene for which you added a video of your own needs no clips. */
    public static function wants(array $shot, array $pictures): bool
    {
        return ShotList::needsImage($shot) && !ShotList::moves(ShotList::picked($shot, $pictures));
    }

    /**
     * Every clip of the scenes there are, in order, with what has been made of it.
     *
     * @return list<array{id: string, scene: int, number: int, of: int, seconds: float, happens: string, picture: string, shows: string[], start: ?array, made: ?array}>
     */
    public static function all(array $episode, array $pictures): array
    {
        $clips = [];
        foreach (self::scenes($episode['shot_list']) as $n => $scene) {
            $list = $episode['clip_list'][$scene['id']] ?? [];
            if (!self::wants($scene['shot'], $pictures)) {
                continue;
            }
            foreach ($list as $i => $clip) {
                $stills = array_filter($pictures[$clip['id']] ?? [], static fn(array $made): bool => !ShotList::moves($made));
                $moving = array_filter($pictures[$clip['id']] ?? [], ShotList::moves(...));
                $clips[] = $clip + ['scene' => $n + 1, 'number' => $i + 1, 'of' => count($list), 'made' => end($moving) ?: null,
                    // The first one can start on the scene's own picture.
                    'start' => end($stills) ?: ($clip['picture'] === '' ? ShotList::still($scene['shot'], $pictures) : null)];
            }
        }
        return $clips;
    }

    /** What is left to do at a stage. @param list<array> $clips From all(). @return list<array> */
    public static function left(array $clips, string $stage): array
    {
        return array_values(array_filter($clips, static fn(array $clip): bool => match ($stage) {
            // A clip of your own needs no picture to start from.
            self::STARTS => $clip['start'] === null && $clip['made'] === null,
            self::ROUGH => $clip['start'] !== null && $clip['made'] === null,
            self::FULL => self::rough($clip),
            self::WHOLE => $clip['made'] === null || self::rough($clip),
            default => false,
        }));
    }

    /** The stages a clip still has to go through. @return string[] */
    public static function ahead(array $clip): array
    {
        return match (true) {
            self::rough($clip) => [self::FULL],
            $clip['made'] !== null => [],
            $clip['start'] !== null => [self::ROUGH, self::FULL],
            default => self::STAGES,
        };
    }

    public static function rough(array $clip): bool
    {
        return ($clip['made']['type'] ?? '') === self::KEPT_AS[self::ROUGH];
    }

    /** Whether a clip was made from a picture that its scene has since swapped for another. */
    public static function outdated(array $clip): bool
    {
        return $clip['picture'] === '' && $clip['made'] !== null && $clip['start'] !== null
            && (int)($clip['start']['asset_id'] ?? 0) > (int)($clip['made']['asset_id'] ?? 0);
    }

    /** The clips of one scene, once every one of them is made. @return list<array{file: string, seconds: float}> */
    public static function finished(array $clips, string $sceneId): array
    {
        $own = array_values(array_filter($clips, static fn(array $clip): bool => str_starts_with($clip['id'], $sceneId) && strlen($clip['id']) === strlen($sceneId) + 1));
        return in_array(null, array_column($own, 'made'), true) ? []
            : array_map(static fn(array $clip): array => ['file' => $clip['made']['path'], 'seconds' => $clip['seconds']], $own);
    }

    /** The number a clip was made with, which is in its name: finishing it needs the same one. */
    public static function seed(string $path): ?int
    {
        return preg_match('~/s\d{2,3}[a-z]-\d+-(\d+)(?:-full)?\.mp4$~', $path, $match) === 1 ? (int)$match[1] : null;
    }

    /**
     * What has to go when a new list takes the place of an old one.
     *
     * @return array{0: string[], 1: string[]} Clips to forget altogether, and those that keep their starting picture.
     */
    public static function changed(array $old, array $new): array
    {
        $before = array_column(array_merge(...array_values($old) ?: [[]]), null, 'id');
        $after = array_column(array_merge(...array_values($new) ?: [[]]), null, 'id');
        $all = $moving = [];
        foreach ($before as $id => $clip) {
            if (!isset($after[$id]) || $after[$id]['picture'] !== $clip['picture']) {
                $all[] = $id;
            } elseif ($after[$id] != $clip) { // Not !==, as 5.0 seconds comes back from the database as 5.
                $moving[] = $id;
            }
        }
        return [$all, $moving];
    }
}
