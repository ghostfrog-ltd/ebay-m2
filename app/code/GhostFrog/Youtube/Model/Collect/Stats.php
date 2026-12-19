<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Collect;

use GhostFrog\Youtube\Model\Api\Client;
use GhostFrog\Youtube\Model\Tables;
use Magento\Framework\App\ResourceConnection;

/**
 * Refreshes videos that are due, 50 to a call, and keeps a snapshot of each: every 6 hours in a video's first two
 * weeks, daily up to 90 days and weekly after that. Videos YouTube no longer returns are deleted.
 */
class Stats
{
    /** Hours between refreshes by age in days. A quarter of an hour of slack keeps a job from just missing one. */
    private const EVERY = [[14, 5.75], [90, 23.75], [null, 167.75]];

    public function __construct(private readonly ResourceConnection $resource, private readonly Client $client)
    {
    }

    /** @return array{refreshed: int, removed: int} */
    public function refreshDue(int $limit = 10000): array
    {
        $db = $this->resource->getConnection();
        $videos = $this->resource->getTableName(Tables::VIDEO);
        $due = $db->fetchPairs($db->select()->from(['v' => $videos], ['yt_video_id', 'video_id'])
            ->join(['c' => $this->resource->getTableName(Tables::CHANNEL)], 'c.channel_id = v.channel_id', [])
            ->where('c.status = ?', Tables::ACTIVE)->where('c.source <> ?', Tables::DEMO)
            ->where(self::dueSql(time()))->order(['v.last_refreshed_at ASC', 'v.published_at DESC'])->limit($limit));
        $refreshed = $removed = 0;
        foreach (array_chunk($due, Client::BATCH, true) as $batch) {
            $found = $this->client->videos(array_keys($batch));
            $now = gmdate('Y-m-d H:i:s');
            $rows = $snapshots = $gone = [];
            foreach ($batch as $ytId => $id) {
                if (!isset($found[$ytId])) {
                    $gone[] = (int)$id;
                    continue;
                }
                $video = $found[$ytId];
                $db->update($videos, ['title' => $video['title'], 'duration_seconds' => $video['duration_seconds'],
                    'is_short' => $video['is_short'], 'views' => $video['views'], 'likes' => $video['likes'],
                    'comments' => $video['comments'], 'last_refreshed_at' => $now], ['video_id = ?' => $id]);
                $refreshed++;
                if ($video['views'] !== null) {
                    $snapshots[] = ['video_id' => (int)$id, 'captured_at' => $now, 'views' => $video['views'],
                        'likes' => $video['likes'], 'comments' => $video['comments']];
                }
            }
            if ($snapshots !== []) {
                $db->insertOnDuplicate($this->resource->getTableName(Tables::SNAPSHOT), $snapshots,
                    ['views', 'likes', 'comments']);
            }
            if ($gone !== []) {
                $removed += $db->delete($videos, ['video_id IN (?)' => $gone]);
            }
        }
        return ['refreshed' => $refreshed, 'removed' => $removed];
    }

    /** SQL for "never refreshed, or last refreshed longer ago than its age allows". */
    public static function dueSql(int $now): string
    {
        $time = static fn(float $seconds): string => "'" . gmdate('Y-m-d H:i:s', (int)($now - $seconds)) . "'";
        $sql = ['v.last_refreshed_at IS NULL'];
        $newer = null;
        foreach (self::EVERY as [$days, $hours]) {
            $range = array_filter([$days === null ? null : 'v.published_at > ' . $time($days * 86400),
                $newer === null ? null : 'v.published_at <= ' . $time($newer * 86400)]);
            $sql[] = '(' . implode(' AND ', [...$range, 'v.last_refreshed_at <= ' . $time($hours * 3600)]) . ')';
            $newer = $days;
        }
        return '(' . implode(' OR ', $sql) . ')';
    }
}
