<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

use GhostFrog\YoutubeStudio\Model\Workflow;

/** What Claude is asked for a video with characters: first the script, then its shots. Pure. */
final class StoryPrompt
{
    public const SCRIPT = <<<'TXT'
You write short videos for YouTube that are cut like a music video: a person speaking or just being there, then the place they
are in, then another person. The voices carry on over the cuts. British voices read exactly what you write.

Shape: open in the middle of something, with a line that makes people need the next one. Then who and where, then things
change or get worse, then an ending that lands and could not have been guessed from the first line. One clear idea. Every
line moves it on. In a video of over a minute and a half, turn it again about every 40 seconds.

Write for the ear and for actors: how people really talk, short, unfinished if need be, each person different from the others.
Between 1 and 4 characters. A narrator, called Narrator, may speak too when the story is better told, or alone for a
monologue. Leave things unsaid that a picture can show. British spelling. No stage directions, brackets, emojis or sound
effects in the lines. A line is one person's speech, at most about 35 words; use several lines in a row for a longer speech.

It must be wholly original: no existing characters, plots, songs or real people. If it states facts about the real world,
search the web and check each, list them in claims with the page that supports them at its exact address, and never invent a
source. Otherwise claims is empty.

cast lists everyone who speaks or is seen, the Narrator only if there is one. look is what an artist needs to draw them the same every
time: age, build, face, hair, clothes with colours, one thing that marks them out. At most 40 words, no names of real people
or artists. "" for the Narrator. voice is one of the voices; give each a different one that suits.

Also give three honest title options of at most 70 characters, a two to four sentence description for YouTube, up to 12
tags, at most four words for the thumbnail, and in notes anything the maker should decide or check.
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
added. No words or lettering in it, no real people, brands, artists or film styles; the style is added too. Upright pictures suit one or two people; keep
what matters near the middle.

same_as saves drawing: the number, from 1, of an earlier shot whose picture this shot shows again, for coming back to a face or place, usually with another
move. 0 for a new picture. Not for the shot just before. A picture shown again must
still fit what is said and what has happened since. Still fill in shows and picture.

move is what the frame does over a still: in, out, left, right, up or down. In for thoughts and tension, out for endings, sideways for places.
make says how it comes to life:
- still: the picture with that move is enough. Most shots.
- clip: something in it must move: a head turning, hair, smoke, rain, hands. At most a third of the shots, the ones that matter most.
- 3d: the movement itself is the point, or the camera must travel: vehicles, someone crossing a room, a turn, a chase. Few, or none.
moves says in one sentence what moves and how, for clip and 3d, and is "" for still. Every shot needs a picture description whatever make is.
TXT;

    public static function scriptSchema(): array
    {
        $claim = Schema::object(['claim' => Schema::text(), 'source_title' => Schema::text(), 'source_url' => Schema::text()]);
        return Schema::object([
            'cast' => Schema::list(Schema::object(['name' => Schema::text(), 'look' => Schema::text(),
                'voice' => Schema::oneOf(array_keys(Lines::VOICES))])),
            'lines' => Schema::list(Schema::object(['who' => Schema::text(), 'says' => Schema::text()])),
            'claims' => Schema::list($claim), 'titles' => Schema::list(Schema::text()), 'description' => Schema::text(),
            'tags' => Schema::list(Schema::text()), 'thumbnail_text' => Schema::text(), 'notes' => Schema::text(),
        ]);
    }

    public static function script(array $episode, int $words): string
    {
        $lines = [
            'Working title: ' . $episode['working_title'], 'What it is about: ' . ($episode['topic'] ?: 'as the title says'),
            'What the maker wants: ' . ($episode['angle'] ?: 'yours to choose'),
            'Voices: ' . implode('; ', array_map(static fn(string $key, string $name): string => "$key ($name)", array_keys(Lines::VOICES), Lines::VOICES)),
            'Length: about ' . $words . ' words spoken in all, between ' . (int)round($words * .9) . ' and ' . (int)round($words * 1.08) . '.',
        ];
        if (trim((string)$episode['feedback']) !== '' && trim((string)$episode['script']) !== '') {
            $lines[] = "\nThe cast now:\n" . self::people($episode['cast_list']) . "\n\nThe previous draft:\n" . $episode['script'];
            $lines[] = "\nRewrite it to fix this, keeping what works:\n" . $episode['feedback'];
        }
        return implode("\n", $lines);
    }

    public static function shotSchema(): array
    {
        return Schema::object(['shots' => Schema::list(Schema::object([
            'first' => Schema::whole(), 'last' => Schema::whole(), 'seconds' => Schema::number(), 'shows' => Schema::list(Schema::text()),
            'picture' => Schema::text(), 'same_as' => Schema::whole(), 'move' => Schema::oneOf(ShotPrompt::MOTIONS),
            'make' => Schema::oneOf(StoryShots::MAKES), 'moves' => Schema::text(),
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
