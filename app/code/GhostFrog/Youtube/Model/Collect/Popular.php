<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Collect;

use GhostFrog\Youtube\Model\Api\Client;
use GhostFrog\Youtube\Model\Api\QuotaException;
use GhostFrog\Youtube\Model\Niches;
use GhostFrog\Youtube\Model\Status;
use GhostFrog\Youtube\Model\Tables;
use Magento\Framework\App\ResourceConnection;

/**
 * What people are watching now: once a day, the most viewed recent videos in English, across all of YouTube and in each
 * of its categories. Only YouTube's own counts are kept.
 */
class Popular
{
    /** Older videos drop off the page. */
    public const DAYS = 30;
    /** The last week is searched too, or month-old videos with time to add up views would crowd out the newest. */
    private const SEARCH_DAYS = [7, self::DAYS];
    private const SEARCHED = 'popular_searches';
    /** A bit under a day, so the daily job never just misses one, and running it by hand does not search twice. */
    private const DUE_SECONDS = 20 * 3600;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Client $client,
        private readonly Niches $niches,
        private readonly Status $status
    ) {
    }

    /** @return int New popular videos. */
    public function run(): int
    {
        $areas = array_column($this->niches->all(true), 'niche_id', 'category');
        $this->refresh($areas);
        $searched = $this->status->get(self::SEARCHED);
        $added = 0;
        foreach (self::due(array_keys($areas), $searched, time()) as $key => [$category, $days]) {
            try {
                $ids = $this->client->popular($category, $days);
            } catch (QuotaException) {
                // The rest are first in line tomorrow.
                break;
            }
            $searched[$key] = time();
            $this->status->set(self::SEARCHED, $searched);
            $added += $this->add($ids, $areas);
        }
        return $added;
    }

    /**
     * The searches not made lately, longest ago first: all of YouTube, then each category.
     *
     * @param int[] $categories
     * @param array<string, int> $searched Key => when.
     * @return array<string, array{0: ?int, 1: int}> Key => category, or null for all of them, and days back.
     */
    public static function due(array $categories, array $searched, int $now): array
    {
        $due = [];
        foreach ([null, ...$categories] as $category) {
            foreach (self::SEARCH_DAYS as $days) {
                $key = ($category ?? 'all') . ':' . $days;
                if (($searched[$key] ?? 0) <= $now - self::DUE_SECONDS) {
                    $due[$key] = [$category, $days];
                }
            }
        }
        uksort($due, static fn(string $a, string $b): int => ($searched[$a] ?? 0) <=> ($searched[$b] ?? 0));
        return $due;
    }

    /** When the newest counts here were read (UTC), or null when there are none. */
    public function lastRead(): ?string
    {
        $db = $this->resource->getConnection();
        return $db->fetchOne($db->select()->from($this->table(), ['MAX(last_refreshed_at)'])) ?: null;
    }

    /** In English, by its maker's word and its title's letters. */
    public static function suitable(array $video): bool
    {
        return str_starts_with($video['language'], 'en')
            && !preg_match('/(?![\p{Latin}\p{Common}])\p{L}/u', $video['title']);
    }

    /** @param array<int, int> $areas YouTube category => area ID. */
    private function add(array $ids, array $areas): int
    {
        $db = $this->resource->getConnection();
        $known = $ids === [] ? [] : $db->fetchCol($db->select()->from($this->table(), ['yt_video_id'])
            ->where('yt_video_id IN (?)', $ids));
        $unwanted = $db->fetchCol($db->select()->from($this->resource->getTableName(Tables::CHANNEL), ['yt_channel_id'])
            ->where('status = ?', Tables::EXCLUDED));
        [$videos, $channels] = $this->read(array_values(array_diff($ids, $known)));
        $rows = [];
        foreach ($videos as $video) {
            $channel = $channels[$video['yt_channel_id']] ?? null;
            if ($channel !== null && self::suitable($video) && !in_array($video['yt_channel_id'], $unwanted, true)) {
                $rows[] = ['yt_video_id' => $video['yt_video_id']] + self::row($video, $channel, $areas);
            }
        }
        return $rows === [] ? 0 : (int)$db->insertMultiple($this->table(), $rows);
    }

    /**
     * Brings the videos we have up to date, and looks again at any without an area. Ones that have left YouTube are removed.
     *
     * @param array<int, int> $areas YouTube category => area ID.
     */
    private function refresh(array $areas): void
    {
        $db = $this->resource->getConnection();
        $due = $db->fetchCol($db->select()->from($this->table(), ['yt_video_id'])
            ->where('niche_id IS NULL OR last_refreshed_at <= ?', gmdate('Y-m-d H:i:s', time() - self::DUE_SECONDS)));
        foreach (array_chunk($due, Client::BATCH) as $ids) {
            [$videos, $channels] = $this->read($ids);
            foreach ($ids as $id) {
                $channel = $channels[$videos[$id]['yt_channel_id'] ?? ''] ?? null;
                if ($channel === null) {
                    $db->delete($this->table(), ['yt_video_id = ?' => $id]);
                } else {
                    $db->update($this->table(), self::row($videos[$id], $channel, $areas), ['yt_video_id = ?' => $id]);
                }
            }
        }
    }

    /** @return array{0: array<string, array>, 1: array<string, array>} The videos and their channels, by YouTube ID. */
    private function read(array $ids): array
    {
        $videos = $ids === [] ? [] : $this->client->videos($ids);
        $channels = array_values(array_unique(array_column($videos, 'yt_channel_id')));
        return [$videos, $channels === [] ? [] : $this->client->channels($channels)];
    }

    /** The area is YouTube's own category for the video, whichever search found it. */
    private static function row(array $video, array $channel, array $areas): array
    {
        return ['niche_id' => $areas[$video['category'] ?? 0] ?? null, 'title' => $video['title'],
            'yt_channel_id' => $video['yt_channel_id'], 'channel_title' => $channel['title'],
            'subscribers' => $channel['subscribers'], 'duration_seconds' => $video['duration_seconds'],
            'views' => $video['views'], 'published_at' => $video['published_at'],
            'last_refreshed_at' => gmdate('Y-m-d H:i:s')];
    }

    private function table(): string
    {
        return $this->resource->getTableName(Tables::POPULAR);
    }
}
