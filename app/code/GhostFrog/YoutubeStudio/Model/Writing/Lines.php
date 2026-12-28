<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

use GhostFrog\YoutubeStudio\Model\Rendering\Mixer;

/**
 * A script with characters: one line of speech to a paragraph, "Name: what they say". Pictures may change in the middle of
 * a line while its voice carries on, so lines are cut into short pieces to plan against. Pure, for tests.
 */
final class Lines
{
    public const NARRATOR = 'Narrator';
    /** Kokoro's British voices, then our mixes of them (MIXES in the renderer's voice.py), then its American ones. */
    public const VOICES = ['bm_george' => 'George, man', 'bm_fable' => 'Fable, man', 'bm_lewis' => 'Lewis, man', 'bm_daniel' => 'Daniel, man',
        'bf_emma' => 'Emma, woman', 'bf_isabella' => 'Isabella, woman', 'bf_alice' => 'Alice, woman', 'bf_lily' => 'Lily, woman',
        'bm_arthur' => 'Arthur, man', 'bm_harry' => 'Harry, man', 'bm_stanley' => 'Stanley, man', 'bm_tom' => 'Tom, man',
        'bf_rose' => 'Rose, woman', 'bf_grace' => 'Grace, woman', 'bf_ruby' => 'Ruby, woman', 'bf_florence' => 'Florence, woman',
        'am_fenrir' => 'Fenrir, American man', 'am_michael' => 'Michael, American man', 'am_puck' => 'Puck, American man',
        'am_echo' => 'Echo, American man', 'am_eric' => 'Eric, American man', 'am_liam' => 'Liam, American man',
        'am_onyx' => 'Onyx, American man', 'af_heart' => 'Heart, American woman', 'af_bella' => 'Bella, American woman',
        'af_nicole' => 'Nicole, American woman', 'af_aoede' => 'Aoede, American woman', 'af_kore' => 'Kore, American woman',
        'af_sarah' => 'Sarah, American woman', 'af_nova' => 'Nova, American woman', 'af_alloy' => 'Alloy, American woman',
        'af_sky' => 'Sky, American woman', 'af_jessica' => 'Jessica, American woman', 'af_river' => 'River, American woman'];
    /** Neither side of a cut inside a sentence may have fewer words than this. */
    private const SHORTEST = 4;

    /** @return list<array{who: string, says: string}> A line without a name is the narrator's. */
    public static function parse(string $script): array
    {
        $lines = [];
        foreach (preg_split('/\R+/u', Plain::text($script), -1, PREG_SPLIT_NO_EMPTY) as $line) {
            $named = preg_match('/^\s*(\p{L}[\p{L}\d \'’.-]{0,39}?)\s*:\s+(\S.*)$/u', $line, $match) === 1;
            $says = trim($named ? $match[2] : $line);
            if ($says !== '') {
                $lines[] = ['who' => $named ? $match[1] : self::NARRATOR, 'says' => $says];
            }
        }
        return $lines;
    }

    /** @param list<array{who: string, says: string}> $lines */
    public static function write(array $lines): string
    {
        return implode("\n\n", array_map(static fn(array $line): string => trim((string)$line['who']) . ': '
            . trim(preg_replace('/\s+/u', ' ', (string)$line['says'])), $lines));
    }

    /** @return list<array{line: int, who: string, text: string}> Every word of every line once, in order. */
    public static function pieces(array $lines): array
    {
        $pieces = [];
        foreach ($lines as $number => $line) {
            foreach (Sentences::split($line['says']) as $sentence) {
                $open = '';
                $parts = preg_split('/(?<=[,;:–—])\s+/u', $sentence);
                foreach ($parts as $i => $part) {
                    $open = trim($open . ' ' . $part);
                    $rest = implode(' ', array_slice($parts, $i + 1));
                    if ($rest === '' || Sentences::words($open) >= self::SHORTEST && Sentences::words($rest) >= self::SHORTEST) {
                        $pieces[] = ['line' => $number, 'who' => $line['who'], 'text' => $open];
                        $open = '';
                    }
                }
            }
        }
        return $pieces;
    }

    /**
     * The characters, each with a known voice, and nobody twice. Whoever speaks but is not listed is added.
     *
     * @return list<array{name: string, look: string, voice: string, pose?: string}>
     */
    public static function cast(array $cast, array $lines, string $narrator = 'bm_george'): array
    {
        $clean = [];
        $speakers = array_map(static fn(string $who): array => ['name' => $who], array_column($lines, 'who'));
        foreach ([...array_filter($cast, 'is_array'), ...$speakers] as $person) {
            $name = mb_substr(trim((string)($person['name'] ?? '')), 0, 40);
            $key = mb_strtolower($name);
            if ($name === '' || isset($clean[$key])) {
                continue;
            }
            $used = array_column($clean, 'voice');
            // Nobody is made American without being asked for.
            $british = array_filter(array_keys(self::VOICES), static fn(string $key): bool => $key[0] === 'b');
            $free = array_values(array_diff($british, $used, [$narrator]));
            $voice = (string)($person['voice'] ?? '');
            $clean[$key] = ['name' => $name, 'look' => mb_substr(trim((string)($person['look'] ?? '')), 0, 500),
                'voice' => isset(self::VOICES[$voice]) ? $voice : ($key === mb_strtolower(self::NARRATOR) ? $narrator : ($free[0] ?? $narrator))]
                + Mixer::kept($person) + (trim((string)($person['pose'] ?? '')) === '' ? [] : ['pose' => mb_substr(trim((string)$person['pose']), 0, 500)]);
        }
        return array_values($clean);
    }

    public static function voice(array $cast, string $who, string $usual): string
    {
        foreach ($cast as $person) {
            if (mb_strtolower($person['name']) === mb_strtolower($who)) {
                return $person['voice'];
            }
        }
        return $usual;
    }
}
