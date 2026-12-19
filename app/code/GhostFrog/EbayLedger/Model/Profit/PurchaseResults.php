<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Model\Profit;

use GhostFrog\EbayLedger\Api\PurchaseResultsInterface;
use GhostFrog\EbayLedger\Model\Account;
use GhostFrog\EbayLedger\Model\StockUnit\Store;
use Magento\Framework\App\ResourceConnection;

/** Built on the Profit Dashboard's own report, so an item's profit is the same wherever it is shown. */
class PurchaseResults implements PurchaseResultsInterface
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Report $report
    ) {
    }

    public function byItemIds(array $itemIds): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('strval', $itemIds))));
        if ($itemIds === []) {
            return [];
        }
        $db = $this->resource->getConnection();
        $bought = $db->fetchAssoc($db->select()->from($this->resource->getTableName(Store::TABLE),
            ['stock_unit_id', 'ebay_item_id', 'item_price', 'ebay_order_status'])->where('ebay_item_id IN (?)', $itemIds));
        if ($bought === []) {
            return [];
        }
        $unitCosts = $db->fetchPairs($db->select()
            ->from($this->resource->getTableName('ghostfrog_ebayledger_cost'), ['stock_unit_id', 'SUM(amount)'])
            ->where('ledger_product_id IS NULL')->where('stock_unit_id IN (?)', array_keys($bought))
            ->group('stock_unit_id'));
        $products = $this->report->products();
        $byUnit = [];
        foreach ($products as $product) {
            $byUnit[(int)$product['stock_unit_id']][] = $product;
        }
        $results = [];
        foreach ($this->report->units($products) as $unit) {
            $id = (int)$unit['stock_unit_id'];
            if (isset($bought[$id])) {
                $results[(string)$bought[$id]['ebay_item_id']][] = self::result($unit + $bought[$id],
                    $byUnit[$id] ?? [], (float)($unitCosts[$id] ?? 0), gmdate('Y-m-d H:i:s'));
            }
        }
        return $results;
    }

    public function purchasesKnownUntil(): ?string
    {
        $db = $this->resource->getConnection();
        $times = $db->fetchCol($db->select()->from($this->resource->getTableName('ghostfrog_ebayledger_account'),
            ['purchases_imported_at'])->where('enabled = 1')->where('refresh_token IS NOT NULL')
            ->where('role IN (?)', [Account::ROLE_BUYER, Account::ROLE_BOTH]));
        return $times === [] || in_array(null, $times, true) ? null : min($times);
    }

    /**
     * One unit's money. Pure, for tests.
     *
     * @param array $unit A row from Report::units() with item_price and ebay_order_status.
     * @param list<array> $products Its rows from Report::products().
     * @param float $unitCosts Costs entered against the unit itself.
     */
    public static function result(array $unit, array $products, float $unitCosts, string $nowUtc): array
    {
        $cancelled = in_array($unit['ebay_order_status'], Store::CANCELLED, true);
        $result = [
            'stock_unit_id' => (int)$unit['stock_unit_id'],
            'reference' => $unit['reference'],
            'status' => $unit['status'],
            'cancelled' => $cancelled,
            'purchased_at' => $unit['purchased_at'],
            'received_at' => $unit['received_at'],
            'item_price' => (float)$unit['item_price'],
            'cost' => 0.0, 'other_costs' => 0.0, 'sold_for' => 0.0, 'paid_out' => 0.0, 'owed' => 0.0, 'stock' => 0.0,
            'profit' => null,
            'last_sold_at' => $unit['last_sold_at'],
        ];
        if ($cancelled) {
            return $result;
        }
        $result['cost'] = round((float)$unit['total_cost'] - (float)$unit['refund_amount'], 2);
        $result['other_costs'] = $unitCosts;
        $result['profit'] = $unit['profit'];
        $result['stock'] = (float)$unit['unsold_cost'];
        $sold = 0;
        foreach ($products as $product) {
            $entered = (float)$product['postage_cost'] + (float)$product['packaging'] + (float)$product['other_costs'];
            $result['other_costs'] += $entered;
            if (!$product['sold']) {
                $result['stock'] += $entered;
                continue;
            }
            ++$sold;
            $result['sold_for'] += (float)$product['income'];
            $paid = $product['payout_at'] !== null && $product['payout_at'] <= $nowUtc;
            $result[$paid ? 'paid_out' : 'owed'] += (float)$product['income'] - (float)$product['ebay_fees']
                - (float)$product['label_fees'];
        }
        if ($products !== [] && $sold === 0 && $unit['profit'] === null) {
            // Nothing has sold, so what was spent on the unit is still in it; the report counts it once one does.
            $result['stock'] += $unitCosts;
        }
        foreach (['other_costs', 'sold_for', 'paid_out', 'owed', 'stock'] as $key) {
            $result[$key] = round($result[$key], 2);
        }
        return $result;
    }
}
