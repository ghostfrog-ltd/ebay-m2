<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Setup\Patch\Data;

use GhostFrog\Ebay\Model\ResourceModel\Listing;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Sales rejected as ended_price_unverified because the seller revised the listing, Best Offer was enabled
 * with no offers, or several units sold now have a usable price. Clearing the check time lets the
 * final-price queue check them again while eBay still holds them (90 days after the end).
 */
class RecheckUnverifiedSales implements DataPatchInterface
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function apply(): self
    {
        $this->resource->getConnection()->update(
            $this->resource->getTableName(Listing::TABLE),
            ['backfill_checked_at' => null],
            [
                "status = 'ended'" => null,
                "backfill_last_reason = 'ended_price_unverified'" => null,
                '(final_price IS NULL OR final_price <= 0)' => null,
                'end_time >= UTC_TIMESTAMP() - INTERVAL 90 DAY' => null,
            ]
        );
        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
