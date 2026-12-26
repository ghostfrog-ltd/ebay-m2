<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Config;
use GhostFrog\YoutubeStudio\Model\Rendering\JobSpec;
use GhostFrog\YoutubeStudio\Model\Styles;
use InvalidArgumentException;
use Magento\Framework\FlagManager;
use PHPUnit\Framework\TestCase;

final class StylesTest extends TestCase
{
    private mixed $flag = null;

    private function styles(): Styles
    {
        $flags = $this->createStub(FlagManager::class);
        $flags->method('getFlagData')->willReturnCallback(fn(): mixed => $this->flag);
        $flags->method('saveFlag')->willReturnCallback(function (string $code, mixed $value): bool {
            $this->flag = $value;
            return true;
        });
        return new Styles($flags);
    }

    public function testNewEpisodesStartWithTheUsualStyle(): void
    {
        $styles = $this->styles();
        self::assertSame(Styles::FIRST, $styles->pick(''));
        self::assertSame('Manga', $styles->makeUsual('manga'));
        self::assertSame('manga', $styles->pick(''));
        self::assertSame('sepia', $styles->pick('sepia'));
        self::assertSame('manga', $styles->pick('no such style'));
        // One that has been taken out since.
        $this->flag = 'gone';
        self::assertSame(Styles::FIRST, $styles->usual());
    }

    public function testAnUnknownStyleCannotBecomeTheUsualOne(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->styles()->makeUsual('gone');
    }

    public function testPicturesAreAskedForInTheEpisodesStyle(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('character')->willReturn('A frog.');
        $spec = new JobSpec($config, $this->styles());
        $shot = ['id' => 's01', 'type' => 'image', 'image_prompt' => 'A hill.', 'character' => true];
        $job = static fn(string $look): array => $spec->images(['episode_id' => 1, 'kind' => 'explainer', 'format' => 'long', 'look' => $look, 'style_words' => null, 'cast_list' => [],
            'shot_list' => [$shot]], null);
        self::assertMatchesRegularExpression('/^A realistic documentary .*\. The scene: A hill\. A frog$/', $job('realistic')['shots'][0]['prompt']);
        self::assertSame('manga', $job('manga')['look']);
        self::assertMatchesRegularExpression('/^A black and white manga .*\. The scene: A hill\. A frog$/', $job('manga')['shots'][0]['prompt']);
    }

    public function testAMidjourneyPromptHasTheSceneThePeopleTheStyleAndTheShape(): void
    {
        $spec = new JobSpec($this->createMock(Config::class), new Styles($this->createMock(FlagManager::class)));
        $shot = ['image_prompt' => 'Close-up of Keith at a window.', 'shows' => ['Keith'], 'character' => false, 'moves' => '', 'who' => 'Keith'];
        $episode = ['look' => 'realistic', 'style_words' => 'Grainy 1970s film.', 'format' => 'short',
            'cast_list' => [['name' => 'Keith', 'look' => 'A tall man in a red coat.'], ['name' => 'Maya', 'look' => 'Short']]];
        self::assertSame('Close-up of Keith at a window. Keith is a tall man in a red coat. Grainy 1970s film --ar 9:16', $spec->midjourney($shot, $episode));
        self::assertStringEndsWith(' --ar 16:9', $spec->midjourney($shot, ['style_words' => null, 'format' => 'long'] + $episode));
        self::assertStringContainsString('Keith is speaking.', $spec->scene($shot, $episode));
    }
}
