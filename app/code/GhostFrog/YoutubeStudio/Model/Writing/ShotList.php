<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

use RuntimeException;

/**
 * Turns Claude's plan into shots the renderer can trust: every sentence spoken once and in order, and any shot
 * without what its type needs turned into one that works. Pure, for tests.
 */
final class ShotList
{
    public const NEEDS_IMAGE = ['image', 'closeup'];

    /**
     * @param list<array> $planned
     * @param list<string> $sentences
     * @return list<array>
     */
    public static function build(array $planned, array $sentences, int $sources, bool $stickmen = false): array
    {
        $total = count($sentences);
        if ($total === 0) {
            throw new RuntimeException('The script is empty.');
        }
        usort($planned, static fn(array $a, array $b): int => (int)($a['first_sentence'] ?? 0) <=> (int)($b['first_sentence'] ?? 0));
        $shots = [];
        $next = 1;
        foreach ($planned as $plan) {
            if ($next > $total) {
                break;
            }
            $last = min($total, max($next, (int)($plan['last_sentence'] ?? $next)));
            // A shot whose sentences are all taken already is a leftover.
            if ((int)($plan['last_sentence'] ?? 0) < $next) {
                continue;
            }
            $shots[] = self::shot($plan, implode(' ', array_slice($sentences, $next - 1, $last - $next + 1)), $sources, $stickmen);
            $next = $last + 1;
        }
        if ($shots === []) {
            throw new RuntimeException('Claude planned no usable shots.');
        }
        if ($next <= $total) {
            $shots[count($shots) - 1]['narration'] .= ' ' . implode(' ', array_slice($sentences, $next - 1));
        }
        foreach ($shots as $i => $shot) {
            $shots[$i] = ['id' => sprintf('s%02d', $i + 1)] + $shot;
        }
        return $shots;
    }

    public static function needsImage(array $shot): bool
    {
        return in_array($shot['type'], self::NEEDS_IMAGE, true) && !($shot['joined'] ?? false);
    }

    /** The picture or clip a shot will use: the one picked for it, or for the shot whose picture it shows again. */
    public static function picked(array $shot, array $pictures): ?array
    {
        foreach ([$shot['id'], $shot['same_as'] ?? null] as $id) {
            foreach ($pictures[$id] ?? [] as $picture) {
                if ($picture['picked']) {
                    return $picture;
                }
            }
        }
        return null;
    }

    /** The newest still picture for a shot, from the one it repeats if it has none: what a moving clip is made from. */
    public static function still(array $shot, array $pictures): ?array
    {
        foreach ([$shot['id'], $shot['same_as'] ?? null] as $id) {
            $stills = array_filter($pictures[$id] ?? [], static fn(array $picture): bool => !self::moves($picture));
            $picked = array_filter($stills, static fn(array $picture): bool => (bool)$picture['picked']);
            if ($stills !== []) {
                return end($picked) ?: end($stills);
            }
        }
        return null;
    }

    public static function moves(?array $picture): bool
    {
        return $picture !== null && str_ends_with((string)$picture['path'], '.mp4');
    }

    /** About how long the shot at a place in the list is on screen, with the lines that carry on over it. */
    public static function seconds(array $shots, int $at): float
    {
        $seconds = StoryShots::seconds($shots[$at]);
        while ($shots[++$at]['joined'] ?? false) {
            $seconds += StoryShots::seconds($shots[$at]);
        }
        return $seconds;
    }

    private static function shot(array $plan, string $narration, int $sources, bool $stickmen): array
    {
        $type = in_array($plan['type'] ?? '', $stickmen ? ShotPrompt::STICKMEN_TYPES : ShotPrompt::TYPES, true)
            ? $plan['type'] : 'title';
        $items = [];
        foreach (array_slice((array)($plan['items'] ?? []), 0, 6) as $item) {
            $items[] = ['label' => mb_substr(trim((string)($item['label'] ?? '')), 0, 60), 'value' => (float)($item['value'] ?? 0)];
        }
        $links = array_values(array_filter(array_map(static fn(array $link): array => ['from' => (int)($link['from'] ?? -1),
            'to' => (int)($link['to'] ?? -1), 'label' => mb_substr(trim((string)($link['label'] ?? '')), 0, 40)],
            (array)($plan['links'] ?? [])), static fn(array $link): bool => $link['from'] !== $link['to']
                && isset($items[$link['from']], $items[$link['to']])));
        $one = static fn(mixed $value, array $known): string => in_array($value, $known, true) ? $value : $known[0];
        $people = array_map(static fn(array $person): array => [
            'action' => $one($person['action'] ?? '', ShotPrompt::ACTIONS), 'mood' => $one($person['mood'] ?? '', ShotPrompt::MOODS),
            'holds' => $one($person['holds'] ?? '', ShotPrompt::HOLDS), 'says' => mb_substr(trim((string)($person['says'] ?? '')), 0, 40),
        ], array_slice(array_values(array_filter((array)($plan['people'] ?? []), 'is_array')), 0, ShotPrompt::MOST_PEOPLE));
        // Stick men are never drawn by a picture, so a prompt must not turn a shot into one.
        $prompt = $stickmen ? '' : trim((string)($plan['image_prompt'] ?? ''));
        $text = mb_substr(trim((string)($plan['screen_text'] ?? '')), 0, 200);
        $source = (int)($plan['source'] ?? 0);

        $works = match ($type) {
            'image', 'closeup' => $prompt !== '',
            'people' => $people !== [],
            'diagram' => count($items) >= 2,
            'bars' => count($items) >= 2 && max(array_column($items, 'value')) > 0 && min(array_column($items, 'value')) >= 0,
            'gears' => count($items) >= 2 && count($items) <= 4 && min(array_column($items, 'value')) >= 6
                && max(array_column($items, 'value')) <= 80,
            'source' => $source >= 0 && $source < $sources,
            default => true,
        };
        if (!$works) {
            $type = $people !== [] && $stickmen ? 'people' : ($prompt === '' ? 'title' : 'image');
        }
        if ($type === 'title' && $text === '') {
            $text = implode(' ', array_slice(explode(' ', $narration), 0, 6));
        }
        $clamp = static fn(mixed $value): float => round(min(0.9, max(0.1, (float)$value)), 3);
        return [
            'type' => $type, 'narration' => $narration, 'screen_text' => $text, 'image_prompt' => $prompt,
            'character' => (bool)($plan['character'] ?? false),
            'motion' => in_array($plan['motion'] ?? '', ShotPrompt::MOTIONS, true) ? $plan['motion'] : 'in',
            'focus_x' => $clamp($plan['focus_x'] ?? .5), 'focus_y' => $clamp($plan['focus_y'] ?? .5),
            'items' => $items, 'unit' => mb_substr(trim((string)($plan['unit'] ?? '')), 0, 20),
            'layout' => in_array($plan['layout'] ?? '', ShotPrompt::LAYOUTS, true) ? $plan['layout'] : 'row',
            'links' => $links, 'source' => $type === 'source' ? $source : null,
            'people' => $type === 'people' ? $people : [], 'setting' => $one($plan['setting'] ?? '', ShotPrompt::SETTINGS),
        ];
    }
}
