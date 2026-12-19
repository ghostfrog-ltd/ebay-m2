<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;

/** Reads scored videos with their channel. */
class Videos
{
    private const RISING_DAYS = 7;

    public function __construct(private readonly ResourceConnection $resource, private readonly Config $config)
    {
    }

    /** The niche's biggest outliers from channels of any size, small ones first at equal scores. */
    public function outliers(int $nicheId, int $limit): array
    {
        return $this->resource->getConnection()->fetchAll($this->select()->where('c.niche_id = ?', $nicheId)
            ->where('v.published_at >= ?', gmdate('Y-m-d H:i:s', time() - $this->config->windowDays() * 86400))
            ->where('s.outlier_score >= ?', $this->config->outlierFrom())
            ->order(['s.outlier_score DESC', 'c.subscribers ASC'])->limit($limit));
    }

    public function rising(int $nicheId, int $limit): array
    {
        return $this->resource->getConnection()->fetchAll($this->select()->where('c.niche_id = ?', $nicheId)
            ->where('v.published_at >= ?', self::risingSince())->where('s.velocity_48h > 0')
            ->order('s.velocity_48h DESC')->limit($limit));
    }

    /** @return array<string, array> Keyed by YouTube video ID. Ones we no longer hold are missing. */
    public function byYoutubeId(array $ids): array
    {
        return $ids === [] ? [] : array_column($this->resource->getConnection()->fetchAll(
            $this->select()->where('v.yt_video_id IN (?)', $ids)), null, 'yt_video_id');
    }

    public static function risingSince(): string
    {
        return gmdate('Y-m-d H:i:s', time() - self::RISING_DAYS * 86400);
    }

    public static function url(string $ytVideoId): string
    {
        return 'https://www.youtube.com/watch?v=' . rawurlencode($ytVideoId);
    }

    private function select(): Select
    {
        return $this->resource->getConnection()->select()
            ->from(['v' => $this->resource->getTableName(Tables::VIDEO)])
            ->join(['c' => $this->resource->getTableName(Tables::CHANNEL)], 'c.channel_id = v.channel_id',
                ['niche_id', 'subscribers', 'source', 'channel_title' => 'title'])
            ->joinLeft(['s' => $this->resource->getTableName(Tables::SCORE)], 's.video_id = v.video_id',
                ['outlier_score', 'velocity_48h', 'engagement_rate'])
            ->where('c.status = ?', Tables::ACTIVE)->where('v.title IS NOT NULL');
    }
}
