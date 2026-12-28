<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Rendering\Transitions;
use GhostFrog\YoutubeStudio\Model\Writing\SceneList;
use PHPUnit\Framework\TestCase;

class TransitionsTest extends TestCase
{
    private const SHOTS = [['id' => 's01', 'transition' => 'blur'], ['id' => 's02'], ['id' => 's03', 'joined' => true, 'transition' => 'whip'], ['id' => 's04', 'transition' => 'glitch']];

    public function testOnlyThoseBetweenScenesAreUsed(): void
    {
        self::assertSame(['s04' => 'glitch'], Transitions::used(self::SHOTS));
        self::assertSame([], Transitions::used([]));
    }

    public function testChoosing(): void
    {
        $shots = Transitions::choose(self::SHOTS, ['s02' => 'zoom', 's04' => 'spin', 's09' => 'blur', 's01' => ['blur']]);
        self::assertSame(['blur', 'zoom', 'whip', 'cut'], array_map(Transitions::of(...), $shots));
        // Left as it was, nothing is written.
        self::assertSame(self::SHOTS, Transitions::choose(self::SHOTS, ['s02' => 'cut', 's04' => 'glitch']));
    }

    public function testItMovesWithItsScene(): void
    {
        self::assertSame(['s01' => 'blur'], Transitions::used(SceneList::order(self::SHOTS, ['s04', 's01', 's02'])));
    }

    public function testANewSceneStartsWithACut(): void
    {
        [$shots, $id] = SceneList::add(self::SHOTS, 's01');
        self::assertArrayNotHasKey($id, Transitions::used($shots));
    }

    public function testWhetherThePictureHasThem(): void
    {
        self::assertTrue(Transitions::current(['shot_list' => self::SHOTS], ['transitions' => ['s04' => 'glitch']]));
        self::assertFalse(Transitions::current(['shot_list' => self::SHOTS], []));
        self::assertTrue(Transitions::current(['shot_list' => []], []));
    }
}
