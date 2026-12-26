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

Also give three honest title options of at most 70 characters, a two to four sentence description for YouTube, up to 12 tags, at most four
words for the thumbnail, and in notes anything the maker should decide or check, briefly.
TXT;

    /** What the editor must give back, after the editor's prompt. */
    private const EDITING = <<<'TXT'
You get the brief, what the writer knows about the people, and the script. Give back:
- marked: each line you would not let through, quoted, with what is wrong with it in a few words.
- lines: the whole script after your changes, every line in order, with the ones you left alone word for word. Same people, same names, about the same
  length in all, and no new facts about the real world. No stage directions, brackets or emojis: a voice reads out exactly what is there.
TXT;

    public const SHOTS = <<<'TXT'
You are the director of a short video cut like a music video. The script is approved and fixed. You get it as numbered pieces, each with
who says it. Plan the shots that cover every piece, in order.

Rhythm: shots of 2 to 5 seconds, about 5 to 12 words. Speech runs at about 2.5 words a second. Change the picture inside a long line as well
as between lines, as the voice carries on, and let one shot run over several short lines. Vary the lengths. The maker creates every new picture by
hand, so keep to the numbers of shots and new pictures you are given. Do not simply show whoever is talking: go from a face, to what they are talking about, to the
street or room, to a hand, to whoever is listening. Never more than two shots of the same kind in a row. Open on the most arresting
picture.

A shot without words is first and last 0, with seconds 1.5 to 4. Use a few, between lines and never inside one: to arrive somewhere, to let something land, and at
the end. seconds is 0 for a shot with words.

picture describes one still for an artist: how close it is (wide, medium, close-up), who and what, what they are doing, the place, light and mood.
Concrete and simple. Name the people in shows and call them by name in the picture, but do not describe their faces or clothes, as those are
added. The artist writes nonsense wherever a sign would be, so choose angles with nowhere for one: no shop or pub fronts,
name boards, menus, posters, labels or packets facing us; close in, look along the street or leave the background dark. Say how light or dark it is and what
hour. If a food or an object is unusual, describe its shape and colour, not only its name. No real people, brands, artists or film styles; the style is added too. Upright pictures suit one or two people; keep
what matters near the middle.

same_as saves drawing: the number, from 1, of an earlier shot whose picture this shot shows again, for coming back to a face or place, usually with another
move. 0 for a new picture. Not for the shot just before. A picture shown again must
still fit what is said and what has happened since. Still fill in shows and picture.

move is what the frame does over a still: in, out, left, right, up or down. In for thoughts and tension, out for endings, sideways for places.
Every picture is turned into a few seconds of real film, so every shot needs movement. moves says in one or two sentences what moves and how, starting
from the picture as it is: small true things for people (breathing, a blink, eyes going to the door, a thumb turning a ring, a cloth going round), and what
the place does (rain, smoke, steam, headlights, a swinging lamp), and what the camera does if anything. Only what fits in the shot's seconds. Nobody new
comes in, nothing changes into something else, and nobody speaks or moves their lips, as the voice is laid over it. For a picture shown again, a different movement.

make is clip for nearly every shot. It is 3d when the movement has to be exact and is worth blocking out first: vehicles, someone crossing a room, a turn, a
chase, a camera that travels. Few, or none.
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
            'tags' => Schema::list(Schema::text()), 'thumbnail_text' => Schema::text(), 'notes' => Schema::text(),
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
            'Working title: ' . $episode['working_title'], 'What it is about: ' . ($episode['topic'] ?: 'as the title says'),
            'What the maker wants: ' . ($episode['angle'] ?: 'yours to choose'),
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
            $lines[] = "\nThe cast now:\n" . self::people($episode['cast_list']) . "\n\nThe previous draft:\n" . $episode['script'];
            $lines[] = "\nThe maker wants this changed. Change what that needs and leave every other line word for word, unless they ask for a new script:\n" . $episode['feedback'];
        }
        return implode("\n", $lines);
    }

    public static function shotSchema(): array
    {
        return Schema::object(['shots' => Schema::list(Schema::object([
            'first' => Schema::whole(), 'last' => Schema::whole(), 'seconds' => Schema::number(), 'shows' => Schema::list(Schema::text()),
            'picture' => Schema::text(), 'same_as' => Schema::whole(), 'move' => Schema::oneOf(ShotPrompt::MOTIONS),
            'make' => Schema::oneOf(['clip', '3d']), 'moves' => Schema::text(),
        ]))]);
    }

    /** @param list<array{line: int, who: string, text: string}> $pieces */
    public static function shots(array $episode, array $pieces): string
    {
        $numbered = [];
        foreach ($pieces as $i => $piece) {
            $new = $i === 0 || $pieces[$i - 1]['line'] !== $piece['line'];
            $numbered[] = ($new ? "\n{$piece['who']}:\n" : '') . ($i + 1) . '. ' . $piece['text'];
        }
        $shots = self::shotCount($pieces);
        return 'Title: ' . $episode['working_title'] . "\nPicture: "
            . ($episode['format'] === Workflow::SHORT ? 'upright, 9:16' : 'wide, 16:9')
            . "\nShots: about $shots, of which at most " . (int)ceil($shots * .6) . ' with a new picture.' . "\n\nCast:\n" . self::people($episode['cast_list'])
            . "\n\nPieces:" . implode("\n", $numbered)
            . (trim((string)$episode['feedback']) === '' ? '' : "\n\nChange this from the last plan:\n" . $episode['feedback']);
    }

    /** One about every 3.2 seconds, with a little for the shots without words. */
    public static function shotCount(array $pieces): int
    {
        return max(3, (int)round(Sentences::words(implode(' ', array_column($pieces, 'text'))) / 2.5 / 3.2) + 2);
    }

    private static function people(array $cast): string
    {
        return implode("\n", array_map(static fn(array $person): string => "- {$person['name']}: "
            . ($person['look'] ?: 'heard, not seen'), $cast)) ?: 'none';
    }
}
