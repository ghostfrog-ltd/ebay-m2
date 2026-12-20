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

    public function testAllOfYoutubeAndEachCategoryAreSearchedOnceADayLongestUnusedFirst(): void
    {
        $now = 1_000_000;
        self::assertSame(['all:7' => [null, 7], 'all:30' => [null, 30], '28:7' => [28, 7], '28:30' => [28, 30]],
            Popular::due([28], [], $now));
        self::assertSame(['28:30' => [28, 30], '28:7' => [28, 7], 'all:7' => [null, 7]], Popular::due([28],
            ['all:7' => $now - 100000, 'all:30' => $now - 3600, '28:7' => $now - 200000], $now));
    }

    #[TestWith([true, 'How Gold Forms: Why It’s in Quartz 🪙', 'en-GB'])]
    #[TestWith([true, '𝗪𝗵𝘆 café walls crack', 'en'])]
    #[TestWith([false, 'How Gold Forms', 'hi'])]
    #[TestWith([false, 'How Gold Forms', ''])]
    #[TestWith([false, '1920 की सर्दी | How people slept', 'en'])]
    public function testPopularVideosAreEnglish(bool $kept, string $title, string $language): void
    {
        self::assertSame($kept, Popular::suitable(['title' => $title, 'language' => $language]));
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
