<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\ShadowList;

use Magento\Framework\App\ResourceConnection;

/** Reads the Shadow List: the auctions shadow looks at. */
class Reader
{
    public const TABLE = 'ghostfrog_ebayshadow_list';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** @return list<int> Listings on the list whose auction ends in the window. */
    public function idsEndingBetween(string $fromUtc, string $untilUtc): array
    {
        $db = $this->resource->getConnection();
        return array_map('intval', $db->fetchCol($db->select()
            ->from($this->resource->getTableName(self::TABLE), ['listing_id'])
            ->where('end_time >= ?', $fromUtc)->where('end_time <= ?', $untilUtc)
            ->order('end_time ASC')));
    }
}
