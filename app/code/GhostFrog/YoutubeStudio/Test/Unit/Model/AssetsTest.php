<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Config;
use GhostFrog\YoutubeStudio\Model\Rendering\JobSpec;
use GhostFrog\YoutubeStudio\Model\Styles;
use GhostFrog\YoutubeStudio\Model\Writing\Assets;
use GhostFrog\YoutubeStudio\Model\Writing\SceneJson;
use Magento\Framework\FlagManager;
use PHPUnit\Framework\TestCase;

final class AssetsTest extends TestCase
{
    private static function made(array $places = []): array
    {
        $scene = static fn(string $said, string $place): array => ['said' => $said, 'shows' => ['Sarah'], 'place' => $place, 'happens' => 'x', 'picture' => 'y'];
        $made = SceneJson::read(json_encode(['people' => [['name' => 'Sarah', 'look' => 'red hands'], ['name' => 'Voice', 'look' => '']],
            'places' => [['name' => 'Lane', 'look' => 'muddy'], ['name' => 'Unused', 'look' => 'z']], 'scenes' => [$scene('One two.', 'lane'), $scene('Three.', 'Attic')]]),
            "Sarah: One two.\nVoice: Three.", [], 'bm_george', $places);
        return ['shot_list' => $made['shots'], 'cast_list' => $made['cast'], 'places' => $made['places'], 'style_words' => 'Cold'];
    }

    public function testPeopleAndPlacesComeWithTheScenes(): void
    {
        $episode = self::made([['name' => 'Attic', 'look' => 'dark'], ['name' => 'Gone', 'look' => 'old']]);
        self::assertSame(['Attic' => 'dark', 'Lane' => 'muddy'], array_column($episode['places'], 'look', 'name'));
        $assets = Assets::all($episode, []);
        // Somebody who is only heard needs no picture.
        self::assertSame(['Style', 'Sarah', 'Attic', 'Lane'], array_column($assets, 'name'));
        self::assertSame([[], [1, 2], [2], [1]], array_column($assets, 'scenes'));
        self::assertSame(['Sarah'], array_column(Assets::missing($assets), 'name'));
    }

    public function testASceneIsGivenTheRightPictures(): void
    {
        $picture = [['type' => 'upload', 'path' => 'x/a.png', 'picked' => 1]];
        $assets = Assets::all(self::made(), [Assets::key('person', 'sarah') => $picture, Assets::key('place', 'Lane') => $picture, 'style' => $picture]);
        self::assertSame(['Style', 'Sarah', 'Lane'], array_column(Assets::in($assets, ['Sarah'], 'lane'), 'name'));
        self::assertSame(['Style'], array_column(Assets::in($assets, [], ''), 'name'));
        self::assertSame([], Assets::missing($assets));
    }

    public function testKeysAreSafeAsFileNames(): void
    {
        foreach (['person', 'place', 'style'] as $kind) {
            self::assertTrue(Assets::isKey(Assets::key($kind, '../Ünïque "Name"')));
        }
        self::assertNotSame(Assets::key('person', 'Lane'), Assets::key('place', 'Lane'));
        self::assertFalse(Assets::isKey('s01'));
        self::assertFalse(Assets::isKey('pe-../../x'));
    }

    public function testSettingsFollowTheShapeUntilTheyAreChanged(): void
    {
        self::assertSame(['picture' => '--ar 9:16', 'clip' => '--bs 1'], JobSpec::settings(['format' => 'short']));
        self::assertSame(['picture' => '--ar 16:9', 'clip' => ''], JobSpec::settings(['format' => 'long', 'picture_settings' => null, 'clip_settings' => '']));
    }

    public function testHowCharactersAreShownStaysOutOfScenes(): void
    {
        $spec = new JobSpec($this->createMock(Config::class), new Styles($this->createMock(FlagManager::class)));
        $episode = ['style_words' => 'Anime.', 'portrait' => 'in a dark room', 'format' => 'short', 'look' => '', 'cast_list' => [['name' => 'Sarah', 'look' => 'red hands']]];
        self::assertSame('Anime. Red hands. Waving. In a dark room --ar 9:16', $spec->assetForMidjourney(['kind' => Assets::PERSON, 'look' => 'red hands', 'pose' => 'waving'], $episode));
        self::assertSame('Anime. Muddy. The whole place, with nobody in it --ar 9:16', $spec->assetForMidjourney(['kind' => Assets::PLACE, 'look' => 'muddy'], $episode));
        self::assertSame('Anime, flat colours. Muddy. The whole place, with nobody in it --ar 9:16',
            $spec->assetForMidjourney(['kind' => Assets::PLACE, 'look' => 'muddy'], ['style_words' => 'Anime, odd character design, crooked faces, flat colours'] + $episode));
        self::assertStringNotContainsString('dark room', $spec->midjourney(['image_prompt' => 'A field', 'shows' => ['Sarah']], $episode));
    }
}
