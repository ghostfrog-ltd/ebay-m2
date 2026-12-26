<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Scene\Film;
use GhostFrog\YoutubeStudio\Model\Scene\FilmJson;
use GhostFrog\YoutubeStudio\Model\Scene\FilmPack;
use GhostFrog\YoutubeStudio\Model\Scene\Films;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class FilmTest extends TestCase
{
    private const SHOTS = [['id' => 's01', 'seconds' => 3.0], ['id' => 's02', 'seconds' => 2.0]];

    private static function film(): array
    {
        $shot = static fn(string $id, string $set): array => ['id' => $id, 'set' => $set, 'movement' => "In $id he waits.",
            'people' => [['name' => 'Keith', 'keys' => [['t' => 0, 'x' => 1, 'action' => 'sit']]]], 'camera' => ['keys' => [['t' => 0, 'z' => 3], ['t' => 9, 'z' => 2]]]];
        return Film::merge([], ['sets' => [['name' => 'Pub', 'place' => 'room', 'light' => 'night', 'things' => [['kind' => 'table']]], ['name' => 'Street', 'place' => 'street', 'rain' => true]],
            'people' => [['name' => 'Keith', 'top' => '#112233']], 'shots' => [$shot('s01', 'Pub'), $shot('s02', 'street')]]);
    }

    public function testItPlaysEveryShotInItsPlaceWithTheSamePeople(): void
    {
        $scenes = Film::scenes(self::film(), self::SHOTS, false);
        self::assertSame(['s01', 's02'], array_column($scenes, 'id'));
        self::assertSame(['room', 'street'], array_column(array_column($scenes, 'scene'), 'place'));
        self::assertSame([3.0, 2.0], array_column(array_column($scenes, 'scene'), 'seconds'));
        self::assertSame(['#112233', '#112233'], array_map(static fn(array $scene): string => $scene['scene']['people'][0]['top'], $scenes));
        self::assertSame(2.0, end($scenes[1]['scene']['camera']['keys'])['t']);
    }

    public function testAChangeLeavesTheRestAlone(): void
    {
        $film = self::film();
        $changed = Film::merge($film, ['shots' => [['id' => 'S02', 'set' => 'Pub', 'people' => [], 'camera' => ['keys' => [['t' => 0]]], 'movement' => 'Rain.']], 'sets' => [], 'people' => []]);
        self::assertSame([$film['sets'], $film['people'], $film['shots'][0]], [$changed['sets'], $changed['people'], $changed['shots'][0]]);
        self::assertSame('room', Film::scenes($changed, self::SHOTS, false)[1]['scene']['place']);
        self::assertSame('In s01 he waits.', Film::movements($changed)['s01']);
        self::assertSame('Rain.', Film::movements($changed)['s02']);
    }

    public function testShotsClaudeLeftOutAreSkippedNotBroken(): void
    {
        self::assertCount(2, Film::scenes(self::film(), [...self::SHOTS, ['id' => 's03', 'seconds' => 2.0]], false));
        self::assertSame([], Film::scenes([], self::SHOTS, false));
    }

    public function testTheStoryboardIsEveryPictureWithWhatIsSaidOverIt(): void
    {
        $shot = static fn(string $id, string $said, bool $joined = false, ?string $same = null): array => ['id' => $id, 'type' => 'image', 'narration' => $said,
            'seconds' => 0, 'joined' => $joined, 'same_as' => $same, 'image_prompt' => "Picture $id"];
        $shots = Films::shots(['shot_list' => [$shot('s01', 'Sign first.'), $shot('s02', 'It is light.', true), $shot('s03', 'Why?', false, 's01')]]);
        self::assertSame(['s01', 's03'], array_column($shots, 'id'));
        self::assertSame('Sign first. It is light.', $shots[0]['said']);
    }

    public function testTheZipSaysEverythingAndItsExampleWorks(): void
    {
        $episode = ['working_title' => 'The courier', 'script' => '<p>Keith: Hello.</p>', 'format' => 'short', 'style_words' => 'Grainy.', 'cast_list' => [['name' => 'Keith', 'look' => 'a man']],
            'shot_list' => [['id' => 's03', 'shows' => ['Keith']]]];
        $shots = [['id' => 's03', 'seconds' => 3.0, 'said' => 'Hello.', 'picture' => 'Keith mid-step', 'happens' => 'He walks in.']];
        $files = FilmPack::files($episode, 'Make it move.', $shots, ['s03' => '01.png'], [], 'pub/media/x/scene.json');
        self::assertSame(['instructions.txt', 'scenes.txt', 'script.txt', 'layout.json'], array_keys($files));
        foreach (['Make it move.', 'Grainy.', 'pub/media/x/scene.json', 'metres'] as $part) {
            self::assertStringContainsString($part, $files['instructions.txt']);
        }
        self::assertStringNotContainsString('as it is now', $files['instructions.txt']);
        self::assertStringContainsString("SCENE 1\nid: s03\nlength: 3 seconds\npicture: 01.png\nwho is seen: Keith\nsaid over it: \"Hello.\"", $files['scenes.txt']);
        self::assertArrayHasKey('scene.json', FilmPack::files($episode, '', $shots, [], self::film(), 'x'));
        $film = FilmJson::read(json_encode(FilmPack::example()), [], [['id' => 's01', 'seconds' => 4.0]]);
        self::assertCount(1, Film::scenes($film, [['id' => 's01', 'seconds' => 4.0]], false));
        // Nothing the layout asks for is missing from the example.
        $schema = FilmPack::schema()['properties'];
        foreach (['sets', 'people', 'shots'] as $part) {
            self::assertEqualsCanonicalizing($schema[$part]['items']['required'], array_keys(FilmPack::example()[$part][0]));
        }
        self::assertEqualsCanonicalizing($schema['shots']['items']['properties']['camera']['properties']['keys']['items']['required'], array_keys(FilmPack::example()['shots'][0]['camera']['keys'][2]));
    }

    public function testWhatComesBackIsCheckedAndAChangeIsLaidOverWhatThereWas(): void
    {
        $answer = FilmPack::example();
        $shots = [['id' => 's01', 'seconds' => 4.0], ['id' => 's02', 'seconds' => 2.0]];
        $second = ['id' => 'S02'] + $answer['shots'][0];
        $film = FilmJson::read("Here:\n```json\n" . json_encode(['shots' => [$answer['shots'][0], $second]] + $answer) . "\n```", ['sets' => [['name' => 'Old']]], $shots);
        self::assertSame(['Kitchen'], array_column($film['sets'], 'name'));
        $changed = FilmJson::read(json_encode(['shots' => [['movement' => 'New.'] + $second]]), $film, $shots);
        self::assertSame([$film['shots'][0], 'New.'], [$changed['shots'][0], $changed['shots'][1]['movement']]);
        $bad = $answer;
        $bad['shots'][0]['set'] = 'Pub';
        $bad['shots'][0]['people'][0]['keys'][0]['action'] = 'dance';
        $bad['shots'][0]['people'][] = ['name' => 'Bob', 'keys' => []];
        try {
            FilmJson::read(json_encode($bad), [], $shots);
            self::fail('It would not play.');
        } catch (InvalidArgumentException $error) {
            foreach (['missing from shots: s02', 'in "Pub", which is not', 'action is "dance", and can only be stand', '"Bob", who is not in people', 'where Bob is'] as $part) {
                self::assertStringContainsString($part, $error->getMessage());
            }
        }
    }
}
