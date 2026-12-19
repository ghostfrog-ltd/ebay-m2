<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Metrics;

use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Tables;
use Magento\Framework\App\ResourceConnection;

/**
 * Works out every channel's usual views and every video's scores again from what is stored. Without YouTube's
 * analytics amendment only the demo channels are scored, and any other scores are removed.
 */
class Scorer
{
    public function __construct(private readonly ResourceConnection $resource, private readonly Config $config)
    {
    }

    /** @return int Videos scored. */
    public function run(): int
    {
        $db = $this->resource->getConnection();
        $baselines = $this->resource->getTableName(Tables::BASELINE);
        $scores = $this->resource->getTableName(Tables::SCORE);
        $channels = $this->resource->getTableName(Tables::CHANNEL);
        $videos = $this->resource->getTableName(Tables::VIDEO);
        $now = time();
        $computedAt = gmdate('Y-m-d H:i:s', $now);

        $select = $db->select()->from($channels, ['channel_id']);
        if (!$this->config->amendmentAccepted()) {
            $select->where('source = ?', Tables::DEMO);
        }
        $velocity = $this->readings();
        $scored = 0;
        foreach ($db->fetchCol($select) as $channelId) {
            $rows = [];
            foreach ($db->fetchAll($db->select()->from($videos, ['video_id', 'published_at', 'is_short', 'views',
                'likes', 'comments'])->where('channel_id = ?', $channelId)) as $row) {
                $rows[] = ['id' => (int)$row['video_id'], 'published' => strtotime($row['published_at'] . ' UTC'),
                    'format' => $row['is_short'] === null ? null : ($row['is_short'] ? 'short' : 'long'),
                    'views' => self::int($row['views']), 'likes' => self::int($row['likes']),
                    'comments' => self::int($row['comments'])];
            }
            $medians = [];
            foreach (['short', 'long'] as $format) {
                $baseline = Maths::baseline(array_values(array_filter($rows,
                    static fn(array $row): bool => $row['format'] === $format)), $now);
                if ($baseline !== null) {
                    $medians[$format] = $baseline['median'];
                    $db->insertOnDuplicate($baselines, ['channel_id' => $channelId, 'format' => $format,
                        'median_views' => (int)round($baseline['median']), 'sample_size' => $baseline['size'],
                        'computed_at' => $computedAt], ['median_views', 'sample_size', 'computed_at']);
                }
            }
            $insert = array_map(static fn(array $row): array => [
                'video_id' => $row['id'],
                'outlier_score' => Maths::outlier($row['views'], $row['published'], $medians[$row['format']] ?? null, $now),
                'velocity_48h' => Maths::velocity($row['published'], $velocity[$row['id']] ?? []),
                'engagement_rate' => Maths::engagement($row['views'], $row['likes'], $row['comments']),
                'computed_at' => $computedAt,
            ], $rows);
            foreach (array_chunk($insert, 500) as $chunk) {
                $db->insertOnDuplicate($scores, $chunk,
                    ['outlier_score', 'velocity_48h', 'engagement_rate', 'computed_at']);
            }
            $scored += count($insert);
        }
        // Whatever was not worked out this time no longer applies.
        $db->delete($scores, ['computed_at < ?' => $computedAt]);
        $db->delete($baselines, ['computed_at < ?' => $computedAt]);
        return $scored;
    }

    /** @return array<int, array<int, int>> Video ID => time => views, for each video's first 48 hours. */
    private function readings(): array
    {
        $db = $this->resource->getConnection();
        $statement = $db->query($db->select()
            ->from(['s' => $this->resource->getTableName(Tables::SNAPSHOT)], ['video_id', 'captured_at', 'views'])
            ->join(['v' => $this->resource->getTableName(Tables::VIDEO)], 'v.video_id = s.video_id', [])
            ->where('s.captured_at <= v.published_at + INTERVAL 48 HOUR'));
        $readings = [];
        while ($row = $statement->fetch()) {
            $readings[(int)$row['video_id']][strtotime($row['captured_at'] . ' UTC')] = (int)$row['views'];
        }
        return $readings;
    }

    private static function int(mixed $value): ?int
    {
        return $value === null ? null : (int)$value;
    }
}
