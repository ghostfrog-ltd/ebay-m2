<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Collect;

use GhostFrog\Youtube\Model\Api\Client;
use GhostFrog\Youtube\Model\Api\QuotaException;
use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Niches;
use GhostFrog\Youtube\Model\Status;
use GhostFrog\Youtube\Model\Tables;
use Magento\Framework\App\ResourceConnection;

/**
 * What people are watching now: once a day, the most viewed recent videos in each area, in English and from channels
 * that are not big, so the topic pulled people in and not the channel's name. Only YouTube's own counts are kept.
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
        private readonly Config $config,
        private readonly Status $status
    ) {
    }

    /** @return int New popular videos. */
    public function run(): int
    {
        $this->refresh();
        $searched = $this->status->get(self::SEARCHED);
        $added = 0;
        foreach (self::due($this->niches->all(true), $searched, time()) as $key => [$nicheId, $category, $query, $days]) {
            try {
                $ids = $this->client->popular($query, $category, $days);
            } catch (QuotaException) {
                // The rest are first in line tomorrow.
                break;
            }
            $searched[$key] = time();
            $this->status->set(self::SEARCHED, $searched);
            $added += $this->add($ids, $nicheId);
        }
        return $added;
    }

    /**
     * The searches not made lately, longest ago first.
     *
     * @param array<int, array> $niches From Niches::all().
     * @param array<string, int> $searched Key => when.
     * @return array<string, array{0: int, 1: ?int, 2: string, 3: int}> Key => area ID, category, words, days back.
     */
    public static function due(array $niches, array $searched, int $now): array
    {
        $due = [];
        foreach ($niches as $id => $niche) {
            foreach ($niche['queries'] as $query) {
                foreach (self::SEARCH_DAYS as $days) {
                    if (($searched["$id:$query:$days"] ?? 0) <= $now - self::DUE_SECONDS) {
                        $due["$id:$query:$days"] = [$id, $niche['category'], $query, $days];
                    }
                }
            }
        }
        uksort($due, static fn(string $a, string $b): int => ($searched[$a] ?? 0) <=> ($searched[$b] ?? 0));
        return $due;
    }

    /** In English, by its maker's word and its title's letters, and from a channel known to be no bigger than $biggest. */
    public static function suitable(array $video, ?array $channel, int $biggest): bool
    {
        return str_starts_with($video['language'], 'en')
            && !preg_match('/(?![\p{Latin}\p{Common}])\p{L}/u', $video['title'])
            && ($channel['subscribers'] ?? null) !== null && $channel['subscribers'] <= $biggest;
    }

    private function add(array $ids, int $nicheId): int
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
            if (self::suitable($video, $channel, $this->config->maxSubscribers())
                && !in_array($video['yt_channel_id'], $unwanted, true)) {
                $rows[] = ['niche_id' => $nicheId, 'yt_video_id' => $video['yt_video_id']] + self::row($video, $channel);
            }
        }
        return $rows === [] ? 0 : (int)$db->insertMultiple($this->table(), $rows);
    }

    /** Brings the counts of the videos we have up to date. Ones that have left YouTube are removed. */
    private function refresh(): void
    {
        $db = $this->resource->getConnection();
        $due = $db->fetchCol($db->select()->from($this->table(), ['yt_video_id'])
            ->where('last_refreshed_at <= ?', gmdate('Y-m-d H:i:s', time() - self::DUE_SECONDS)));
        foreach (array_chunk($due, Client::BATCH) as $ids) {
            [$videos, $channels] = $this->read($ids);
            foreach ($ids as $id) {
                $channel = $channels[$videos[$id]['yt_channel_id'] ?? ''] ?? null;
                if ($channel === null) {
                    $db->delete($this->table(), ['yt_video_id = ?' => $id]);
                } else {
                    $db->update($this->table(), self::row($videos[$id], $channel), ['yt_video_id = ?' => $id]);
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

    private static function row(array $video, array $channel): array
    {
        return ['title' => $video['title'], 'yt_channel_id' => $video['yt_channel_id'],
            'channel_title' => $channel['title'], 'subscribers' => $channel['subscribers'],
            'duration_seconds' => $video['duration_seconds'], 'views' => $video['views'],
            'published_at' => $video['published_at'], 'last_refreshed_at' => gmdate('Y-m-d H:i:s')];
    }

    private function table(): string
    {
        return $this->resource->getTableName(Tables::POPULAR);
    }
}
