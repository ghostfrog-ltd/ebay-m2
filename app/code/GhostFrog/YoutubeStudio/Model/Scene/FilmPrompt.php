<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Scene;

use GhostFrog\YoutubeStudio\Model\Writing\Schema;

/** What Claude is asked for the one 3D scene of an episode, made from its storyboard. Pure. */
final class FilmPrompt
{
    private const FILM = <<<'TXT'
You turn the storyboard of a short film into one 3D scene that plays it from start to finish. You are shown the storyboard: a picture for each shot, in
order, with what is said over it and how long it lasts. The voice is laid over later, so nobody needs to talk.

Look at the pictures. They have been approved, and the 3D has to match them: who is where in the frame, how big, which way they face, what they hold, where
the lamps, doors and furniture are, from what height and how close. The first moment of each shot is its picture, as near as mannequins can be. Then it moves.

sets: every place in the film, once, with a short name. Work out one layout that all the pictures of that place agree with, so that each shot is the
same room from another angle. A place seen from outside and from inside is two sets.
people: everybody seen, once, with their looks taken from the pictures. The same names as in the storyboard.
shots: one for every shot in the storyboard, in order, with its id.
- set is the name of its place.
- people are those in this shot, by name, with their keys. Times start at 0 in each shot, and the last key is no later than its length. In camera keys, who
  and follow count the people of this shot, from 0.
- camera: glides, or is still. A cut is the start of the next shot, so do not use cut. Most shots have one simple move or none. Cut on movement where you can: end a shot
  as something starts and begin the next with it going on.
- movement: what happens after the picture, in one or two sentences, for the people who film it for real: what the people and things in the picture do, in order, and what the
  camera does. Add small true things a mannequin cannot show, such as a breath, a blink, a cloth going round a table, rain. Never mention mannequins. Nobody
  new comes in and nobody moves their lips.
A shot that shows an earlier picture again has the same camera to begin with, and something else happening.

You make it in steps. First only the sets and people, from all the pictures, with shots empty. Then the shots, a few at a time, with sets and people empty unless
one of them has to change. Think about the layout once and keep to it; do not work out what you were not asked for. Up to about 20 things to a set are enough.

When the film is there already, the director is watching it and says what to change. Give back only the sets, people and shots that change, each one whole; leave the
rest out, and they stay as they are. Change only what was asked. "The bit where..." is found by what is said or seen there. If a set changes, check
the shots in it still work.

note: one or two short, plain sentences to the director on what you made or changed. If something cannot be done with this, say so and what you did instead.
TXT;

    public static function system(): string
    {
        return Prompt::WORLD . "\n\n" . self::FILM;
    }

    public static function schema(): array
    {
        $parts = Prompt::schema()['properties']['scene']['properties'];
        $person = $parts['people']['items']['properties'];
        $looks = array_diff_key($person, ['keys' => 1]);
        $set = array_intersect_key($parts, array_flip(['place', 'light', 'rain', 'room', 'things']));
        return Schema::object([
            'note' => Schema::text(),
            'sets' => Schema::list(Schema::object(['name' => Schema::text()] + $set)),
            'people' => Schema::list(Schema::object($looks)),
            'shots' => Schema::list(Schema::object(['id' => Schema::text(), 'set' => Schema::text(),
                'people' => Schema::list(Schema::object(['name' => Schema::text(), 'keys' => $person['keys']])),
                'camera' => $parts['camera'], 'movement' => Schema::text()])),
        ]);
    }

    /** @param array{id: string, seconds: float, said: string, picture: string, same_as: ?string} $shot */
    public static function label(array $shot): string
    {
        return strtoupper($shot['id']) . ', ' . $shot['seconds'] . ' seconds. ' . ($shot['said'] === '' ? 'Nothing is said.' : 'Said over it: "' . $shot['said'] . '"')
            . ' It shows: ' . $shot['picture'];
    }

    /**
     * A change to the film.
     *
     * @param list<array> $shots As for label().
     * @param list<array{who: string, text: string}> $talk Ending with what is asked now.
     */
    public static function question(array $film, array $shots, array $talk, bool $wide): string
    {
        $lines = [self::shape($wide)];
        $lines[] = "The shots:\n" . implode("\n", array_map(self::label(...), $shots));
        $lines[] = "The film now:\n" . json_encode($film, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $ask = array_pop($talk)['text'] ?? '';
        if ($talk !== []) {
            $lines[] = "Said so far:\n" . implode("\n", array_map(static fn(array $line): string =>
                ($line['who'] === 'claude' ? 'You: ' : 'Director: ') . $line['text'], array_slice($talk, -8)));
        }
        $lines[] = "The director now says:\n" . $ask;
        return implode("\n\n", $lines);
    }

    private static function shape(bool $wide): string
    {
        return 'Picture: ' . ($wide ? 'wide, 16:9' : 'upright, 9:16');
    }

    /** The first step, with the whole storyboard shown. */
    public static function places(array $shots, bool $wide): string
    {
        return self::shape($wide) . "\n\nThat is the whole storyboard, " . count($shots) . ' shots. Give the sets and the people now. Leave shots empty.';
    }

    /** The next steps, with the pictures of these shots shown. @param list<array> $shots Those to make now. */
    public static function block(array $film, array $shots, bool $wide): string
    {
        $lines = [self::shape($wide), "The film so far:\n" . json_encode($film, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'Now make these shots: ' . implode(', ', array_column($shots, 'id')) . '.'];
        foreach ($shots as $shot) {
            if ($shot['same_as'] !== null) {
                $lines[] = self::label($shot) . ' The same picture as ' . strtoupper((string)$shot['same_as']) . '.';
            }
        }
        return implode("\n\n", $lines);
    }

    /** Claude places the camera without seeing the result, so it is shown it, beside the pictures. */
    public static function check(array $film, array $shots, bool $wide): string
    {
        return self::shape($wide) . "\n\nThe film now:\n" . json_encode($film, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
            . "\n\nAbove is what your shots " . implode(', ', array_column($shots, 'id')) . ' really look like. In each group of three: the storyboard picture, your shot as it '
            . "starts, and your shot as it ends. Compare them one by one: is the same thing in the frame, at the same size, in the same part of it, seen from the same side? Work out from the "
            . "wrong ones where the camera really is, as it may be inside or behind something, too close, too low, or behind the person, and where the thing it should show really is.\n\n"
            . 'Give back every shot that does not match, whole and put right, and any set that needs something moved, added or taken away for that: a glass on a table is a '
            . 'small cylinder at the height of its top. Leave out the shots that match. In note, say in one sentence what you put right.';
    }
}
