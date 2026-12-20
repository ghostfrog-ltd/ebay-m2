<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Collect;

use GhostFrog\Youtube\Model\Api\Client;
use GhostFrog\Youtube\Model\Tables;
use InvalidArgumentException;
use Magento\Framework\App\ResourceConnection;

/** Adds channels, keeps their names and subscriber counts fresh, and marks the ones that have left YouTube. */
class Channels
{
    public function __construct(private readonly ResourceConnection $resource, private readonly Client $client)
    {
    }

    /** Adds a channel from its ID, @handle or link. Adding one we already have moves it to the area and resumes it. */
    public function add(string $reference, int $nicheId): string
    {
        $kind = self::parse($reference);
        $channel = isset($kind['id']) ? array_values($this->client->channels([$kind['id']]))[0] ?? null
            : $this->client->channelByHandle($kind['handle']);
        if ($channel === null) {
            throw new InvalidArgumentException('YouTube has no channel called "' . trim($reference) . '".');
        }
        $this->store($channel, $nicheId, Tables::SEED);
        return $channel['title'];
    }

    /** @return array{id: string}|array{handle: string} */
    public static function parse(string $reference): array
    {
        $reference = trim($reference);
        if (preg_match('~(?:^|/channel/)(UC[\w-]{22})(?:$|[/?#])~', $reference, $match)) {
            return ['id' => $match[1]];
        }
        if (preg_match('~(?:^|youtube\.com/)@([\w.\-·]+)~u', $reference, $match)) {
            return ['handle' => $match[1]];
        }
        if (preg_match('~^[\w.\-]+$~', $reference)) {
            return ['handle' => $reference];
        }
        throw new InvalidArgumentException('Enter a channel ID, an @handle or a channel link.');
    }

    public function store(array $channel, int $nicheId, string $source): void
    {
        $this->resource->getConnection()->insertOnDuplicate($this->table(), [
            'yt_channel_id' => $channel['yt_channel_id'], 'niche_id' => $nicheId, 'title' => $channel['title'],
            'subscribers' => $channel['subscribers'], 'uploads_playlist_id' => $channel['uploads_playlist_id'],
            'source' => $source, 'status' => Tables::ACTIVE, 'last_checked_at' => gmdate('Y-m-d H:i:s'),
        ], ['niche_id', 'title', 'subscribers', 'uploads_playlist_id', 'source', 'status', 'last_checked_at']);
    }

    /** @return int Channels refreshed. */
    public function refresh(): int
    {
        $db = $this->resource->getConnection();
        $ids = $db->fetchPairs($db->select()->from($this->table(), ['yt_channel_id', 'channel_id'])
            ->where('status = ?', Tables::ACTIVE)->where('source <> ?', Tables::DEMO)->order('last_checked_at ASC'));
        $done = 0;
        foreach (array_chunk($ids, Client::BATCH, true) as $batch) {
            $found = $this->client->channels(array_keys($batch));
            foreach ($batch as $ytId => $id) {
                if (!isset($found[$ytId])) {
                    $this->setStatus([(int)$id], Tables::GONE);
                    continue;
                }
                $db->update($this->table(), ['title' => $found[$ytId]['title'],
                    'subscribers' => $found[$ytId]['subscribers'],
                    'uploads_playlist_id' => $found[$ytId]['uploads_playlist_id'],
                    'last_checked_at' => gmdate('Y-m-d H:i:s')], ['channel_id = ?' => $id]);
                $done++;
            }
        }
        return $done;
    }

    /** Excluding a channel, or finding it gone, also removes what we hold about it. */
    public function setStatus(array $ids, string $status): int
    {
        $ids = array_filter(array_map('intval', $ids));
        if ($ids === [] || !in_array($status, [Tables::ACTIVE, Tables::PAUSED, Tables::EXCLUDED, Tables::GONE], true)) {
            return 0;
        }
        $db = $this->resource->getConnection();
        if ($status === Tables::EXCLUDED || $status === Tables::GONE) {
            $db->delete($this->resource->getTableName(Tables::VIDEO), ['channel_id IN (?)' => $ids]);
            $db->delete($this->resource->getTableName(Tables::POPULAR), ['yt_channel_id IN (?)' => $db->fetchCol(
                $db->select()->from($this->table(), ['yt_channel_id'])->where('channel_id IN (?)', $ids))]);
        }
        return $db->update($this->table(), ['status' => $status]
            + ($status === Tables::GONE ? ['title' => null, 'subscribers' => null] : []), ['channel_id IN (?)' => $ids]);
    }

    private function table(): string
    {
        return $this->resource->getTableName(Tables::CHANNEL);
    }
}
