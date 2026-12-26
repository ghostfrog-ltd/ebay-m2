<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

use GhostFrog\YoutubeStudio\Model\Workflow;

/** What Claude is asked for a video with characters: first the script, then its shots. Pure. */
final class StoryPrompt
{
    /** What the script must be, after the writer's prompt, which is a setting. */
    private const RULES = <<<'TXT'
The video is cut like a music video: a person, then the place they are in, then someone or something else, with the voices carrying on over
the cuts. British voices read exactly what you write, so spelling is British and there are no stage directions, brackets, emojis or sound
effects in the lines. A pause is a full stop or three dots. A line is one person's speech, at most about 45 words; a longer speech is several
lines in a row by the same person.

Work in this order:
1. people: for each one, what they want, what they hide and how they talk, in a sentence each.
2. takes: three really different ways into this, each with its idea in one sentence and its first four or so lines.
3. chosen: which take sounds most like somebody really talking, and why, in a sentence.
4. lines: the whole script, from that take. It keeps to the length asked for.

It must be wholly original: no existing characters, plots, songs or real people. If it states facts about the real world, search the web and check
each, list them in claims with the page that supports them at its exact address, and never invent a source. Otherwise claims is empty.

cast lists everyone who speaks or is seen. Somebody only heard, never seen, has "" as their look. Otherwise look is what an artist needs to draw them
the same every time, starting with "a man" or "a woman" and the like: age, build, face, hair, clothes with colours, one thing that marks them out. At
most 40 words, no names of real people or artists. voice is one of the voices; give each a different one that suits.

Also give three honest title options of at most 70 characters, a two to four sentence description for YouTube, up to 12 tags, and at most four
words for the thumbnail.
TXT;

    /** What the editor must give back, after the editor's prompt. */
    private const EDITING = <<<'TXT'
You get the brief, what the writer knows about the people, and the script. Give back:
- marked: each line you would not let through, quoted, with what is wrong with it in a few words.
- lines: the whole script after your changes, every line in order, with the ones you left alone word for word. Same people, same names, about the same
  length in all, and no new facts about the real world. No stage directions, brackets or emojis: a voice reads out exactly what is there.
TXT;

/** What a plan of shots must be, after the shot planner's prompt, which is a setting. */
    private const PLANNING = <<<'TXT'
The script is approved and fixed. You get it as numbered pieces, each with who says it. Every piece belongs to one scene, in order: first and last are the numbers it runs
from and to, and it may take in what several people say. Speech runs at about 2.5 words a second. A scene without words is first and last 0, with seconds 2 to 6, and goes
between lines. seconds is 0 for a scene with words.

picture describes the scene's one picture, for an artist: who and what, what they are in the middle of doing, as in a photo taken while they do it (which foot is forward,
where the hands are), what is near the camera and what is behind, the place, light and mood, and the hour. Concrete and simple. Name the people in shows and call them by
name in the picture, but do not describe their faces or clothes, as those are added. The artist writes nonsense wherever a sign would be, so choose angles with nowhere
for one: no shop or pub fronts, name boards, menus, posters, labels or packets facing us. If a food or an object is unusual, describe its shape and colour, not only its
name. No real people, brands, artists or film styles; the style is added too. In an upright picture keep what matters near the middle.

moves says what happens in the scene from start to finish, in two to five sentences: who does what, in order, where they go, what the whole body does, and what else moves. It
must fit in the scene's seconds. Nobody speaks or moves their lips, as the voice is laid over it.

style is how every picture of the video looks, in one or two sentences for the artist: the medium, the light, the colours, the time of day, the lens. Take it from what the
maker wrote about the video, in their words where they gave any. If they gave none, choose a realistic look that suits the story. No artists or film titles.
TXT;

    public static function scriptSchema(): array
    {
        $lines = self::lines();
        $claim = Schema::object(['claim' => Schema::text(), 'source_title' => Schema::text(), 'source_url' => Schema::text()]);
        return Schema::object([
            'people' => Schema::list(Schema::object(['name' => Schema::text(), 'wants' => Schema::text(), 'hides' => Schema::text(), 'talks' => Schema::text()])),
            'takes' => Schema::list(Schema::object(['idea' => Schema::text(), 'lines' => $lines])), 'chosen' => Schema::text(),
            'cast' => Schema::list(Schema::object(['name' => Schema::text(), 'look' => Schema::text(),
                'voice' => Schema::oneOf(array_keys(Lines::VOICES))])),
            'lines' => $lines,
            'claims' => Schema::list($claim), 'titles' => Schema::list(Schema::text()), 'description' => Schema::text(),
            'tags' => Schema::list(Schema::text()), 'thumbnail_text' => Schema::text(),
        ]);
    }

    private static function lines(): array
    {
        return Schema::list(Schema::object(['who' => Schema::text(), 'says' => Schema::text()]));
    }

    /** @param string $craft The writer's prompt: this video's, or the usual one. */
    public static function writer(string $craft, string $examples): string
    {
        return trim($craft) . "\n\n" . self::RULES . (trim($examples) === '' ? '' : "\n\nThe maker likes how people talk in these. Learn the "
            . "rhythm, the looseness and the humour. Never use their words, people or situations:\n" . trim($examples));
    }

    public static function editor(string $craft): string
    {
        return trim($craft) . "\n\n" . self::EDITING;
    }

    public static function editSchema(): array
    {
        return Schema::object(['marked' => Schema::list(Schema::object(['line' => Schema::text(), 'wrong' => Schema::text()])), 'lines' => self::lines()]);
    }

    /** @param array $draft The writer's answer. */
    public static function edit(array $episode, array $draft, int $words): string
    {
        return implode("\n", self::brief($episode, $words)) . "\n\nThe people:\n" . implode("\n", array_map(static fn(array $person): string =>
            "- {$person['name']} wants: {$person['wants']} Hides: {$person['hides']} Talks: {$person['talks']}", (array)($draft['people'] ?? [])))
            . "\n\nThe script:\n" . Lines::write((array)$draft['lines']);
    }

    private static function brief(array $episode, int $words): array
    {
        return [
            'Working title: ' . $episode['working_title'], 'What it is about: ' . (Plain::text($episode['topic']) ?: 'as the title says'),
            $episode['kind'] === Workflow::VOICE ? 'Who speaks: one person only, over the pictures. They are telling a mate what '
                . 'happened, not presenting. Others may be seen but never speak.' : 'Who speaks: two people, or up to four when it needs them.',
            'Length: about ' . $words . ' words spoken in all, between ' . (int)round($words * .9) . ' and ' . (int)round($words * 1.08) . '.',
        ];
    }

    public static function script(array $episode, int $words): string
    {
        $lines = [...self::brief($episode, $words),
            'Voices: ' . implode('; ', array_map(static fn(string $key, string $name): string => "$key ($name)", array_keys(Lines::VOICES), Lines::VOICES)),
        ];
        if (trim((string)$episode['feedback']) !== '' && trim((string)$episode['script']) !== '') {
            $lines[] = "\nThe cast now:\n" . self::people($episode['cast_list']) . "\n\nThe previous draft:\n" . Plain::text($episode['script']);
            $lines[] = "\nThe maker wants this changed. Change what that needs and leave every other line word for word, unless they ask for a new script:\n" . $episode['feedback'];
        }
        return implode("\n", $lines);
    }

    /** @param string $craft The shot planner's prompt: this video's, or the usual one. */
    public static function planner(string $craft): string
    {
        return trim($craft) . "\n\n" . self::PLANNING;
    }

    public static function shotSchema(): array
    {
        return Schema::object(['shots' => Schema::list(Schema::object([
            'first' => Schema::whole(), 'last' => Schema::whole(), 'seconds' => Schema::number(), 'shows' => Schema::list(Schema::text()),
            'picture' => Schema::text(), 'moves' => Schema::text(),
        ])), 'style' => Schema::text()]);
    }

    /** @param list<array{line: int, who: string, text: string}> $pieces */
    public static function shots(array $episode, array $pieces): string
    {
        $numbered = [];
        foreach ($pieces as $i => $piece) {
            $new = $i === 0 || $pieces[$i - 1]['line'] !== $piece['line'];
            $numbered[] = ($new ? "\n{$piece['who']}:\n" : '') . ($i + 1) . '. ' . $piece['text'];
        }
                return 'Title: ' . $episode['working_title'] . "\nWhat the maker wrote about it: " . (Plain::text($episode['topic']) ?: 'nothing more') . "\nPicture: "
            . ($episode['format'] === Workflow::SHORT ? 'upright, 9:16' : 'wide, 16:9')
            . "\nScenes: about " . self::sceneCount($pieces) . ".\n\nCast:\n" . self::people($episode['cast_list'])
            . "\n\nPieces:" . implode("\n", $numbered)
            . (trim((string)$episode['feedback']) === '' ? '' : "\n\nChange this from the last plan:\n" . $episode['feedback']);
    }

    /** One about every 12 seconds. */
    public static function sceneCount(array $pieces): int
    {
        return max(2, (int)round(Sentences::words(implode(' ', array_column($pieces, 'text'))) / 2.5 / 12));
    }

    private static function people(array $cast): string
    {
        return implode("\n", array_map(static fn(array $person): string => "- {$person['name']}: "
            . ($person['look'] ?: 'heard, not seen'), $cast)) ?: 'none';
    }
}
