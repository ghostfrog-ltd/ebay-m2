<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Model\Sale;

use GhostFrog\EbayLedger\Model\Product\Creator;
use GhostFrog\EbayLedger\Model\StockUnit\Store as Units;
use Magento\Framework\App\ResourceConnection;

/** Sales Ledger could not match to an item by SKU, and the items they could be. */
class Unmatched
{
    /** A choice for a whole item that was never planned: this and its stock unit ID. */
    public const UNIT = 'unit:';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** @return list<array> Sale lines, newest first, each with the item it most likely is in suggested (or null). */
    public function sales(): array
    {
        $db = $this->resource->getConnection();
        $sales = $db->fetchAll($db->select()->from($this->resource->getTableName(Store::TABLE),
            ['sale_line_id', 'ebay_order_id', 'ebay_item_id', 'title', 'quantity', 'line_price', 'postage', 'refunded', 'sold_at'])
            ->where('match_status = ?', 'unmatched')->where('cancelled = 0')->order('sold_at DESC'));
        $choices = $sales === [] ? [] : $this->choices();
        foreach ($sales as &$sale) {
            $sale['suggested'] = (int)$sale['quantity'] === 1
                ? Suggestion::best((string)$sale['title'], (string)$sale['sold_at'], $choices) : null;
        }
        return $sales;
    }

    /** @return list<array{value: string, label: string, title: string, reference: string, purchased_at: string}> Products for sale, then items never planned. */
    public function choices(): array
    {
        $db = $this->resource->getConnection();
        $products = $this->resource->getTableName(Creator::TABLE);
        $units = $this->resource->getTableName(Units::TABLE);
        $claimed = $db->select()->from($this->resource->getTableName(Store::TABLE), ['ledger_product_id'])
            ->where('match_status IN (?)', ['matched', 'linked'])->where('ledger_product_id IS NOT NULL');
        $choices = [];
        foreach ($db->fetchAll($db->select()->from(['p' => $products], ['ledger_product_id', 'sku', 'part_name', 'line_number', 'planned_price'])
            ->join(['u' => $units], 'u.stock_unit_id = p.stock_unit_id', ['title', 'purchased_at'])
            ->where('p.status = ?', 'active')->where('p.ledger_product_id NOT IN (?)', $claimed)->order('p.sku')) as $row) {
            $choices[] = [
                'value' => (string)$row['ledger_product_id'],
                'label' => sprintf('%s – %s (%s), planned £%s', $row['sku'], $row['part_name'], $row['title'],
                    number_format((float)$row['planned_price'], 2)),
                'title' => (int)$row['line_number'] === 0 ? $row['title'] : $row['part_name'] . ' ' . $row['title'],
                'reference' => $row['sku'],
                'purchased_at' => $row['purchased_at'],
            ];
        }
        $planned = $db->select()->from($products, ['stock_unit_id'])->where('status <> ?', 'replaced');
        foreach ($db->fetchAll($db->select()->from($units, ['stock_unit_id', 'reference', 'title', 'purchased_at'])
            ->where('status NOT IN (?)', SoldWhole::GONE)->where('ebay_order_status IS NULL OR ebay_order_status NOT IN (?)', Units::CANCELLED)
            ->where('stock_unit_id NOT IN (?)', $planned)->order('stock_unit_id DESC')) as $row) {
            $choices[] = [
                'value' => self::UNIT . $row['stock_unit_id'],
                'label' => sprintf('%s – %s, sold whole', $row['reference'], $row['title']),
                'title' => $row['title'],
                'reference' => $row['reference'],
                'purchased_at' => $row['purchased_at'],
            ];
        }
        return $choices;
    }
}
