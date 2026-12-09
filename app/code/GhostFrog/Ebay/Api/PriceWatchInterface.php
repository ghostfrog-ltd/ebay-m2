<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Api;

/**
 * Asks core's price refresh to keep checking listings that are not in the Opportunities index, on the same
 * schedule as an opportunity (auctions only in their last hour). For GhostFrog_EbayShadow's own list.
 */
interface PriceWatchInterface
{
    /**
     * Replaces the watched set with these listing IDs. An empty list stops watching everything.
     *
     * @param list<int> $listingIds
     */
    public function replace(array $listingIds): void;
}
