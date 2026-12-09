<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\PriceRefresh;

use GhostFrog\Ebay\Api\PriceWatchInterface;
use Magento\Framework\App\ResourceConnection;

/** Listings other modules want price-checked although they are not opportunities. */
final class Watch implements PriceWatchInterface
{
    public const TABLE = 'ghostfrog_ebay_price_watch';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function replace(array $listingIds): void
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $ids = array_values(array_unique(array_map('intval', $listingIds)));
        $db->beginTransaction();
        try {
            $db->delete($table, $ids === [] ? '' : ['listing_id NOT IN (?)' => $ids]);
            if ($ids !== []) {
                $db->insertOnDuplicate($table, array_map(static fn(int $id): array => ['listing_id' => $id], $ids),
                    ['listing_id']);
            }
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
