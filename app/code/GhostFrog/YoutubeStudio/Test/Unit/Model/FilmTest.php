<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Scene\Film;
use GhostFrog\YoutubeStudio\Model\Scene\FilmPrompt;
use GhostFrog\YoutubeStudio\Model\Scene\Films;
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
        self::assertStringContainsString('The same picture as S01', FilmPrompt::block(self::film(), $shots, false));
        self::assertStringContainsString('2 shots', FilmPrompt::places($shots, false));
        self::assertStringEndsWith('Lower', FilmPrompt::question(self::film(), $shots, [['who' => 'you', 'text' => 'Lower']], false));
    }
}
