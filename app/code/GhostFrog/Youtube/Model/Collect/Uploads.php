<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Collect;

use GhostFrog\Youtube\Model\Api\Client;
use GhostFrog\Youtube\Model\Tables;
use Magento\Framework\App\ResourceConnection;

/** Reads each channel's uploads playlist for new videos: two pages the first time, then one. */
class Uploads
{
    private const FIRST_PAGES = 2;

    public function __construct(private readonly ResourceConnection $resource, private readonly Client $client)
    {
    }

    /** @return int New videos. */
    public function poll(): int
    {
        $db = $this->resource->getConnection();
        $channels = $this->resource->getTableName(Tables::CHANNEL);
        $videos = $this->resource->getTableName(Tables::VIDEO);
        $added = 0;
        foreach ($db->fetchAll($db->select()->from($channels, ['channel_id', 'uploads_playlist_id', 'last_polled_at'])
            ->where('status = ?', Tables::ACTIVE)->where('source <> ?', Tables::DEMO)
            ->where('uploads_playlist_id IS NOT NULL')->order('last_polled_at ASC')) as $channel) {
            $page = null;
            for ($i = 0; $i < ($channel['last_polled_at'] === null ? self::FIRST_PAGES : 1); $i++) {
                $result = $this->client->uploads((string)$channel['uploads_playlist_id'], $page);
                $rows = [];
                foreach ($result['videos'] as $ytId => $published) {
                    $rows[] = ['yt_video_id' => $ytId, 'channel_id' => (int)$channel['channel_id'],
                        'published_at' => $published];
                }
                if ($rows !== []) {
                    $added += $db->insertArray($videos, array_keys($rows[0]), $rows,
                        \Magento\Framework\DB\Adapter\AdapterInterface::INSERT_IGNORE);
                }
                $page = $result['next'];
                if ($page === null) {
                    break;
                }
            }
            $db->update($channels, ['last_polled_at' => gmdate('Y-m-d H:i:s')],
                ['channel_id = ?' => $channel['channel_id']]);
        }
        return $added;
    }
}
