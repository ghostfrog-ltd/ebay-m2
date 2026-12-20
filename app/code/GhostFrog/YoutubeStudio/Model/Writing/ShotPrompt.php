<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

use GhostFrog\YoutubeStudio\Model\Workflow;

/** What Claude is asked for a shot list. Pure. */
final class ShotPrompt
{
    /** Shot types the renderer can draw, see renderer/ghostfrog_renderer/shots.py. Stick men take the place of pictures. */
    public const TYPES = ['title', 'image', 'closeup', 'diagram', 'gears', 'bars', 'source'];
    public const STICKMEN_TYPES = ['title', 'people', 'diagram', 'gears', 'bars', 'source'];
    /** What stick men can do, see renderer/ghostfrog_renderer/stickmen.py. */
    public const ACTIONS = ['stand', 'walk', 'run', 'jump', 'point', 'wave', 'think', 'shrug', 'cheer', 'talk', 'sit', 'fall'];
    public const MOODS = ['plain', 'happy', 'sad', 'surprised', 'angry', 'worried'];
    public const HOLDS = ['nothing', 'box', 'book', 'phone', 'balloon', 'umbrella'];
    public const SETTINGS = ['plain', 'hills', 'street', 'room', 'castle'];
    public const MOST_PEOPLE = 3;
    public const MOTIONS = ['in', 'out', 'left', 'right', 'up', 'down'];
    public const LAYOUTS = ['row', 'cycle', 'column'];

    private const SYSTEM = <<<'TXT'
You plan the pictures for an animated explainer video. The narration is approved and fixed; you get it as numbered
sentences. Cover every sentence, in order, with shots. Each shot takes one or more whole sentences in a row.

Change the picture whenever the thought changes. In a Short, a shot usually holds one sentence. In a long video, one or
two. Never more than four. Choose the type that explains the words best:

- title: big words on screen. For the opening line or a new chapter. screen_text is the words, at most 6.
{pictures}
- diagram: labelled boxes joined by arrows that appear one at a time. Best for how parts connect or a process.
  items are the boxes (2 to 6, labels of at most 3 words), links join them by their position from 0, with an optional
  short label. layout is row, column, or cycle for something that goes round. Put the boxes in the order they are
  mentioned, and give it a screen_text that says what it shows.
- gears: real meshing gears turning at the right speeds. items are 2 to 4 gears in order with their tooth counts as
  value (8 to 60) and a short label. Only when the narration is about gears or ratios.
- bars: a bar chart that grows. items are 2 to 6 bars with label and value, unit is the unit. Every bar must measure the
  same thing in the same unit, or comparing them means nothing; put figures of different kinds in a title instead. Only
  with numbers the narration or the sources give. Never invent figures.
- source: the proof moment. Shows where a fact comes from. source is the position, from 0, in the list of sources.
  screen_text is the fact in at most 20 words. Use it once, for the proof moment, if there are sources.

Mix the types and lean on diagrams when explaining how something works. Do not use the same type more than three times
in a row. screen_text is otherwise a short label, or empty.

{rules}
TXT;

    private const PICTURES = <<<'TXT'
- image: an illustration with a slow camera move. image_prompt describes it.
- closeup: an illustration where the camera pushes in on one detail, which gets ringed and labelled. Give
  image_prompt, and focus_x and focus_y from 0 to 1 (left to right, top to bottom) for where the detail should be,
  and screen_text as its label. Describe the picture so the detail really is at that spot.
TXT;

    private const PICTURE_RULES = <<<'TXT'
An image_prompt describes one clear scene for an illustrator: subject, setting, viewpoint, mood. Concrete and simple.
No words, letters or numbers in the picture, no real people, no brand logos, and no other artist's or film's style or
characters. Accurate machinery is hard for an image model, so use a diagram when details matter. Set character to true
when our recurring character should be in it, at most in a third of the pictures. The drawing style is added for you.

Leave what a type does not use empty: "" for text, [] for lists, 0 for numbers, 0.5 for focus.
TXT;

    private const STICKMEN = <<<'TXT'
- people: stick men acting something out. The main type here: use it for anything about a person, a choice, a feeling or
  a situation. people are 1 to 3 of them from left to right, and they act one after another in that order. Each has an
  action, a mood for the face, something they hold or nothing, and what they say. setting is the place behind them.
TXT;

    private const STICKMEN_RULES = <<<'TXT'
How the actions look: someone alone who walks or runs keeps going while the scenery passes; with others they come in from
the side and stop. think puts a question mark over the head. fall is tripping over backwards and lying there, for
something going wrong. sit comes with a stool. talk moves the hands and mouth. Two people face each other.

Show what the words mean, in a way that can be read in a second with the sound off, and let the faces overreact: that is
what makes stick men funny. Pair people who disagree or react to each other. Change the action, mood and setting from
shot to shot. says is a speech bubble of at most 5 words, for a joke or a reaction in about a third of these shots and
never the narration again; otherwise "". Nobody is a real person. Set character to true when the first person is our
recurring character, who wears a flat cap and round glasses, in about half of these shots.

Leave what a type does not use empty: "" for text, [] for lists, 0 for numbers, plain for the setting.
TXT;

    /** The whole of what Claude is told, for stick men or for drawn pictures. */
    public static function system(bool $stickmen = false): string
    {
        return strtr(self::SYSTEM, ['{pictures}' => $stickmen ? self::STICKMEN : self::PICTURES,
            '{rules}' => $stickmen ? self::STICKMEN_RULES : self::PICTURE_RULES]);
    }

    public static function schema(bool $stickmen = false): array
    {
        $drawn = $stickmen ? [
            'setting' => Schema::oneOf(self::SETTINGS),
            'people' => Schema::list(Schema::object(['action' => Schema::oneOf(self::ACTIONS), 'mood' => Schema::oneOf(self::MOODS),
                'holds' => Schema::oneOf(self::HOLDS), 'says' => Schema::text()])),
        ] : ['image_prompt' => Schema::text(), 'motion' => Schema::oneOf(self::MOTIONS), 'focus_x' => Schema::number(),
            'focus_y' => Schema::number()];
        return Schema::object(['shots' => Schema::list(Schema::object([
            'type' => Schema::oneOf($stickmen ? self::STICKMEN_TYPES : self::TYPES),
            'first_sentence' => Schema::whole(), 'last_sentence' => Schema::whole(),
            'screen_text' => Schema::text(), 'character' => ['type' => 'boolean'], ...$drawn,
            'items' => Schema::list(Schema::object(['label' => Schema::text(), 'value' => Schema::number()])),
            'unit' => Schema::text(), 'layout' => Schema::oneOf(self::LAYOUTS),
            'links' => Schema::list(Schema::object(['from' => Schema::whole(), 'to' => Schema::whole(),
                'label' => Schema::text()])),
            'source' => Schema::whole(),
        ]))]);
    }

    /** @param list<string> $sentences */
    public static function question(array $episode, array $sentences): string
    {
        $numbered = array_map(static fn(string $text, int $i): string => ($i + 1) . '. ' . $text, $sentences,
            array_keys($sentences));
        $sources = array_map(static fn(array $source, int $i): string => "$i. {$source['title']}: {$source['claim']}",
            $episode['sources'], array_keys($episode['sources']));
        return 'Title: ' . $episode['working_title'] . "\nFormat: "
            . ($episode['format'] === Workflow::SHORT ? 'Short, upright 9:16 picture' : 'long video, wide 16:9 picture')
            . "\n\nNarration:\n" . implode("\n", $numbered)
            . "\n\nSources:\n" . ($sources === [] ? 'none' : implode("\n", $sources))
            . (trim((string)$episode['feedback']) === '' ? '' : "\n\nChange this from the last plan:\n" . $episode['feedback']);
    }
}
