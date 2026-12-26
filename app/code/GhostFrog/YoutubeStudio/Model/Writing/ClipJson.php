<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

use InvalidArgumentException;

/** The clips as Claude wrote them down in a chat and a person pasted them in. The layout is in the clip planner's prompt. Pure. */
final class ClipJson
{
    private const MOST = 12;

    /** @return array<string, list<array>> Shot ID => its clips. */
    public static function read(string $pasted, array $episode, array $pictures): array
    {
        $given = Pasted::json($pasted)['clips'] ?? null;
        if (!is_array($given) || !array_is_list($given) || $given === [] || array_filter($given, 'is_array') !== $given) {
            throw new InvalidArgumentException('There are no clips in it. It should have a list called "clips".');
        }
        $scenes = ClipList::scenes($episode['shot_list']);
        $known = array_column($episode['cast_list'], 'name');
        $list = [];
        foreach ($given as $n => $clip) {
            $number = (int)($clip['scene'] ?? 0);
            $scene = $scenes[$number - 1] ?? throw new InvalidArgumentException('Clip ' . ($n + 1) . " is for scene $number, and there is no such scene.");
            $at = count($list[$scene['id']] ?? []);
            $name = "Scene $number, clip " . ($at + 1);
            if ($at >= self::MOST) {
                throw new InvalidArgumentException("Scene $number has more than " . self::MOST . ' clips.');
            }
            $happens = self::text($clip, 'happens');
            $picture = self::text($clip, 'picture');
            $seconds = (float)($clip['seconds'] ?? 0);
            if ($happens === '') {
                throw new InvalidArgumentException("$name does not say what happens.");
            }
            if ($at > 0 && $picture === '') {
                throw new InvalidArgumentException("$name needs a picture to start from. Only the first of a scene can use the scene's own.");
            }
            if ($seconds < 1 || $seconds > ClipList::LONGEST) {
                throw new InvalidArgumentException("$name is $seconds seconds. A clip is from 1 to 5 seconds long.");
            }
            $list[$scene['id']][] = ['id' => $scene['id'] . chr(97 + $at), 'seconds' => round($seconds, 1), 'happens' => $happens, 'picture' => $picture,
                'shows' => array_values(array_intersect($known, array_map(static fn(mixed $who): string => is_scalar($who) ? (string)$who : '', (array)($clip['shows'] ?? []))))];
        }
        foreach ($scenes as $n => $scene) {
            if (!ClipList::wants($scene['shot'], $pictures)) {
                continue;
            }
            $covered = array_sum(array_column($list[$scene['id']] ?? [], 'seconds'));
            if ($covered < $scene['about'] - .5) {
                throw new InvalidArgumentException('Scene ' . ($n + 1) . " is about {$scene['about']} seconds, and its clips only add up to $covered.");
            }
        }
        return $list;
    }

    /** The second half of what Claude is given, after the clip planner's prompt. */
    public static function scenes(array $episode, array $pictures): string
    {
        $people = array_map(static fn(array $person): string => "- {$person['name']}: " . (rtrim($person['look'], '. ') ?: 'heard, not seen') . '.', $episode['cast_list']);
        $scenes = [];
        foreach (ClipList::scenes($episode['shot_list']) as $n => $scene) {
            if (!ClipList::wants($scene['shot'], $pictures)) {
                continue;
            }
            $said = array_filter($scene['said'], static fn(array $line): bool => $line['text'] !== '');
            $scenes[] = 'SCENE ' . ($n + 1) . ", {$scene['about']} seconds, so at least " . (int)ceil($scene['about'] / ClipList::LONGEST - .1) . " clips\n"
                . 'Its picture: ' . $scene['shot']['image_prompt'] . "\nWhat happens: " . ($scene['shot']['moves'] ?? '') . "\nWhat is said over it: "
                . (implode(' / ', array_map(static fn(array $line): string => ($line['who'] === '' ? '' : $line['who'] . ': ') . $line['text'], $said)) ?: 'nothing');
        }
        return implode("\n\n", array_filter(['Title: ' . $episode['working_title'], $people === [] ? '' : "The people:\n" . implode("\n", $people), ...$scenes]));
    }

    private static function text(array $from, string $field): string
    {
        return is_scalar($from[$field] ?? null) ? mb_substr(trim((string)$from[$field]), 0, 1500) : '';
    }
}
