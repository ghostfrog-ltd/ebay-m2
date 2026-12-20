<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Collect;

use GhostFrog\Youtube\Model\Api\Client;
use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Niches;
use GhostFrog\Youtube\Model\Tables;
use Magento\Framework\App\ResourceConnection;

/**
 * Follows the smaller channels behind the popular videos, so their other videos can show what is usual for them. Big
 * ones say little about a topic. Each area has a set number of places. When it is full, channels with nothing popular
 * lately make way for new ones.
 */
class Discovery
{
    /** A channel needs a back catalogue before its usual views mean anything. */
    private const MIN_VIDEOS = 10;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Client $client,
        private readonly Channels $channels,
        private readonly Niches $niches,
        private readonly Config $config
    ) {
    }

    /** @return int Channels added. */
    public function run(): int
    {
        $added = 0;
        foreach (array_keys($this->niches->all(true)) as $nicheId) {
            $ids = $this->newcomers($nicheId);
            $found = $ids === [] ? [] : self::suitable($this->client->channels($ids));
            $room = $this->room($nicheId);
            if (count($found) > $room) {
                $room += $this->makeWay($nicheId, count($found) - $room);
            }
            foreach (array_slice($found, 0, max(0, $room)) as $channel) {
                $this->channels->store($channel, $nicheId, Tables::DISCOVERED);
                $added++;
            }
        }
        return $added;
    }

    /** Channels with enough videos, smallest first. */
    public static function suitable(array $channels): array
    {
        $channels = array_filter($channels, static fn(array $c): bool => $c['videos'] >= self::MIN_VIDEOS
            && $c['uploads_playlist_id'] !== null);
        usort($channels, static fn($a, $b) => $a['subscribers'] <=> $b['subscribers']);
        return $channels;
    }

    /** @return string[] YouTube IDs of channels with popular videos that we do not know yet, the most watched first. */
    private function newcomers(int $nicheId): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchCol($db->select()->from(['p' => $this->resource->getTableName(Tables::POPULAR)], ['yt_channel_id'])
            ->joinLeft(['c' => $this->resource->getTableName(Tables::CHANNEL)], 'c.yt_channel_id = p.yt_channel_id', [])
            ->where('p.niche_id = ?', $nicheId)->where('c.channel_id IS NULL')
            ->where('p.subscribers >= ?', $this->config->minSubscribers())
            ->where('p.subscribers <= ?', $this->config->maxSubscribers())
            ->group('p.yt_channel_id')->order('MAX(p.views) DESC')->limit(Client::BATCH));
    }

    private function room(int $nicheId): int
    {
        $db = $this->resource->getConnection();
        return $this->config->channelsPerNiche() - (int)$db->fetchOne($db->select()
            ->from($this->resource->getTableName(Tables::CHANNEL), ['COUNT(*)'])->where('niche_id = ?', $nicheId)
            ->where('source <> ?', Tables::DEMO)->where('status IN (?)', [Tables::ACTIVE, Tables::PAUSED]));
    }

    /** Lets go of channels found here, longest followed first. Ones added by hand or paused stay. @return int How many went. */
    private function makeWay(int $nicheId, int $wanted): int
    {
        $db = $this->resource->getConnection();
        $channels = $this->resource->getTableName(Tables::CHANNEL);
        $ids = $db->fetchCol($db->select()->from(['c' => $channels], ['channel_id'])
            ->joinLeft(['p' => $this->resource->getTableName(Tables::POPULAR)], 'p.yt_channel_id = c.yt_channel_id', [])
            ->where('p.popular_id IS NULL')->where('c.niche_id = ?', $nicheId)
            ->where('c.source = ?', Tables::DISCOVERED)->where('c.status = ?', Tables::ACTIVE)
            ->where('c.created_at < ?', gmdate('Y-m-d H:i:s', time() - Popular::DAYS * 86400))
            ->order('c.created_at ASC')->limit($wanted));
        return $ids === [] ? 0 : $db->delete($channels, ['channel_id IN (?)' => $ids]);
    }
}
