<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Model\Sale;

use GhostFrog\EbayLedger\Model\Product\Creator;
use GhostFrog\EbayLedger\Model\SellPlan\Plans;
use GhostFrog\EbayLedger\Model\StockUnit\Status;
use GhostFrog\EbayLedger\Model\StockUnit\Store as Units;
use InvalidArgumentException;
use Magento\Framework\App\ResourceConnection;

/**
 * Links a sale to an item you sold in one piece without planning it first. The plan and product the rest of Ledger
 * works from are made now, at the price it sold for.
 */
class SoldWhole
{
    /** Units that cannot be sold whole: already sold, or no longer yours. */
    public const GONE = [Status::SOLD, Status::PARTLY_SOLD, Status::RETURNED_TO_SELLER, Status::WRITTEN_OFF];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Plans $plans,
        private readonly Creator $creator,
        private readonly Store $sales
    ) {
    }

    /** @return string The eBay order ID, to sync. */
    public function link(int $saleLineId, int $unitId): string
    {
        $db = $this->resource->getConnection();
        $line = $db->fetchRow($db->select()->from($this->resource->getTableName(Store::TABLE))->where('sale_line_id = ?', $saleLineId));
        if (!$line || $line['magento_order_id'] !== null || in_array($line['match_status'], ['matched', 'linked'], true)) {
            throw new InvalidArgumentException('This sale is already linked to an item.');
        }
        if ((int)$line['quantity'] !== 1 || $line['cancelled']) {
            throw new InvalidArgumentException('Only a sale of one item that was not cancelled can be linked to a stock unit.');
        }
        $unit = $db->fetchRow($db->select()->from($this->resource->getTableName(Units::TABLE))->where('stock_unit_id = ?', $unitId));
        if (!$unit || in_array($unit['status'], self::GONE, true)) {
            throw new InvalidArgumentException('Choose an item you still have.');
        }
        if ($this->creator->active($unitId) !== []) {
            throw new InvalidArgumentException(sprintf('%s already has products. Choose the one that sold.', $unit['reference']));
        }
        $this->plans->confirmSoldWhole($unit, (float)$line['line_price']);
        $this->creator->create($unit, $this->plans->latest($unitId, 'confirmed') ?? []);
        return $this->sales->link($saleLineId, (int)$this->creator->active($unitId)[0]['ledger_product_id']);
    }
}
