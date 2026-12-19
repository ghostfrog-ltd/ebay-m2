<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Collect;

use GhostFrog\Youtube\Model\Api\Client;
use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Niches;
use GhostFrog\Youtube\Model\Status;
use GhostFrog\Youtube\Model\Tables;
use Magento\Framework\App\ResourceConnection;

/**
 * Finds channels to follow: searches each niche's phrases for the most viewed recent videos and keeps the channels
 * behind them, smaller ones first, until the niche is full. A few searches a day, the longest unused phrase first.
 */
class Discovery
{
    private const LAST_USED = 'discovery_queries';
    /** A channel needs a back catalogue before its usual views mean anything. */
    private const MIN_VIDEOS = 10;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Client $client,
        private readonly Channels $channels,
        private readonly Niches $niches,
        private readonly Config $config,
        private readonly Status $status
    ) {
    }

    /** @return int Channels added. */
    public function run(?int $searches = null): int
    {
        $left = $searches ?? $this->config->searchesPerDay();
        $used = $this->status->get(self::LAST_USED);
        $added = 0;
        foreach (self::order($this->openNiches(), $used) as [$nicheId, $query]) {
            if ($left-- <= 0) {
                break;
            }
            $room = $this->room($nicheId);
            if ($room <= 0) {
                $left++;
                continue;
            }
            $found = $this->client->search($query, $this->config->windowDays());
            $used[$nicheId . ':' . $query] = time();
            $this->status->set(self::LAST_USED, $used);
            $new = array_values(array_diff($found, $this->known($found)));
            $rows = $new === [] ? [] : $this->client->channels($new);
            foreach (array_slice(self::suitable($rows, $this->config->minSubscribers(),
                $this->config->maxSubscribers()), 0, $room) as $channel) {
                $this->channels->store($channel, $nicheId, Tables::DISCOVERED);
                $added++;
            }
        }
        return $added;
    }

    /**
     * Every niche's phrases, longest unused first, taking the niches in turn.
     *
     * @param array<int, string[]> $queries Niche ID => phrases.
     * @param array<string, int> $used "niche:phrase" => last used time.
     * @return list<array{0: int, 1: string}>
     */
    public static function order(array $queries, array $used): array
    {
        $rows = [];
        foreach ($queries as $nicheId => $phrases) {
            usort($phrases, static fn($a, $b) => ($used["$nicheId:$a"] ?? 0) <=> ($used["$nicheId:$b"] ?? 0));
            foreach ($phrases as $turn => $phrase) {
                $rows[] = [$turn, $used["$nicheId:$phrase"] ?? 0, $nicheId, $phrase];
            }
        }
        usort($rows, static fn($a, $b) => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);
        return array_map(static fn(array $row): array => [$row[2], $row[3]], $rows);
    }

    /** Channels of a useful size with enough videos, smallest first. Hidden subscriber counts are left out. */
    public static function suitable(array $channels, int $min, int $max): array
    {
        $channels = array_filter($channels, static fn(array $c): bool => $c['subscribers'] !== null
            && $c['subscribers'] >= $min && $c['subscribers'] <= $max && $c['videos'] >= self::MIN_VIDEOS
            && $c['uploads_playlist_id'] !== null);
        usort($channels, static fn($a, $b) => $a['subscribers'] <=> $b['subscribers']);
        return $channels;
    }

    /** @return array<int, string[]> */
    private function openNiches(): array
    {
        return array_filter(array_map(static fn(array $niche): array => $niche['queries'], $this->niches->all(true)));
    }

    private function room(int $nicheId): int
    {
        $db = $this->resource->getConnection();
        return $this->config->channelsPerNiche() - (int)$db->fetchOne($db->select()
            ->from($this->resource->getTableName(Tables::CHANNEL), ['COUNT(*)'])->where('niche_id = ?', $nicheId)
            ->where('source <> ?', Tables::DEMO)->where('status IN (?)', [Tables::ACTIVE, Tables::PAUSED]));
    }

    private function known(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $db = $this->resource->getConnection();
        return $db->fetchCol($db->select()->from($this->resource->getTableName(Tables::CHANNEL), ['yt_channel_id'])
            ->where('yt_channel_id IN (?)', $ids));
    }
}
