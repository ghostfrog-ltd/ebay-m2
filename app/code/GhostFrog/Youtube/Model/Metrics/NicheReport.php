<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Metrics;

use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Niches;
use GhostFrog\Youtube\Model\Tables;
use Magento\Framework\App\ResourceConnection;

/**
 * Which niche: the plan's rule is the most outliers from small channels lately, with the fewest decent recent videos
 * on the same topics.
 */
class NicheReport
{
    /** A week of counts before the comparison means much. */
    public const DAYS_NEEDED = 7;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Config $config,
        private readonly Niches $niches
    ) {
    }

    /** @return list<array> One row per active niche, the most open first. */
    public function rows(): array
    {
        $db = $this->resource->getConnection();
        $since = gmdate('Y-m-d H:i:s', time() - $this->config->windowDays() * 86400);
        $videos = [];
        $statement = $db->query($db->select()
            ->from(['v' => $this->resource->getTableName(Tables::VIDEO)], ['yt_video_id', 'title', 'views', 'is_short'])
            ->join(['c' => $this->resource->getTableName(Tables::CHANNEL)], 'c.channel_id = v.channel_id',
                ['channel_id', 'niche_id', 'subscribers', 'channel' => 'title'])
            ->joinLeft(['s' => $this->resource->getTableName(Tables::SCORE)], 's.video_id = v.video_id', ['outlier_score'])
            ->where('c.status = ?', Tables::ACTIVE)->where('v.published_at >= ?', $since)
            ->where('v.title IS NOT NULL'));
        while ($row = $statement->fetch()) {
            $videos[(int)$row['niche_id']][] = $row;
        }
        $channels = $db->fetchAssoc($db->select()->from($this->resource->getTableName(Tables::CHANNEL), [
            'niche_id', 'channels' => 'COUNT(*)',
            'small' => new \Magento\Framework\DB\Sql\Expression(
                'SUM(subscribers IS NOT NULL AND subscribers <= ' . $this->config->smallChannel() . ')'),
        ])->where('status = ?', Tables::ACTIVE)->group('niche_id'));

        $rows = [];
        foreach ($this->niches->all(true) as $id => $niche) {
            $rows[] = ['niche' => $niche, 'channels' => (int)($channels[$id]['channels'] ?? 0),
                'small' => (int)($channels[$id]['small'] ?? 0)]
                + self::measure($videos[$id] ?? [], $this->config->outlierFrom(), $this->config->smallChannel());
        }
        usort($rows, static fn(array $a, array $b): int => [$b['score'], $b['outliers']] <=> [$a['score'], $a['outliers']]);
        return $rows;
    }

    /** One niche's figures from its recent videos. Pure, for tests. */
    public static function measure(array $videos, float $outlierFrom, int $smallChannel): array
    {
        $outliers = $decent = $top = [];
        $small = 0;
        foreach ($videos as $video) {
            $isSmall = $video['subscribers'] !== null && (int)$video['subscribers'] <= $smallChannel;
            $small += (int)$isSmall;
            $score = $video['outlier_score'] === null ? null : (float)$video['outlier_score'];
            if ($score === null || $score < 1) {
                continue;
            }
            $entry = ['channel' => (int)$video['channel_id'], 'words' => Topics::words((string)$video['title'])];
            $decent[] = $entry;
            if ($isSmall && $score >= $outlierFrom) {
                $outliers[] = $entry;
                $top[] = $video;
            }
        }
        usort($top, static fn(array $a, array $b): int => $b['outlier_score'] <=> $a['outlier_score']);
        $open = Topics::openness($outliers, $decent);
        return ['videos' => count($videos), 'small_videos' => $small, 'outliers' => count($outliers),
            'outlier_channels' => count(array_unique(array_column($outliers, 'channel'))),
            'rate' => $small > 0 ? round(100 * count($outliers) / $small, 1) : null,
            'covered' => $open['covered'], 'score' => $open['score'], 'top' => array_slice($top, 0, 3)];
    }

    /** Days from the first count to now, for real channels. */
    public function daysCollected(): float
    {
        $db = $this->resource->getConnection();
        $first = $db->fetchOne($db->select()
            ->from(['s' => $this->resource->getTableName(Tables::SNAPSHOT)], ['MIN(s.captured_at)'])
            ->join(['v' => $this->resource->getTableName(Tables::VIDEO)], 'v.video_id = s.video_id', [])
            ->join(['c' => $this->resource->getTableName(Tables::CHANNEL)], 'c.channel_id = v.channel_id', [])
            ->where('c.source <> ?', Tables::DEMO));
        return $first ? round((time() - strtotime($first . ' UTC')) / 86400, 1) : 0.0;
    }
}
