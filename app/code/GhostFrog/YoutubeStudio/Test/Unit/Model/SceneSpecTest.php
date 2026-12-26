<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Scene\Spec;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SceneSpecTest extends TestCase
{
    private const JS = __DIR__ . '/../../../view/adminhtml/web/js/scene/';

    public function testANewSceneIsAlreadyClean(): void
    {
        self::assertSame(Spec::start(), Spec::clean(json_decode(json_encode(Spec::start()), true)));
    }

    public function testMomentsAreSortedStartAtZeroAndStayInsideTheScene(): void
    {
        $scene = Spec::start();
        $scene['seconds'] = 4;
        $scene['people'][0]['keys'] = [['t' => 9, 'x' => 99], ['t' => 1, 'x' => 1], ['t' => 1, 'x' => 2], 'junk'];
        $keys = Spec::clean($scene)['people'][0]['keys'];
        self::assertSame([0.0, 4.0], array_column($keys, 't'));
        self::assertSame([2.0, 15.0], array_column($keys, 'x'));
    }

    public function testUnknownValuesFallBack(): void
    {
        $scene = Spec::start();
        $scene['people'][0]['keys'][0]['action'] = 'fly';
        $scene['people'][0]['colour'] = 'red;}';
        $scene['room']['furniture'] = [['kind' => 'dragon', 'x' => 'here']];
        $clean = Spec::clean($scene);
        self::assertSame('stand', $clean['people'][0]['keys'][0]['action']);
        self::assertSame('#3f6f9f', $clean['people'][0]['colour']);
        self::assertSame(['kind' => 'table', 'x' => 0.0, 'z' => 0.0, 'turn' => 0.0], $clean['room']['furniture'][0]);
    }

    public function testASceneNeedsAPersonAndACamera(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Spec::clean(['seconds' => 5]);
    }

    /** The lists here and in the player must match, or a choice on the page would do nothing. */
    public function testThePlayerKnowsEveryActionAndPieceOfFurniture(): void
    {
        $motion = (string)file_get_contents(self::JS . 'motion.js');
        foreach (array_keys(Spec::ACTIONS) as $action) {
            self::assertMatchesRegularExpression("/^    $action: t => /m", $motion);
        }
        $stage = (string)file_get_contents(self::JS . 'stage.js');
        foreach (array_keys(Spec::FURNITURE) as $kind) {
            self::assertMatchesRegularExpression("/^    $kind: \\(\\) => /m", $stage);
        }
    }
}
