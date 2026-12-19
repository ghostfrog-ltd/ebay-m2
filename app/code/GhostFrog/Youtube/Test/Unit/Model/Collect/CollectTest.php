<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Test\Unit\Model\Collect;

use GhostFrog\Youtube\Model\Collect\Channels;
use GhostFrog\Youtube\Model\Collect\Discovery;
use GhostFrog\Youtube\Model\Collect\Stats;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testSearchesTakeTurnsBetweenNichesLongestUnusedFirst(): void
    {
        self::assertSame([[2, 'c'], [1, 'b'], [1, 'a']],
            Discovery::order([1 => ['a', 'b'], 2 => ['c']], ['1:a' => 500, '1:b' => 100]));
    }

    public function testSuitableChannelsAreTheRightSizeSmallestFirst(): void
    {
        $channel = static fn(string $id, ?int $subscribers, int $videos = 50, ?string $uploads = 'UU'): array =>
            ['yt_channel_id' => $id, 'subscribers' => $subscribers, 'videos' => $videos, 'uploads_playlist_id' => $uploads];
        $found = Discovery::suitable([$channel('big', 90000), $channel('small', 2000), $channel('tiny', 10),
            $channel('huge', 5000000), $channel('hidden', null), $channel('new', 3000, 4), $channel('none', 3000, 50, null)],
            1000, 1000000);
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
