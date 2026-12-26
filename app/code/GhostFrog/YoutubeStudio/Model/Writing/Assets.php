<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

/**
 * The people, places and style of an episode, each with one picture that every other picture is made from, so that they look
 * the same all the way through. Their pictures go by name and not by number, so they outlive new scenes. Pure.
 */
final class Assets
{
    public const PERSON = 'person';
    public const PLACE = 'place';
    public const STYLE = 'style';

    public static function key(string $kind, string $name): string
    {
        return $kind === self::STYLE ? self::STYLE : substr($kind, 0, 2) . '-' . substr(md5(mb_strtolower(trim($name))), 0, 8);
    }

    public static function isKey(string $key): bool
    {
        return preg_match('/^(?:p[el]-[0-9a-f]{8}|style)$/', $key) === 1;
    }

    /**
     * The style, then everybody who is seen, then the places.
     *
     * @return list<array{key: string, kind: string, name: string, look: string, picture: ?array, scenes: int[], pose: string}>
     */
    public static function all(array $episode, array $pictures): array
    {
        $seen = $at = [];
        foreach (ClipList::scenes($episode['shot_list']) as $n => $scene) {
            foreach ($scene['shot']['shows'] ?? [] as $name) {
                $seen[$name][] = $n + 1;
            }
            $at[mb_strtolower((string)($scene['shot']['place'] ?? ''))][] = $n + 1;
        }
        $assets = [];
        $add = static function (string $kind, string $name, string $look, array $scenes, string $pose = '') use (&$assets, $pictures): void {
            $key = self::key($kind, $name);
            $stills = array_filter($pictures[$key] ?? [], static fn(array $made): bool => !ShotList::moves($made));
            $assets[] = ['key' => $key, 'kind' => $kind, 'name' => $name, 'look' => $look, 'picture' => end($stills) ?: null, 'scenes' => $scenes, 'pose' => $pose];
        };
        $add(self::STYLE, 'Style', (string)($episode['style_words'] ?? ''), []);
        foreach ($episode['cast_list'] as $person) {
            // Without a look, somebody is only heard.
            if ($person['look'] !== '') {
                $add(self::PERSON, $person['name'], $person['look'], $seen[$person['name']] ?? [], $person['pose'] ?? '');
            }
        }
        foreach ($episode['places'] as $place) {
            $add(self::PLACE, $place['name'], $place['look'], $at[mb_strtolower($place['name'])] ?? []);
        }
        return $assets;
    }

    /** Those with a picture that belong in a scene or a clip. @param string[] $shows */
    public static function in(array $assets, array $shows, string $place): array
    {
        return array_values(array_filter($assets, static fn(array $asset): bool => $asset['picture'] !== null && match ($asset['kind']) {
            self::PERSON => in_array($asset['name'], $shows, true),
            self::PLACE => $place !== '' && mb_strtolower($asset['name']) === mb_strtolower($place),
            default => true,
        }));
    }

    /** People without a picture who are seen. */
    public static function missing(array $assets): array
    {
        return array_values(array_filter($assets, static fn(array $asset): bool => $asset['kind'] === self::PERSON && $asset['picture'] === null && $asset['scenes'] !== []));
    }

    /**
     * The places, nowhere twice. What is said of one last counts, where anything is.
     *
     * @return list<array{name: string, look: string}>
     */
    public static function places(array ...$lists): array
    {
        $clean = [];
        foreach (array_filter(array_merge(...$lists), 'is_array') as $place) {
            $name = is_scalar($place['name'] ?? null) ? mb_substr(trim((string)$place['name']), 0, 60) : '';
            $look = is_scalar($place['look'] ?? null) ? mb_substr(trim((string)$place['look']), 0, 700) : '';
            if ($name !== '') {
                $before = $clean[mb_strtolower($name)] ?? ['name' => $name, 'look' => ''];
                $clean[mb_strtolower($name)] = ['name' => $before['name'], 'look' => $look ?: $before['look']];
            }
        }
        return array_values($clean);
    }
}
