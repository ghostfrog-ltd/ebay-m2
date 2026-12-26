<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Scene;

use GhostFrog\YoutubeStudio\Model\Writing\Pasted;
use InvalidArgumentException;

/** The 3D scene an AI gave back. What is wrong with it is said all at once, in words to give back to the AI. Pure. */
final class FilmJson
{
    private const MOST_SAID = 8;

    /**
     * @param array $film The film there is, which an answer with only some of the shots is laid over.
     * @param list<array{id: string, seconds: float}> $shots The episode's scenes.
     */
    public static function read(string $text, array $film, array $shots): array
    {
        $answer = Pasted::json($text);
        if (!is_array($answer['shots'] ?? null) || $answer['shots'] === []) {
            throw new InvalidArgumentException('There are no shots in it. It should have the lists "sets", "people" and "shots", as in layout.json.');
        }
        $ids = array_column($shots, 'id');
        $made = Film::merge([], $answer);
        $whole = array_diff($ids, self::names($made['shots'], 'id')) === [];
        $made = $whole ? $made : Film::merge($film, $answer);
        $wrong = self::wrong($made, $ids);
        if ($wrong !== []) {
            $more = count($wrong) - self::MOST_SAID;
            throw new InvalidArgumentException(implode(' ', array_slice($wrong, 0, self::MOST_SAID)) . ($more > 0 ? " And $more more." : ''));
        }
        return $made;
    }

    /** @return string[] */
    private static function wrong(array $film, array $ids): array
    {
        $wrong = [];
        [$sets, $people] = [self::names($film['sets'], 'name'), self::names($film['people'], 'name')];
        $missing = array_diff($ids, self::names($film['shots'], 'id'));
        if ($missing !== []) {
            $wrong[] = 'These scenes are missing from shots: ' . implode(', ', $missing) . '.';
        }
        foreach ($film['sets'] as $set) {
            $name = 'Set "' . $set['name'] . '"';
            $wrong = [...$wrong, ...self::unknown($name, $set, ['place' => Spec::PLACES, 'light' => Spec::LIGHTS])];
            foreach (self::list($set, 'things') as $thing) {
                $wrong = [...$wrong, ...self::unknown($name, $thing, ['kind' => Spec::THINGS])];
            }
        }
        foreach ($film['people'] as $person) {
            $wrong = [...$wrong, ...self::unknown($person['name'], $person, ['hairstyle' => Spec::HAIRSTYLES])];
        }
        foreach ($film['shots'] as $shot) {
            $name = 'Shot ' . $shot['id'];
            if (!in_array(mb_strtolower($shot['id']), $ids, true)) {
                continue;
            }
            if (!in_array(mb_strtolower(self::text($shot, 'set')), $sets, true)) {
                $wrong[] = "$name is in \"" . self::text($shot, 'set') . '", which is not one of the sets.';
            }
            $camera = self::list((array)($shot['camera'] ?? []), 'keys');
            if ($camera === []) {
                $wrong[] = "$name has no camera keys.";
            }
            foreach ($camera as $key) {
                $wrong = [...$wrong, ...self::unknown("$name, camera", $key, ['look' => Spec::LOOKS])];
            }
            $seen = self::list($shot, 'people');
            if (count($seen) > Spec::MOST_PEOPLE) {
                $wrong[] = "$name has more than " . Spec::MOST_PEOPLE . ' people.';
            }
            foreach ($seen as $person) {
                $who = self::text($person, 'name');
                if (!in_array(mb_strtolower($who), $people, true)) {
                    $wrong[] = "$name has \"$who\", who is not in people.";
                }
                if (self::list($person, 'keys') === []) {
                    $wrong[] = "$name does not say where $who is: there are no keys.";
                }
                foreach (self::list($person, 'keys') as $key) {
                    $wrong = [...$wrong, ...self::unknown("$name, $who", $key, ['action' => Spec::ACTIONS, 'facing' => Spec::FACINGS])];
                }
            }
        }
        return array_values(array_unique($wrong));
    }

    /** Words the player does not know. @return string[] */
    private static function unknown(string $where, array $item, array $fields): array
    {
        $wrong = [];
        foreach ($fields as $field => $known) {
            if (!in_array($item[$field] ?? null, $known, true)) {
                $wrong[] = "$where: $field is \"" . self::text($item, $field) . '", and can only be ' . implode(', ', $known) . '.';
            }
        }
        return $wrong;
    }

    /** @return string[] */
    private static function names(array $items, string $key): array
    {
        return array_map(static fn(array $item): string => mb_strtolower((string)$item[$key]), $items);
    }

    /** @return list<array> */
    private static function list(array $from, string $part): array
    {
        return array_values(array_filter(is_array($from[$part] ?? null) ? $from[$part] : [], 'is_array'));
    }

    private static function text(array $from, string $field): string
    {
        return is_scalar($from[$field] ?? null) ? trim((string)$from[$field]) : '';
    }
}
