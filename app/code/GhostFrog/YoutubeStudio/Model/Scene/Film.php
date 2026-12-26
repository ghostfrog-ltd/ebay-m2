<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Scene;

/**
 * The 3D scene of a whole episode: the places in it, the people in it, and what happens in each shot, one after another.
 * Places and people are kept once, so they are the same in every shot. Pure, for tests.
 */
final class Film
{
    /** Puts right what Claude wrote. Later answers hold only what changed, and are laid over what there was. */
    public static function merge(array $film, array $answer): array
    {
        foreach (['sets' => 'name', 'people' => 'name', 'shots' => 'id'] as $part => $key) {
            $all = [];
            foreach ([...self::items($film, $part), ...self::items($answer, $part)] as $item) {
                $name = trim((string)($item[$key] ?? ''));
                if ($name !== '') {
                    $all[mb_strtolower($name)] = [$key => $name] + $item;
                }
            }
            $film[$part] = array_values($all);
        }
        return array_intersect_key($film, array_flip(['sets', 'people', 'shots']));
    }

    /**
     * The scenes to play, in order, one for each shot of the episode.
     *
     * @param list<array{id: string, seconds: float}> $shots
     * @return list<array{id: string, scene: array}> Shots Claude has not made are left out.
     */
    public static function scenes(array $film, array $shots, bool $wide): array
    {
        $by = static fn(string $part, string $key): array => array_column(array_map(static fn(array $item): array =>
            ['key' => mb_strtolower((string)$item[$key]), 'item' => $item], self::items($film, $part)), 'item', 'key');
        [$sets, $people, $made] = [$by('sets', 'name'), $by('people', 'name'), $by('shots', 'id')];
        $scenes = [];
        foreach ($shots as $shot) {
            $plan = $made[mb_strtolower($shot['id'])] ?? null;
            if ($plan === null || self::items((array)($plan['camera'] ?? []), 'keys') === [] || $sets === []) {
                continue;
            }
            $set = $sets[mb_strtolower((string)($plan['set'] ?? ''))] ?? reset($sets);
            $seen = array_values(array_filter(self::items($plan, 'people'), static fn(array $person): bool => self::items($person, 'keys') !== []));
            $scenes[] = ['id' => $shot['id'], 'scene' => Spec::clean([
                'seconds' => $shot['seconds'], 'wide' => $wide, 'camera' => $plan['camera'],
                'people' => array_map(static fn(array $person): array => $person + ($people[mb_strtolower((string)($person['name'] ?? ''))] ?? []), $seen),
            ] + $set)];
        }
        return $scenes;
    }

    /** What happens in each shot, in words. @return array<string, string> Shot ID => its movement. */
    public static function movements(array $film): array
    {
        // Claude sometimes writes S01 for s01.
        return array_change_key_case(array_filter(array_column(self::items($film, 'shots'), 'movement', 'id'),
            static fn(mixed $words): bool => is_string($words) && trim($words) !== ''));
    }

    /** @return list<array> */
    private static function items(array $from, string $part): array
    {
        return array_values(array_filter(is_array($from[$part] ?? null) ? $from[$part] : [], 'is_array'));
    }
}
