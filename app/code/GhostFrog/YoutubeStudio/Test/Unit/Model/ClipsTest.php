<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Writing\ClipJson;
use GhostFrog\YoutubeStudio\Model\Writing\ClipList;
use GhostFrog\YoutubeStudio\Model\Writing\StoryShots;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ClipsTest extends TestCase
{
    private const SCENE = ['s01' => [['type' => 'upload', 'path' => 'x/own/s01.png', 'picked' => 1]]];

    /** One scene of about 8 seconds, over two people's lines. */
    private static function episode(array $list = []): array
    {
        $shot = ['image_prompt' => 'A lane', 'moves' => 'They run'] + StoryShots::blank();
        return ['working_title' => 'T', 'cast_list' => [['name' => 'Sarah', 'look' => 'red hands', 'voice' => '']], 'clip_list' => $list, 'shot_list' => [
            ['id' => 's01', 'narration' => 'one two three four five six seven eight nine ten', 'who' => 'Sarah', 'seconds' => 0] + $shot,
            ['id' => 's02', 'joined' => true, 'narration' => 'one two three four five six seven eight nine ten', 'who' => 'Keith', 'seconds' => 0] + $shot]];
    }

    private static function pasted(array ...$clips): string
    {
        return 'Here you are: ' . json_encode(['clips' => $clips]);
    }

    private static function plan(): array
    {
        return ClipJson::read(self::pasted(['scene' => 1, 'seconds' => 4, 'happens' => 'She runs', 'shows' => ['Sarah', 'Nobody']],
            ['scene' => 1, 'seconds' => 4, 'happens' => 'She stops', 'picture' => 'From behind']), self::episode(), self::SCENE);
    }

    public function testAListIsRead(): void
    {
        $list = self::plan();
        self::assertSame(['s01a', 's01b'], array_column($list['s01'], 'id'));
        self::assertSame(['Sarah'], $list['s01'][0]['shows']);
        self::assertStringContainsString('SCENE 1, 8 seconds, so at least 2 clips', ClipJson::scenes(self::episode(), self::SCENE));
    }

    public function testItSaysWhatIsWrongWithAList(): void
    {
        $clip = ['scene' => 1, 'seconds' => 4, 'happens' => 'She runs'];
        foreach ([['only add up to 4', [$clip]], ['needs a picture', [$clip, $clip]], ['no such scene', [['scene' => 2] + $clip]],
            ['from 1 to 5 seconds', [['seconds' => 9] + $clip]], ['does not say what happens', [['happens' => ''] + $clip]]] as [$says, $clips]) {
            try {
                ClipJson::read(self::pasted(...$clips), self::episode(), self::SCENE);
                self::fail("Nothing was said: $says");
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString($says, $error->getMessage());
            }
        }
    }

    public function testEachClipGoesThroughTheStages(): void
    {
        $left = static fn(array $made): array => array_map(static fn(string $stage): string => implode(' ', array_column(
            ClipList::left(ClipList::all(self::episode(self::plan()), self::SCENE + $made), $stage), 'id')), ClipList::STAGES);
        $start = ['type' => 'start', 'path' => 'x/clips/s01b-5-9-start.png', 'picked' => 0];
        $rough = ['type' => 'rough', 'path' => 'x/clips/s01b-6-77.mp4', 'picked' => 1];
        self::assertSame(['s01b', 's01a', ''], $left([]));
        self::assertSame(['', 's01a s01b', ''], $left(['s01b' => [$start]]));
        self::assertSame(['', 's01a', 's01b'], $left(['s01b' => [$start, $rough]]));
        self::assertSame(['', 's01a', ''], $left(['s01b' => [$start, $rough, ['type' => 'clip', 'path' => 'x/clips/s01b-7-77-full.mp4', 'picked' => 1]]]));
        self::assertSame(['', 's01a', ''], $left(['s01b' => [['type' => 'clip', 'path' => 'x/own/s01b.mp4', 'picked' => 1]]]));
        self::assertSame(77, ClipList::seed($rough['path']));
        self::assertSame(77, ClipList::seed('x/clips/s01b-7-77-full.mp4'));
    }

    public function testInOneGoEachClipDoesTheStagesItHasLeft(): void
    {
        $ahead = static fn(array $made): array => array_map(ClipList::ahead(...), array_column(ClipList::left(
            ClipList::all(self::episode(self::plan()), self::SCENE + $made), ClipList::WHOLE), null, 'id'));
        $rough = ['type' => 'rough', 'path' => 'x/clips/s01b-6-77.mp4', 'picked' => 1];
        self::assertSame(['s01a' => ['rough', 'full'], 's01b' => ['starts', 'rough', 'full']], $ahead([]));
        self::assertSame(['s01a' => ['rough', 'full'], 's01b' => ['full']], $ahead(['s01b' => [$rough]]));
        self::assertSame(['s01a' => ['rough', 'full']], $ahead(['s01b' => [['type' => 'clip', 'path' => 'x/own/s01b.mp4', 'picked' => 1]]]));
    }

    public function testASceneMovesOnceAllItsClipsAreMade(): void
    {
        $clip = static fn(string $id): array => [['type' => 'rough', 'path' => "x/clips/$id-6-77.mp4", 'picked' => 1]];
        $finished = static fn(array $made): array => ClipList::finished(ClipList::all(self::episode(self::plan()), self::SCENE + $made), 's01');
        self::assertSame([], $finished(['s01a' => $clip('s01a')]));
        self::assertSame(['x/clips/s01a-6-77.mp4', 'x/clips/s01b-6-77.mp4'], array_column($finished(['s01a' => $clip('s01a'), 's01b' => $clip('s01b')]), 'file'));
    }

    public function testItNoticesThatAScenesPictureWasSwapped(): void
    {
        $outdated = static fn(int $picture, string $of): array => array_map(ClipList::outdated(...), ClipList::all(self::episode(self::plan()), [
            's01' => [['asset_id' => $picture] + self::SCENE['s01'][0]], $of => [['asset_id' => 5, 'type' => 'clip', 'path' => 'x/own/a.mp4', 'picked' => 1]]]));
        self::assertSame([false, false], $outdated(4, 's01a'));
        self::assertSame([true, false], $outdated(6, 's01a'));
        // The second has a picture of its own.
        self::assertSame([false, false], $outdated(6, 's01b'));
    }

    public function testASceneWithYourOwnVideoNeedsNoClips(): void
    {
        $own = ['s01' => [['type' => 'upload', 'path' => 'x/own/s01.mp4', 'picked' => 1]]];
        self::assertSame([], ClipList::all(self::episode(self::plan()), $own));
        self::assertStringNotContainsString('SCENE', ClipJson::scenes(self::episode(), $own));
    }

    public function testANewListKeepsWhatIsTheSame(): void
    {
        $old = $new = self::plan();
        self::assertSame([[], []], ClipList::changed($old, $new));
        self::assertSame([[], []], ClipList::changed(json_decode(json_encode($old), true), $new));
        $new['s01'][0]['happens'] = 'She walks';
        $new['s01'][1]['picture'] = 'From above';
        self::assertSame([['s01b'], ['s01a']], ClipList::changed($old, $new));
        self::assertSame([['s01a', 's01b'], []], ClipList::changed($old, []));
    }
}
