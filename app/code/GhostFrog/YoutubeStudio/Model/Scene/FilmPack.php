<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Scene;

use GhostFrog\YoutubeStudio\Model\Workflow;
use GhostFrog\YoutubeStudio\Model\Writing\Plain;
use GhostFrog\YoutubeStudio\Model\Writing\Schema;

/** Everything an AI needs to make the one 3D scene of an episode, as files for a zip. Pure. */
final class FilmPack
{
    private const TASK = <<<'TXT'
WHAT TO DO

Make one 3D scene that plays a whole video. You write it as JSON, and our own Three.js player draws it. Do not write any Three.js code: the player only reads the JSON.

In this folder:
- instructions.txt: this file.
- scenes.txt: the video scene by scene, with the picture that goes with each.
- script.txt: the whole script.
- pictures: one for each scene, for how it looks. Look at every one of them before you start.
- layout.json: a JSON Schema of the JSON to give back.
%s
WHERE TO PUT IT

If you can save files on this Mac, as Claude Code can, save the JSON in the Magento project folder (ghostfrog-m2-ebay, the one with bin/magento in it) as:

%s

Replace the file if there is one. It then appears on the episode's 3D Scene tab when the page is refreshed. The page also says there if something is wrong with it.

If you cannot save files there, give back the JSON and nothing else. It is pasted into the box on the same tab.
TXT;

    private const NOW = "- scene.json: the 3D scene as it is now. If you are asked for a change, change only that and keep the rest exactly, numbers included. Give back the whole of it.\n";

    private const PARTS = <<<'TXT'
WHAT THE JSON HOLDS

From the pictures work out the places, the light, who is who, how they look and what they hold. A "shot" in the JSON is one of the scenes in scenes.txt.

sets: every place in the film, once, with a short name. Work out one layout that all the pictures of that place agree with, so that it is the same room every time. A place
seen from outside and from inside is two sets. Up to about 20 things to a set are enough.

people: everybody seen, once, with their looks taken from the pictures. The same names as in scenes.txt.

shots: one for every scene, in order, with the id it has in scenes.txt.
- set is the name of its place.
- people are those in this shot, by name, with their keys. Times start at 0 in each shot, and the last key is no later than its length. In camera keys, who and follow count
  the people of this shot, from 0.
- camera: to cut to another angle inside a scene, give a key with cut true at that second, then more keys from there for how it moves. The first angle is close to the picture.
- movement: what happens from start to finish, in two to five sentences, for the people who film it for real: what the people and things do, in order, and what the camera
  does. Add what a mannequin cannot show, such as what hands do, a look, rain. Never mention mannequins. Nobody moves their lips.

The voice is laid over later, so nobody needs to talk. Colours are like "#1f2a3c".

Every field in this example is needed. Copy its layout:

TXT;

    /**
     * @param string $craft The maker's instructions, in plain words.
     * @param list<array{id: string, seconds: float, said: string, picture: string, happens: string}> $shots
     * @param array<string, string> $pictures Shot ID => the name of its picture in the zip.
     * @param array $film The film there is; empty before it is made.
     * @param string $place Where the finished scene is picked up, from the project folder.
     * @return array<string, string> File name => what is in it.
     */
    public static function files(array $episode, string $craft, array $shots, array $pictures, array $film, string $place): array
    {
        $made = ($film['shots'] ?? []) !== [];
        $look = trim((string)($episode['style_words'] ?? ''));
        return [
            'instructions.txt' => sprintf(self::TASK, $made ? self::NOW : '', $place) . "\n\n\nHOW IT SHOULD BE\n\n" . trim($craft) . ($look === '' ? '' : "\n\nThe look of this video: " . $look)
                . "\n\n\nWHAT THE PLAYER CAN DO\n\n" . Prompt::WORLD . "\n\n\n" . self::PARTS . "\n" . self::json(self::example()) . "\n",
            'scenes.txt' => self::scenes($episode, $shots, $pictures),
            'script.txt' => $episode['working_title'] . "\n\n" . Plain::text($episode['script']) . "\n",
            'layout.json' => self::json(self::schema()) . "\n",
        ] + ($made ? ['scene.json' => self::json($film) . "\n"] : []);
    }

    private static function scenes(array $episode, array $shots, array $pictures): string
    {
        $shows = array_column($episode['shot_list'], 'shows', 'id');
        $text = 'Title: ' . $episode['working_title'] . "\nPicture: " . ($episode['format'] === Workflow::SHORT ? 'upright, 9:16' : 'wide, 16:9')
            . "\nScenes: " . count($shots) . "\nLength: about " . (int)round(array_sum(array_column($shots, 'seconds'))) . " seconds\n";
        if ($episode['cast_list'] !== []) {
            $text .= "\nPeople:\n" . implode("\n", array_map(static fn(array $person): string => "- {$person['name']}: " . ($person['look'] ?: 'heard, not seen'), $episode['cast_list'])) . "\n";
        }
        foreach ($shots as $n => $shot) {
            $text .= "\n\nSCENE " . ($n + 1) . "\nid: {$shot['id']}\nlength: {$shot['seconds']} seconds\npicture: " . ($pictures[$shot['id']] ?? 'none yet, so go by the words')
                . "\nwho is seen: " . (implode(', ', $shows[$shot['id']] ?? []) ?: 'see the picture') . "\nsaid over it: " . ($shot['said'] === '' ? 'nothing' : '"' . $shot['said'] . '"')
                . ($shot['happens'] === '' ? '' : "\nwhat happens: " . $shot['happens']) . "\nwhat the picture shows: {$shot['picture']}\n";
        }
        return $text;
    }

    public static function schema(): array
    {
        $parts = Prompt::schema()['properties']['scene']['properties'];
        $person = $parts['people']['items']['properties'];
        return Schema::object([
            'sets' => Schema::list(Schema::object(['name' => Schema::text()] + array_intersect_key($parts, array_flip(['place', 'light', 'rain', 'room', 'things'])))),
            'people' => Schema::list(Schema::object(array_diff_key($person, ['keys' => 1]))),
            'shots' => Schema::list(Schema::object(['id' => Schema::text(), 'set' => Schema::text(),
                'people' => Schema::list(Schema::object(['name' => Schema::text(), 'keys' => $person['keys']])),
                'camera' => $parts['camera'], 'movement' => Schema::text()])),
        ]);
    }

    /** One short shot, whole. */
    public static function example(): array
    {
        $look = ['look' => 'body', 'who' => 0, 'lookX' => 0, 'lookY' => 1.1, 'lookZ' => 0];
        return [
            'sets' => [['name' => 'Kitchen', 'place' => 'room', 'light' => 'evening', 'rain' => false, 'room' => ['width' => 5, 'depth' => 6, 'height' => 2.6, 'wall' => '#8a8578'],
                'things' => [['kind' => 'table', 'x' => 1, 'y' => 0, 'z' => -1, 'turn' => 0, 'width' => 1.3, 'height' => 0.75, 'depth' => 0.75, 'colour' => '#6b4a2f', 'glow' => false]]]],
            'people' => [['name' => 'Anna', 'height' => 1.68, 'top' => '#7a2f2f', 'trousers' => '#2b2f38', 'hair' => '#3a2618', 'skin' => '#d9a985', 'hairstyle' => 'tied']],
            'shots' => [['id' => 's01', 'set' => 'Kitchen',
                'people' => [['name' => 'Anna', 'keys' => [['t' => 0, 'x' => -2, 'z' => 1.5, 'action' => 'carry', 'facing' => 'ahead'], ['t' => 2.5, 'x' => 0.6, 'z' => -0.3, 'action' => 'stand', 'facing' => 'ahead']]]],
                'camera' => ['keys' => [['t' => 0, 'x' => 1.5, 'y' => 1.4, 'z' => 2.6, 'lens' => 35] + $look + ['follow' => -1, 'cut' => false],
                    ['t' => 2.5, 'x' => 1.8, 'y' => 1.3, 'z' => 1.6, 'lens' => 35] + $look + ['follow' => -1, 'cut' => false],
                    ['t' => 2.6, 'x' => -0.8, 'y' => 1.5, 'z' => -1.6, 'lens' => 50] + ['look' => 'face'] + $look + ['follow' => -1, 'cut' => true]]],
                'movement' => 'Anna comes in from the door with a parcel in both hands, crosses the kitchen and stops at the table. The camera drifts in with her, then cuts to her face as she looks down at it.']],
        ];
    }

    private static function json(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
