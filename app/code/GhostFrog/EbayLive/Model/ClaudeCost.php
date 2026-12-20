<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model;

use GhostFrog\EbayShadow\Model\Review\Spend;
use Magento\Framework\App\ResourceConnection;

/**
 * What Claude's checks for Live have cost since it started, in pounds. An item counts in full even when a Shadow
 * asked about it first, as Live would otherwise have had to. The pot is not charged: the API credit pays for it.
 */
class ClaudeCost
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Settings $settings,
        private readonly Spend $spend
    ) {
    }

    /** @return array{items: int, cost: float} */
    public function total(): array
    {
        $db = $this->resource->getConnection();
        $spent = $this->spend->forListings(array_map('intval', $db->fetchCol($db->select()
            ->from($this->resource->getTableName(Picks::TABLE), ['listing_id'])->where('claude_checked = 1'))));
        return ['items' => $spent['listings'], 'cost' => round($spent['usd'] / $this->settings->dollarsPerPound(), 2)];
    }

    /** The cost and what is left of the profit, in words. Pure, for tests. */
    public static function line(int $items, string $cost, string $profitAfter): string
    {
        return $items === 0 ? 'Claude has not checked anything for Live yet.'
            : sprintf('Claude has checked %d item%s for Live, costing about %s of your API credit. Profit after that: %s.',
                $items, $items === 1 ? '' : 's', $cost, $profitAfter);
    }
}
