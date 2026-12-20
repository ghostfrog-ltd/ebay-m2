<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Test\Unit\Model\Collect;

use GhostFrog\Youtube\Model\Collect\Channels;
use GhostFrog\Youtube\Model\Collect\Discovery;
use GhostFrog\Youtube\Model\Collect\Popular;
use GhostFrog\Youtube\Model\Collect\Stats;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CollectTest extends TestCase
{
    #[DataProvider('references')]
    public function testChannelReferences(string $reference, array $expected): void
    {
        self::assertSame($expected, Channels::parse($reference));
    }

    public static function references(): array
    {
        $id = 'UCabcdefghijklmnopqrstuv';
        return [
            [$id, ['id' => $id]],
            ["https://www.youtube.com/channel/$id/videos", ['id' => $id]],
            ['https://www.youtube.com/@Some.Name-1/videos', ['handle' => 'Some.Name-1']],
            ['@SomeName', ['handle' => 'SomeName']],
            [' SomeName ', ['handle' => 'SomeName']],
        ];
    }

    public function testNonsenseIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Channels::parse('https://example.com/some page');
    }

    public function testEachAreaIsSearchedOnceADayLongestUnusedFirst(): void
    {
        $now = 1_000_000;
        $niches = [1 => ['category' => null, 'queries' => ['history']], 2 => ['category' => 28, 'queries' => ['why|how']]];
        $due = Popular::due($niches, ['1:history:7' => $now - 100000, '1:history:30' => $now - 3600,
            '2:why|how:7' => $now - 200000], $now);
        self::assertSame([
            '2:why|how:30' => [2, 28, 'why|how', 30],
            '2:why|how:7' => [2, 28, 'why|how', 7],
            '1:history:7' => [1, null, 'history', 7],
        ], $due);
    }

    #[TestWith([true, 'How Gold Forms: Why It’s in Quartz 🪙', 'en-GB', 5000])]
    #[TestWith([true, '𝗪𝗵𝘆 café walls crack', 'en', 100000])]
    #[TestWith([false, 'How Gold Forms', 'en', 100001])]
    #[TestWith([false, 'How Gold Forms', 'en', null])]
    #[TestWith([false, 'How Gold Forms', 'hi', 5000])]
    #[TestWith([false, 'How Gold Forms', '', 5000])]
    #[TestWith([false, '1920 की सर्दी | How people slept', 'en', 5000])]
    public function testPopularVideosAreEnglishAndNotFromBigChannels(bool $kept, string $title, string $language, ?int $subscribers): void
    {
        self::assertSame($kept, Popular::suitable(['title' => $title, 'language' => $language],
            ['subscribers' => $subscribers], 100000));
    }

    public function testAVideoWithoutItsChannelIsLeftOut(): void
    {
        self::assertFalse(Popular::suitable(['title' => 'How Gold Forms', 'language' => 'en'], null, 100000));
    }

    public function testChannelsToFollowNeedABackCatalogueSmallestFirst(): void
    {
        $channel = static fn(string $id, int $subscribers, int $videos = 50, ?string $uploads = 'UU'): array =>
            ['yt_channel_id' => $id, 'subscribers' => $subscribers, 'videos' => $videos, 'uploads_playlist_id' => $uploads];
        $found = Discovery::suitable([$channel('big', 90000), $channel('small', 2000), $channel('new', 3000, 4),
            $channel('none', 3000, 50, null)]);
        self::assertSame(['small', 'big'], array_column($found, 'yt_channel_id'));
    }

    public function testOlderVideosAreRefreshedLessOften(): void
    {
        $sql = Stats::dueSql(strtotime('2026-12-19 12:00:00 UTC'));
        self::assertStringContainsString("(v.published_at > '2026-12-05 12:00:00' AND v.last_refreshed_at <= '2026-12-19 06:15:00')", $sql);
        self::assertStringContainsString("(v.published_at > '2026-09-20 12:00:00' AND v.published_at <= '2026-12-05 12:00:00' AND v.last_refreshed_at <= '2026-12-18 12:15:00')", $sql);
        self::assertStringContainsString("(v.published_at <= '2026-09-20 12:00:00' AND v.last_refreshed_at <= '2026-12-12 12:15:00')", $sql);
    }
}
