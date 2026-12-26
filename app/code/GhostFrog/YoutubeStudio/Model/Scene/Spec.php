<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Scene;

use InvalidArgumentException;

/**
 * A 3D scene as a plain list: the room, who is where at which second, and where the camera is. Metres and seconds; the
 * middle of the room is 0, x goes right and z comes towards the viewer. Anything missing or out of range is put
 * right, so the player can trust it. Pure, for tests.
 */
final class Spec
{
    /** What people can do and which way they can face, see view/adminhtml/web/js/scene/motion.js. */
    public const ACTIONS = ['stand' => 'Stand', 'talk' => 'Talk', 'sit' => 'Sit', 'point' => 'Point', 'wave' => 'Wave'];
    public const FACINGS = ['ahead' => 'The way they walk', 'camera' => 'The camera', 'front' => 'Front of the room',
        'away' => 'Back of the room', 'left' => 'Left', 'right' => 'Right'];
    public const LOOKS = ['face' => 'Their face', 'body' => 'Their body', 'room' => 'The middle of the room'];
    public const LENSES = [24 => 'Wide', 35 => 'Normal', 50 => 'Close', 85 => 'Very close'];
    /** See FURNITURE in view/adminhtml/web/js/scene/stage.js. */
    public const FURNITURE = ['table' => 'Table', 'chair' => 'Chair', 'sofa' => 'Sofa', 'lamp' => 'Lamp', 'shelf' => 'Shelves'];
    public const LONGEST = 30;
    private const MOST_KEYS = 40;
    private const MOST_FURNITURE = 30;

    /** What a new scene starts as: somebody walks in and stops, and the camera moves in on them. */
    public static function start(): array
    {
        return self::clean([
            'seconds' => 6,
            'room' => ['furniture' => [['kind' => 'table', 'x' => 1.5, 'z' => -1.9], ['kind' => 'chair', 'x' => 0.5, 'z' => -2, 'turn' => 60],
                ['kind' => 'lamp', 'x' => 2.1, 'z' => -2.6], ['kind' => 'shelf', 'x' => -1.4, 'z' => -2.8]]],
            'people' => [['keys' => [
                ['t' => 0, 'x' => -2.2, 'z' => -1.2], ['t' => 2.5, 'x' => 0, 'z' => 0, 'action' => 'talk', 'facing' => 'camera'],
            ]]],
            'camera' => ['keys' => [
                ['t' => 0, 'x' => 0.6, 'y' => 1.5, 'z' => 4.4, 'lens' => 35, 'look' => 'body'],
                ['t' => 2.5, 'x' => 0.6, 'y' => 1.5, 'z' => 3.8, 'lens' => 35, 'look' => 'body'],
                ['t' => 6, 'x' => 0.2, 'y' => 1.6, 'z' => 1.5, 'lens' => 35, 'look' => 'face'],
            ]],
        ]);
    }

    public static function clean(array $scene): array
    {
        $seconds = self::number($scene, 'seconds', 6, 1, self::LONGEST);
        $room = self::part($scene, 'room');
        $people = array_values(array_filter(self::part($scene, 'people'), 'is_array'));
        $camera = self::keys(self::part(self::part($scene, 'camera'), 'keys'), $seconds, static fn(array $key): array => [
            'y' => self::number($key, 'y', 1.5, 0.1, 8), 'lens' => self::number($key, 'lens', 35, 14, 200),
            'look' => self::known($key, 'look', self::LOOKS), 'cut' => ($key['cut'] ?? false) === true,
        ]);
        if ($people === [] || $camera === []) {
            throw new InvalidArgumentException('A scene needs a person and a camera.');
        }
        return [
            'seconds' => $seconds,
            'room' => [
                'width' => self::number($room, 'width', 5, 2, 20), 'depth' => self::number($room, 'depth', 6, 2, 20),
                'height' => self::number($room, 'height', 2.7, 2, 8), 'wall' => self::colour($room, 'wall', '#c9d3cf'),
                'furniture' => array_map(static fn(array $item): array => [
                    'kind' => self::known($item, 'kind', self::FURNITURE), 'x' => self::number($item, 'x', 0, -12, 12),
                    'z' => self::number($item, 'z', 0, -12, 12), 'turn' => self::number($item, 'turn', 0, -360, 360),
                ], array_slice(array_values(array_filter(self::part($room, 'furniture'), 'is_array')), 0, self::MOST_FURNITURE)),
            ],
            // One for now. The player already takes a list.
            'people' => array_map(static function (array $person) use ($seconds): array {
                $keys = self::keys(self::part($person, 'keys'), $seconds, static fn(array $key): array => [
                    'action' => self::known($key, 'action', self::ACTIONS), 'facing' => self::known($key, 'facing', self::FACINGS),
                ]);
                return [
                    'name' => mb_substr(trim(is_string($person['name'] ?? null) ? $person['name'] : ''), 0, 40) ?: 'Person',
                    'height' => self::number($person, 'height', 1.75, 0.8, 2.3), 'colour' => self::colour($person, 'colour', '#3f6f9f'),
                    'keys' => $keys !== [] ? $keys : throw new InvalidArgumentException('A person needs somewhere to be.'),
                ];
            }, array_slice($people, 0, 1)),
            'camera' => ['keys' => $camera],
        ];
    }

    /** In order of time, starting at 0, and never two at the same moment. */
    private static function keys(array $keys, float $seconds, callable $more): array
    {
        $clean = [];
        foreach (array_slice(array_filter($keys, 'is_array'), 0, self::MOST_KEYS) as $key) {
            $time = self::number($key, 't', 0, 0, $seconds);
            $clean[(string)$time] = ['t' => $time, 'x' => self::number($key, 'x', 0, -15, 15),
                'z' => self::number($key, 'z', 0, -15, 15)] + $more($key);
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
        return is_string($value) && isset($known[$value]) ? $value : (string)array_key_first($known);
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
