<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Writing\SceneList;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SceneListTest extends TestCase
{
    private static function shots(): array
    {
        $shot = static fn(string $id, bool $joined = false, ?string $same = null): array => ['id' => $id, 'type' => 'image', 'joined' => $joined, 'same_as' => $same, 'narration' => $id];
        return [$shot('s01'), $shot('s02', true), $shot('s03'), $shot('s04', false, 's01'), $shot('s05', false, 's01')];
    }

    public function testANewSceneGoesAfterTheWholeOfTheOneBefore(): void
    {
        [$shots, $id] = SceneList::add(self::shots(), 's01');
        self::assertSame('s06', $id);
        self::assertSame(['s01', 's02', 's06', 's03', 's04', 's05'], array_column($shots, 'id'));
        self::assertSame(['image', '', true], [$shots[2]['type'], $shots[2]['narration'], $shots[2]['added']]);
    }

    public function testADeletedSceneTakesItsWordsAndLeavesItsPictureToWhoeverUsesIt(): void
    {
        [$shots, $heir] = SceneList::remove(self::shots(), 's01');
        self::assertSame(['s03', 's04', 's05'], array_column($shots, 'id'));
        self::assertSame('s04', $heir);
        self::assertSame([null, null, 's04'], array_column($shots, 'same_as'));
        self::assertNull(SceneList::remove(self::shots(), 's03')[1]);
    }

    public function testEverySceneCanGoAndANewOneCanBeAdded(): void
    {
        self::assertSame([[], null], SceneList::remove([self::shots()[0]], 's01'));
        [$shots, $id] = SceneList::add([], 's00');
        self::assertSame(['s01', 's01', 'image', '', ''], [$id, $shots[0]['id'], $shots[0]['type'], $shots[0]['narration'], $shots[0]['image_prompt']]);
    }

    public function testWhatIsSaidInANewScene(): void
    {
        $cast = [['name' => 'Keith', 'voice' => 'bm_lewis']];
        $shot = SceneList::say(['id' => 's06', 'seconds' => 4], 'I went home.', 9, $cast, 'bm_george');
        self::assertSame(['I went home.', 'Keith', 'bm_lewis', 1006, 0], [$shot['narration'], $shot['who'], $shot['voice'], $shot['take'], $shot['seconds']]);
        $quiet = SceneList::say($shot, ' ', 99, $cast, 'bm_george');
        self::assertSame(['', null, 20.0], [$quiet['narration'], $quiet['take'], $quiet['seconds']]);
    }

    public function testScenesMoveWithWhatIsJoinedToThem(): void
    {
        self::assertSame(['s04', 's01', 's02', 's05', 's03'], array_column(SceneList::order(self::shots(), ['s04', 's01', 's05', 's03']), 'id'));
        foreach ([['s01', 's03'], ['s01', 's03', 's04', 's04'], ['s01', 's03', 's04', 's09']] as $wrong) {
            try {
                SceneList::order(self::shots(), $wrong);
                self::fail('A scene could be lost.');
            } catch (InvalidArgumentException) {
                self::assertCount(5, self::shots());
            }
        }
    }
}
