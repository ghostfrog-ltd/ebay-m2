<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

use RuntimeException;

/** Turns Claude's plan for a video with characters into shots the renderer can trust: every word spoken once, in order. Pure. */
final class StoryShots
{
    public const MAKES = ['still', 'clip', '3d'];

    /**
     * @param list<array> $planned
     * @param list<array{line: int, who: string, text: string}> $pieces
     * @return list<array>
     */
    public static function build(array $planned, array $pieces, array $cast, string $voice): array
    {
        if ($pieces === []) {
            throw new RuntimeException('The script is empty.');
        }
        $total = count($pieces);
        $shots = $numbers = [];
        $next = 1;
        foreach (array_values(array_filter($planned, 'is_array')) as $n => $plan) {
            [$first, $last] = [(int)($plan['first'] ?? 0), (int)($plan['last'] ?? 0)];
            $silent = $first <= 0 && $last <= 0;
            if (!$silent && ($last < $next || $next > $total)) {
                continue;
            }
            $numbers[$n + 1] = count($shots);
            if ($silent) {
                $shots[] = self::shot($plan, [], $cast, $voice);
                continue;
            }
            // Pieces left out go with the next shot. A shot over two people's lines becomes one for each, as each has a
            // voice, joined so that the picture carries on.
            foreach (self::byLine(array_slice($pieces, $next - 1, min($last, $total) - $next + 1)) as $n => $said) {
                $shots[] = ['joined' => $n > 0] + self::shot($plan, $said, $cast, $voice);
            }
            $next = min($last, $total) + 1;
        }
        if ($next === 1) {
            throw new RuntimeException('Claude planned no usable shots.');
        }
        if ($next <= $total) {
            foreach (self::byLine(array_slice($pieces, $next - 1)) as $said) {
                $shots[] = ['joined' => true] + self::shot(end($planned), $said, $cast, $voice);
            }
        }
        foreach ($shots as $i => $shot) {
            // A picture shown again must be from an earlier shot that has one of its own.
            $from = $shot['same_as'] > 0 ? ($numbers[$shot['same_as']] ?? null) : null;
            $source = $from !== null && $from < $i ? ($shots[$from]['same_as'] ?: $shots[$from]['id']) : null;
            $shots[$i] = ['id' => sprintf('s%02d', $i + 1), 'same_as' => $source] + $shot;
            // Straight after itself, a picture carries on: cutting to the same thing looks like a mistake.
            $before = $i > 0 ? ($shots[$i - 1]['same_as'] ?? $shots[$i - 1]['id']) : null;
            $shots[$i]['joined'] = $shot['joined'] || $source !== null && $source === $before;
        }
        return $shots;
    }

    private static function byLine(array $pieces): array
    {
        $lines = [];
        foreach ($pieces as $piece) {
            $lines[$piece['line']][] = $piece;
        }
        return array_values($lines);
    }

    private static function shot(array $plan, array $said, array $cast, string $voice): array
    {
        $known = array_column($cast, 'name');
        $who = $said[0]['who'] ?? '';
        $picture = mb_substr(trim((string)($plan['picture'] ?? '')), 0, 1500);
        $move = in_array($plan['move'] ?? '', ShotPrompt::MOTIONS, true) ? $plan['move'] : 'in';
        $make = in_array($plan['make'] ?? '', self::MAKES, true) ? $plan['make'] : 'still';
        return [
            'type' => 'image', 'narration' => implode(' ', array_column($said, 'text')), 'who' => $who,
            // Shots of one line are spoken in one go, and only the picture is cut.
            'take' => $said[0]['line'] ?? null, 'voice' => $said === [] ? null : Lines::voice($cast, $who, $voice),
            'seconds' => $said === [] ? round(min(8, max(1, (float)($plan['seconds'] ?? 2))), 1) : 0,
            'shows' => array_values(array_intersect($known, array_map('strval', (array)($plan['shows'] ?? [])))),
            'image_prompt' => $picture !== '' ? $picture : 'The place where this happens', 'same_as' => (int)($plan['same_as'] ?? 0),
            'make' => $make, 'moves' => $make === 'still' ? '' : mb_substr(trim((string)($plan['moves'] ?? '')), 0, 500), 'motion' => $move,
            // What the other kind of video uses.
            'screen_text' => '', 'character' => false, 'focus_x' => .5, 'focus_y' => .5, 'items' => [], 'unit' => '', 'layout' => 'row',
            'joined' => false, 'links' => [], 'source' => null, 'people' => [], 'setting' => 'plain',
        ];
    }

    /** About how long a shot lasts, before the voice has been recorded. */
    public static function seconds(array $shot): float
    {
        return ($shot['seconds'] ?? 0) > 0 ? (float)$shot['seconds'] : round(max(1.5, Sentences::words($shot['narration']) / 2.5), 1);
    }
}
