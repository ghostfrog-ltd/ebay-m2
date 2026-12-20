<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Collect;

use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Tables;
use Magento\Framework\App\ResourceConnection;

/**
 * YouTube's storage rule: what its API returned is refreshed or deleted within 30 days. Normal refreshing covers
 * that; this removes whatever was not refreshed (paused channels, a key that stopped working) and old snapshots.
 */
class Purge
{
    private const STALE_DAYS = 28;

    public function __construct(private readonly ResourceConnection $resource, private readonly Config $config)
    {
    }

    /** @return int Rows removed or blanked. */
    public function run(): int
    {
        $db = $this->resource->getConnection();
        $channels = $this->resource->getTableName(Tables::CHANNEL);
        $real = $db->select()->from($channels, ['channel_id'])->where('source <> ?', Tables::DEMO);
        $stale = gmdate('Y-m-d H:i:s', time() - self::STALE_DAYS * 86400);
        $done = $db->delete($this->resource->getTableName(Tables::VIDEO), [
            'COALESCE(last_refreshed_at, created_at) < ?' => $stale, "channel_id IN ($real)"]);
        $done += $db->delete($this->resource->getTableName(Tables::POPULAR), [$db->quoteInto('last_refreshed_at < ?', $stale)
            . $db->quoteInto(' OR published_at < ?', gmdate('Y-m-d H:i:s', time() - Popular::DAYS * 86400))]);
        $done += $db->update($channels, ['title' => null, 'subscribers' => null], [
            'last_checked_at < ?' => $stale, 'source <> ?' => Tables::DEMO,
            '(title IS NOT NULL OR subscribers IS NOT NULL)']);
        $done += $db->delete($this->resource->getTableName(Tables::SNAPSHOT), [
            'captured_at < ?' => gmdate('Y-m-d H:i:s', time() - $this->config->keepDays() * 86400)]);
        return $done;
    }
}
