<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Scene;

use GhostFrog\YoutubeStudio\Model\Writing\Schema;

/** What Claude is asked for the one 3D scene of an episode, made from its storyboard. Pure. */
final class FilmPrompt
{
    /** What a film must be, after the 3D scene's prompt, which is a setting. */
    private const FILM = <<<'TXT'
You are given the script in scenes, in order, each with its reference picture, what happens in it, what is said over it and how long it lasts. In what you give back, a "shot" is one of
these scenes. The voice is laid over later, so nobody needs to talk. From the pictures work out the places, the light, who is who, how they look and what they hold.

sets: every place in the film, once, with a short name. Work out one layout that all the pictures of that place agree with, so that it is the
same room every time. A place seen from outside and from inside is two sets.
people: everybody seen, once, with their looks taken from the pictures. The same names as in the script.
shots: one for every scene of the script, in order, with its id.
- set is the name of its place.
- people are those in this shot, by name, with their keys. Times start at 0 in each shot, and the last key is no later than its length. In camera keys, who
  and follow count the people of this shot, from 0.
- camera: to cut to another angle inside a scene, give a key with cut true at that second, then more keys from there for how it moves. The first angle is close to the reference
  picture.
- movement: what happens from start to finish, in two to five sentences, for the people who film it for real: what the people and things in the picture do, in order, and what the
  camera does, if anything. Add what a mannequin cannot show, such as what hands do, a look, rain. Never mention mannequins. Nobody moves their lips.

You make it in steps. First only the sets and people, from all the pictures, with shots empty. Then the shots, a few at a time, with sets and people empty unless
one of them has to change. Think about the layout once and keep to it; do not work out what you were not asked for. Up to about 20 things to a set are enough.

When the film is there already, the director is watching it and says what to change. Give back only the sets, people and shots that change, each one whole; leave the
rest out, and they stay as they are. Change only what was asked. "The bit where..." is found by what is said or seen there. If a set changes, check
the shots in it still work.

note: one or two short, plain sentences to the director on what you made or changed. If something cannot be done with this, say so and what you did instead.
TXT;

    /** @param string $craft The 3D scene's prompt: this video's, or the usual one. */
    public static function system(string $craft): string
    {
        return trim($craft) . "\n\n" . Prompt::WORLD . "\n\n" . self::FILM;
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
            . ' The picture: ' . $shot['picture'] . (($shot['happens'] ?? '') === '' ? '' : ' What happens: ' . $shot['happens']);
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
            . "starts, and the same shot a bit later. Compare them one by one: is it the same place and people, and does the first angle look like the picture? Work out from the "
            . "wrong ones where the camera really is, as it may be inside or behind something, too close, too low, or behind the person, and where the thing it should show really is. The last picture need not match the reference, but people must be whole, facing the way they should, and not hidden.\n\n"
            . 'Give back every shot that does not match, whole and put right, and any set that needs something moved, added or taken away for that: a glass on a table is a '
            . 'small cylinder at the height of its top. Leave out the shots that match. In note, say in one sentence what you put right.';
    }
}
