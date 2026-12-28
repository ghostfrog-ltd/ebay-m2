<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

use InvalidArgumentException;

/**
 * The scenes as Claude wrote them down in a chat and a person pasted them in. The layout is in the scene writer's prompt, which is a setting.
 * What is spoken is always taken from the script, so nothing can be lost or changed on the way. Pure.
 */
final class SceneJson
{
    private const MOST = 200;

    /**
     * @param array $cast The people the episode has already.
     * @param string $voice The usual voice.
     * @param array $places The places it has already.
     * @return array{shots: list<array>, cast: list<array>, places: list<array>, style: ?string, portrait: ?string, ending: ?string}
     */
    public static function read(string $pasted, string $script, array $cast, string $voice, array $places = []): array
    {
        $answer = Pasted::json($pasted);
        $scenes = $answer['scenes'] ?? null;
        if (!is_array($scenes) || !array_is_list($scenes) || $scenes === [] || count($scenes) > self::MOST || array_filter($scenes, 'is_array') !== $scenes) {
            throw new InvalidArgumentException('There are no scenes in it. It should have a list called "scenes".');
        }
        $lines = Lines::parse($script);
        if ($lines === []) {
            throw new InvalidArgumentException('The script is empty. Paste it in on the Script tab first.');
        }
        [$plans, $pieces] = self::match($scenes, $lines);
        $people = Lines::cast(self::people((array)($answer['people'] ?? []), $cast), $lines, $voice);
        return ['shots' => StoryShots::build($plans, $pieces, $people, $voice), 'cast' => $people,
            'places' => self::placesUsed(Assets::places($places, (array)($answer['places'] ?? []), array_map(static fn(array $plan): array => ['name' => $plan['place']], $plans)), $plans),
            'style' => mb_substr(self::text($answer, 'style'), 0, 1000) ?: null, 'portrait' => mb_substr(self::text($answer, 'portrait'), 0, 1000) ?: null,
            'ending' => self::text($answer, 'ending') ?: null];
    }

    /** Goes through the script word by word, giving each scene the words it says it has. @return array{0: list<array>, 1: list<array>} */
    private static function match(array $scenes, array $lines): array
    {
        $words = [];
        foreach ($lines as $number => $line) {
            foreach (preg_split('/\s+/u', $line['says'], -1, PREG_SPLIT_NO_EMPTY) as $word) {
                // A dash on its own goes with the word before it.
                if (self::plain($word) === '' && $words !== [] && end($words)['line'] === $number) {
                    $words[array_key_last($words)]['text'] .= ' ' . $word;
                } else {
                    $words[] = ['line' => $number, 'who' => $line['who'], 'text' => $word];
                }
            }
        }
        $plans = $pieces = [];
        $at = 0;
        foreach ($scenes as $n => $scene) {
            $name = 'Scene ' . ($n + 1);
            if (self::text($scene, 'picture') === '') {
                throw new InvalidArgumentException("$name does not say what its picture shows.");
            }
            $first = count($pieces) + 1;
            $start = $at;
            foreach (preg_split('/\R+/u', self::text($scene, 'said'), -1, PREG_SPLIT_NO_EMPTY) as $said) {
                $at += self::taken($words, $at, $said) ?? throw new InvalidArgumentException("$name does not match the script. The script goes on: \"" . self::quote(array_slice($words, $at))
                    . "\". Claude wrote: \"" . self::quote([['text' => $said]]) . '". The words must be the same, in the same order.');
            }
            foreach (array_slice($words, $start, $at - $start) as $word) {
                $last = array_key_last($pieces);
                if ($last !== null && $last >= $first - 1 && $pieces[$last]['line'] === $word['line']) {
                    $pieces[$last]['text'] .= ' ' . $word['text'];
                } else {
                    $pieces[] = $word;
                }
            }
            $spoken = $at > $start;
            $plans[] = ['first' => $spoken ? $first : 0, 'last' => $spoken ? count($pieces) : 0, 'seconds' => (float)($scene['seconds'] ?? 0) ?: 3, 'shows' => (array)($scene['shows'] ?? []),
                'picture' => self::text($scene, 'picture'), 'moves' => self::text($scene, 'happens'), 'place' => mb_substr(self::text($scene, 'place'), 0, 60)];
        }
        if ($at < count($words)) {
            throw new InvalidArgumentException('The end of the script is missing from the scenes. After the last one it still says: "' . self::quote(array_slice($words, $at)) . '".');
        }
        return [$plans, $pieces];
    }

    /** How many of the script's words, from where it has got to, these are; null when they are others. The name of who speaks may be in front. */
    private static function taken(array $words, int $at, string $said): ?int
    {
        foreach (array_unique([$said, preg_replace('/^\s*[^:]{1,40}:\s+/u', '', $said)]) as $try) {
            $spoken = array_values(array_filter(array_map(self::plain(...), preg_split('/\s+/u', $try)), static fn(string $word): bool => $word !== ''));
            if ($spoken === array_map(static fn(array $word): string => self::plain($word['text']), array_slice($words, $at, count($spoken)))) {
                return count($spoken);
            }
        }
        return null;
    }

    /** Places of scenes that are gone are left out, as they would only be in the way. */
    private static function placesUsed(array $places, array $plans): array
    {
        $used = array_map('mb_strtolower', array_column($plans, 'place'));
        return array_values(array_filter($places, static fn(array $place): bool => in_array(mb_strtolower($place['name']), $used, true)));
    }

    /** Letters and numbers only, as quotes and dashes often change when text is pasted. */
    private static function plain(string $word): string
    {
        return mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $word));
    }

    private static function quote(array $words): string
    {
        $text = implode(' ', array_column(array_slice($words, 0, 12), 'text'));
        return mb_strlen($text) > 90 ? mb_substr($text, 0, 90) . '...' : $text;
    }

    /** The people in the answer, with what is already known of them where it says nothing, then the rest. */
    private static function people(array $new, array $cast): array
    {
        $known = array_combine(array_map(static fn(array $person): string => mb_strtolower($person['name']), $cast), $cast);
        $people = [];
        foreach (array_filter($new, 'is_array') as $person) {
            $before = $known[mb_strtolower(self::text($person, 'name'))] ?? ['look' => '', 'voice' => ''];
            $people[] = ['name' => self::text($person, 'name'), 'look' => self::text($person, 'look') ?: $before['look'], 'voice' => self::text($person, 'voice') ?: $before['voice'],
                'pose' => self::text($person, 'pose') ?: ($before['pose'] ?? '')] + $before;
        }
        return [...$people, ...$cast];
    }

    private static function text(array $from, string $field): string
    {
        return is_scalar($from[$field] ?? null) ? trim((string)$from[$field]) : '';
    }

    /** The second half of what Claude is given, after the scene writer's prompt. */
    public static function script(array $episode, bool $upright): string
    {
        $about = Plain::text($episode['topic']);
        $people = implode("\n", array_map(static fn(array $person): string => "- {$person['name']}: " . (rtrim($person['look'], '. ') ?: 'heard, not seen') . ". Voice: {$person['voice']}", $episode['cast_list']));
        $places = implode("\n", array_map(static fn(array $place): string => "- {$place['name']}: {$place['look']}", $episode['places'] ?? []));
        return implode("\n\n", array_filter(['Title: ' . $episode['working_title'], 'The video is ' . ($upright ? 'upright, 9:16.' : 'wide, 16:9.'), $about === '' ? '' : "What it is about:\n" . $about,
            $people === '' ? '' : "The people so far:\n" . $people, $places === '' ? '' : "The places so far. Use these names again:\n" . $places, "Here is your script:\n\n" . Plain::text($episode['script'])]));
    }
}
