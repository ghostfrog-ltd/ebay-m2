<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Scene\Prompt;
use GhostFrog\YoutubeStudio\Model\Scene\Scenes;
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
        self::assertSame([2.0, 60.0], array_column($keys, 'x'));
    }

    public function testUnknownValuesFallBack(): void
    {
        $scene = Spec::start();
        $scene['people'][0]['keys'][0]['action'] = 'fly';
        $scene['people'][0]['top'] = 'red;}';
        $scene['things'] = [['kind' => 'dragon', 'x' => 'here']];
        $scene['camera']['keys'][0]['who'] = 4;
        $clean = Spec::clean($scene);
        self::assertSame('stand', $clean['people'][0]['keys'][0]['action']);
        self::assertSame('#3f6f9f', $clean['people'][0]['top']);
        self::assertSame(['block', 0.0], [$clean['things'][0]['kind'], $clean['things'][0]['x']]);
        self::assertSame(0, $clean['camera']['keys'][0]['who']);
    }

    public function testASceneNeedsACameraButNotAPerson(): void
    {
        self::assertSame([], Spec::clean(['people' => []] + Spec::start())['people']);
        $this->expectException(InvalidArgumentException::class);
        Spec::clean(['seconds' => 5]);
    }

    /** Claude picks from these lists, so the player must be able to draw everything in them. */
    public function testThePlayerKnowsEverythingClaudeCanPick(): void
    {
        $motion = (string)file_get_contents(self::JS . 'motion.js');
        foreach (Spec::ACTIONS as $action) {
            self::assertMatchesRegularExpression("/^    $action: t => /m", $motion);
        }
        $stage = (string)file_get_contents(self::JS . 'stage.js');
        foreach (Spec::THINGS as $kind) {
            self::assertMatchesRegularExpression("/^    $kind: \\w* ?(\\(\\) )?=> /m", $stage);
        }
        foreach (Spec::PLACES as $place) {
            self::assertMatchesRegularExpression("/^    $place\\(/m", $stage);
        }
        foreach ([...Spec::ACTIONS, ...Spec::THINGS, ...Spec::PLACES, ...Spec::LOOKS, ...Spec::FACINGS, ...Spec::HAIRSTYLES] as $word) {
            self::assertStringContainsString($word, Prompt::SYSTEM);
        }
    }

    public function testClaudeSeesTheSceneAndWhatWasSaidOnlyOnceThereIsOne(): void
    {
        $first = Prompt::question(Spec::start(), [['who' => 'you', 'text' => 'A man waits']]);
        self::assertStringContainsString('There is no scene yet', $first);
        self::assertStringEndsWith('A man waits', $first);
        $talk = [['who' => 'you', 'text' => 'A man waits'], ['who' => 'claude', 'text' => 'He waits.'], ['who' => 'you', 'text' => 'Slower']];
        $next = Prompt::question(Spec::start(), $talk);
        self::assertStringContainsString('"camera"', $next);
        self::assertStringContainsString('You: He waits.', $next);
        self::assertStringEndsWith('Slower', $next);
        self::assertTrue(Scenes::waiting($talk));
        self::assertFalse(Scenes::waiting(array_slice($talk, 0, 2)));
    }

    public function testPeopleLookTheSameInEverySceneOfAVideo(): void
    {
        $make = static fn(string $name, string $top): array => Spec::clean(['people' => [['name' => $name, 'top' => $top, 'keys' => [['t' => 0, 'x' => 2]]]]] + Spec::start());
        $scene = Spec::match($make('dee', '#ffffff'), [$make('Keith', '#111111'), $make('Dee', '#222222'), $make('Dee', '#333333')]);
        self::assertSame(['dee', '#222222', 2.0], [$scene['people'][0]['name'], $scene['people'][0]['top'], $scene['people'][0]['keys'][0]['x']]);
        self::assertSame($make('Bob', '#ffffff'), Spec::match($make('Bob', '#ffffff'), [$make('Dee', '#222222')]));
    }
}
