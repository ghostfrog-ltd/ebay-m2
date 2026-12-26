<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Scene;

use InvalidArgumentException;

/**
 * A 3D scene as a plain list: the place, who is where at which second, and where the camera is. Metres and seconds; the
 * middle is 0, x goes right and z comes towards the viewer. Claude writes these. Anything missing or out of range is
 * put right, so the player can trust it. Pure, for tests.
 */
final class Spec
{
    /** What the player can draw, see view/adminhtml/web/js/scene/motion.js and stage.js. */
    public const ACTIONS = ['stand', 'talk', 'sit', 'point', 'wave', 'crouch', 'cheer', 'phone', 'ride', 'drive', 'sit_talk', 'carry'];
    public const HAIRSTYLES = ['short', 'long', 'tied', 'bald', 'cap', 'helmet'];
    public const FACINGS = ['ahead', 'camera', 'other', 'front', 'away', 'left', 'right'];
    public const LOOKS = ['face', 'body', 'everyone', 'point'];
    public const PLACES = ['room', 'street', 'outside'];
    public const LIGHTS = ['day', 'evening', 'night'];
    public const THINGS = ['block', 'cylinder', 'ball', 'table', 'chair', 'sofa', 'bed', 'lamp', 'shelf', 'bench', 'tree', 'car', 'motorbike'];
    public const LONGEST = 30;
    public const MOST_PEOPLE = 5;
    private const MOST_KEYS = 40;
    private const MOST_THINGS = 80;
    private const FAR = 60;

    /** What a new scene is before Claude has made it. */
    public static function start(float $seconds = 5, bool $wide = false): array
    {
        return self::clean(['seconds' => $seconds, 'wide' => $wide, 'people' => [['keys' => [['t' => 0, 'facing' => 'camera']]]],
            'camera' => ['keys' => [['t' => 0, 'y' => 1.4, 'z' => 3.6, 'look' => 'body']]]]);
    }

    public static function clean(array $scene): array
    {
        $seconds = self::number($scene, 'seconds', 5, 1, self::LONGEST);
        $room = self::part($scene, 'room');
        $people = array_slice(array_values(array_filter(self::part($scene, 'people'), 'is_array')), 0, self::MOST_PEOPLE);
        $last = max(0, count($people) - 1);
        $camera = self::keys(self::part(self::part($scene, 'camera'), 'keys'), $seconds, static fn(array $key): array => [
            'y' => self::number($key, 'y', 1.5, 0.05, 40), 'lens' => self::number($key, 'lens', 35, 14, 200),
            'look' => self::known($key, 'look', self::LOOKS), 'who' => (int)self::number($key, 'who', 0, 0, $last),
            'lookX' => self::number($key, 'lookX', 0, -self::FAR, self::FAR), 'lookY' => self::number($key, 'lookY', 1.1, -5, 40),
            'lookZ' => self::number($key, 'lookZ', 0, -self::FAR, self::FAR),
            'follow' => (int)self::number($key, 'follow', -1, -1, $last), 'cut' => ($key['cut'] ?? false) === true,
        ]);
        if ($camera === []) {
            throw new InvalidArgumentException('A scene needs a camera.');
        }
        return [
            'seconds' => $seconds, 'wide' => ($scene['wide'] ?? false) === true,
            'place' => self::known($scene, 'place', self::PLACES), 'light' => self::known($scene, 'light', self::LIGHTS),
            'rain' => ($scene['rain'] ?? false) === true,
            'room' => ['width' => self::number($room, 'width', 5, 2, 30), 'depth' => self::number($room, 'depth', 6, 2, 30),
                'height' => self::number($room, 'height', 2.7, 2, 12), 'wall' => self::colour($room, 'wall', '#c9d3cf')],
            'things' => array_map(static fn(array $item): array => [
                'kind' => self::known($item, 'kind', self::THINGS), 'x' => self::number($item, 'x', 0, -self::FAR, self::FAR),
                'y' => self::number($item, 'y', 0, -2, 40), 'z' => self::number($item, 'z', 0, -self::FAR, self::FAR),
                'turn' => self::number($item, 'turn', 0, -360, 360), 'width' => self::number($item, 'width', 1, 0.01, 60),
                'height' => self::number($item, 'height', 1, 0.01, 40), 'depth' => self::number($item, 'depth', 1, 0.01, 60),
                'colour' => self::colour($item, 'colour', ''), 'glow' => ($item['glow'] ?? false) === true,
            ], array_slice(array_values(array_filter(self::part($scene, 'things'), 'is_array')), 0, self::MOST_THINGS)),
            'people' => array_map(static function (array $person) use ($seconds): array {
                $keys = self::keys(self::part($person, 'keys'), $seconds, static fn(array $key): array => [
                    'action' => self::known($key, 'action', self::ACTIONS), 'facing' => self::known($key, 'facing', self::FACINGS),
                ]);
                return [
                    'name' => mb_substr(trim(is_string($person['name'] ?? null) ? $person['name'] : ''), 0, 40) ?: 'Person',
                    'height' => self::number($person, 'height', 1.75, 0.6, 2.4), 'top' => self::colour($person, 'top', '#3f6f9f'),
                    'trousers' => self::colour($person, 'trousers', '#34383f'), 'hair' => self::colour($person, 'hair', '#1d1b1a'),
                    'skin' => self::colour($person, 'skin', '#d9a985'), 'hairstyle' => self::known($person, 'hairstyle', self::HAIRSTYLES),
                    'keys' => $keys !== [] ? $keys : throw new InvalidArgumentException('A person needs somewhere to be.'),
                ];
            }, $people),
            'camera' => ['keys' => $camera],
        ];
    }

    /**
     * Gives people the looks they already have in other scenes of the same video, by name.
     *
     * @param list<array> $others Scenes, the one to match first.
     */
    public static function match(array $scene, array $others): array
    {
        foreach ($scene['people'] as $i => $person) {
            foreach ($others as $other) {
                foreach ($other['people'] as $known) {
                    if (mb_strtolower($known['name']) === mb_strtolower($person['name'])) {
                        $scene['people'][$i] = array_intersect_key($known, array_flip(['height', 'top', 'trousers', 'hair', 'skin', 'hairstyle'])) + $person;
                        continue 3;
                    }
                }
            }
        }
        return $scene;
    }

    /** In order of time, starting at 0, and never two at the same moment. */
    private static function keys(array $keys, float $seconds, callable $more): array
    {
        $clean = [];
        foreach (array_slice(array_filter($keys, 'is_array'), 0, self::MOST_KEYS) as $key) {
            $time = self::number($key, 't', 0, 0, $seconds);
            $clean[(string)$time] = ['t' => $time, 'x' => self::number($key, 'x', 0, -self::FAR, self::FAR),
                'z' => self::number($key, 'z', 0, -self::FAR, self::FAR)] + $more($key);
        }
        usort($clean, static fn(array $a, array $b): int => $a['t'] <=> $b['t']);
        if ($clean !== []) {
            $clean[0]['t'] = 0.0;
        }
        return $clean;
    }

    private static function number(array $from, string $key, float $usual, float $low, float $high): float
    {
        $value = $from[$key] ?? null;
        return is_int($value) || is_float($value) ? round(min($high, max($low, (float)$value)), 2) : $usual;
    }

    private static function known(array $from, string $key, array $known): string
    {
        $value = $from[$key] ?? null;
        return in_array($value, $known, true) ? $value : $known[0];
    }

    private static function colour(array $from, string $key, string $usual): string
    {
        $value = $from[$key] ?? null;
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value) ? strtolower($value) : $usual;
    }

    private static function part(array $from, string $key): array
    {
        return is_array($from[$key] ?? null) ? $from[$key] : [];
    }
}
