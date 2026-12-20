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
        $config->method('imageNegative')->willReturn('text');
        $spec = new JobSpec($config, $this->styles());
        $shot = ['id' => 's01', 'type' => 'image', 'image_prompt' => 'A hill.', 'character' => true];
        $job = static fn(string $look): array => $spec->images(['episode_id' => 1, 'format' => 'long', 'look' => $look,
            'shot_list' => [$shot]], null);
        self::assertMatchesRegularExpression('/^A hill\. A frog\. realistic documentary/', $job('realistic')['shots'][0]['prompt']);
        // Told to keep photographs out, a realistic picture could not be drawn.
        self::assertStringNotContainsString('photo', $job('realistic')['negative']);
        self::assertStringStartsWith('text, photo', $job('manga')['negative']);
    }
}
