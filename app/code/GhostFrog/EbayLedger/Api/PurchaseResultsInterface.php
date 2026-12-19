<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Api;

/**
 * What really happened to items you bought on eBay: what each cost, where it is and what it sold for, as Ledger
 * has it. For modules such as GhostFrog_EbayLive that must not query Ledger's tables directly.
 */
interface PurchaseResultsInterface
{
    /**
     * Each unit has: stock_unit_id, reference, status (StockUnit\Status), cancelled (eBay's order was cancelled),
     * purchased_at, received_at, item_price, cost (all you paid, less refunds), other_costs (entered under My Costs),
     * sold_for (what buyers paid, less refunds), paid_out and owed (what eBay has paid you for its sales and still
     * has to, after fees), stock (cost of what is not sold yet), profit (null until something sells or it is closed)
     * and last_sold_at. Money is in GBP. A cancelled unit has no costs.
     *
     * @param string[] $itemIds eBay item IDs
     * @return array<string, list<array<string, mixed>>> Units by item ID; items never bought are left out.
     */
    public function byItemIds(array $itemIds): array;

    /**
     * The time (UTC) up to which every buying account's purchases have been imported: an item bought before it is
     * in Ledger. Null when there is no connected account, or one has never been imported.
     */
    public function purchasesKnownUntil(): ?string;
}
