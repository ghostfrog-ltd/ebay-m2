<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Rendering\Mixer;
use GhostFrog\YoutubeStudio\Model\Workflow;
use GhostFrog\YoutubeStudio\Model\Writing\Assets;
use GhostFrog\YoutubeStudio\Model\Writing\Lines;
use GhostFrog\YoutubeStudio\Model\Writing\SceneJson;
use PHPUnit\Framework\TestCase;

class MixerTest extends TestCase
{
    private const CAST = [['name' => 'Smallpox', 'look' => 'Tall', 'voice' => 'bm_george', 'pose' => 'Reaching'], ['name' => 'Sarah', 'look' => 'Red hands', 'voice' => 'bf_isabella'],
        ['name' => 'Cow', 'look' => 'Brown', 'voice' => 'bm_daniel']];

    private static function episode(array $cast = self::CAST): array
    {
        return ['cast_list' => $cast, 'shot_list' => [['who' => 'sarah', 'narration' => 'Go on.'], ['who' => 'Smallpox', 'narration' => 'No.'], ['who' => 'Cow', 'narration' => '']]];
    }

    public function testHowSomebodySoundsIsKeptWithThemAndOnlyWhenItIsNotAsUsual(): void
    {
        $key = Assets::key(Assets::PERSON, 'Smallpox');
        $cast = Mixer::cast(self::CAST, [$key => ['voice' => 'bm_lewis', 'depth' => '76', 'speed' => '100', 'volume' => '999', 'echo' => '40']]);
        self::assertEquals(['name' => 'Smallpox', 'look' => 'Tall', 'voice' => 'bm_lewis', 'pose' => 'Reaching', 'depth' => 76, 'volume' => 200, 'echo' => 40], $cast[0]);
        self::assertSame([self::CAST[1], self::CAST[2]], array_slice($cast, 1));
        // Put back, there is nothing left of it, and a voice that does not exist is not taken.
        self::assertEquals(['voice' => 'bm_lewis'] + self::CAST[0], Mixer::cast($cast, [$key => ['voice' => 'robot', 'depth' => 100, 'volume' => 100, 'echo' => 0]])[0]);
    }

    public function testNewScenesKeepIt(): void
    {
        $cast = [['depth' => 76, 'echo' => 40] + self::CAST[0]];
        self::assertEquals($cast[0], Lines::cast($cast, [])[0]);
        $made = SceneJson::read(json_encode(['people' => [['name' => 'smallpox', 'look' => 'Taller']], 'scenes' => [['picture' => 'A lane', 'said' => 'One two.']]]), 'Smallpox: One two.', $cast, 'bm_george');
        self::assertSame(['Taller', 76, 40, 'bm_george'], [$made['cast'][0]['look'], $made['cast'][0]['depth'], $made['cast'][0]['echo'], $made['cast'][0]['voice']]);
    }

    public function testOnlyThoseWhoSpeakAreMixedAndANewVoiceHasToBeSpokenAgain(): void
    {
        self::assertSame(['Sarah', 'Smallpox'], array_column(Mixer::speakers(self::episode()), 'name'));
        $sheet = ['people' => ['Smallpox' => ['voice' => 'bm_george', 'speed' => 100, 'depth' => 100], 'Sarah' => ['voice' => 'bf_isabella', 'speed' => 100, 'depth' => 100]]];
        self::assertTrue(Mixer::current(self::episode(), $sheet));
        $louder = self::CAST;
        $louder[0]['volume'] = 150;
        self::assertTrue(Mixer::current(self::episode($louder), $sheet));
        $louder[0]['depth'] = 84;
        self::assertFalse(Mixer::current(self::episode($louder), $sheet));
        self::assertFalse(Mixer::current(self::episode(), []));
    }

    public function testMusicAndLines(): void
    {
        self::assertSame(['music_volume' => 80, 'duck' => 75, 'lines' => []], Mixer::settings([], .8));
        self::assertSame(['music_volume' => 100, 'duck' => 0, 'lines' => ['s03' => 150]],
            Mixer::settings(['music_volume' => '300', 'duck' => '-5', 'lines' => ['s03' => '150', 's04' => '100', '../x' => '5']], .8));
    }

    public function testTheSoundComesAfterThePictures(): void
    {
        self::assertSame(Workflow::RENDERING, Workflow::apply(Workflow::FINAL, 'finish'));
        self::assertFalse(Workflow::can(Workflow::IMAGES, 'finish'));
    }
}
