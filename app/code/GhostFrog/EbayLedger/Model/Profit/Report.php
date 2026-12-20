<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Model\Profit;

use GhostFrog\EbayLedger\Model\Finance\Payouts;
use GhostFrog\EbayLedger\Model\StockUnit\Store;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;

/**
 * Everything the Profit Dashboard and its CSV show, from Ledger's own tables and the Magento orders it made.
 */
class Report
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** @return list<array> One row per product made from a stock unit, with its sale, fees, costs and profit. */
    public function products(): array
    {
        $db = $this->resource->getConnection();
        $t = fn(string $name) => $this->resource->getTableName($name);
        $sale = $db->select()->from(['s' => $t('ghostfrog_ebayledger_sale_line')], [
            'ledger_product_id', 'sold_at' => 'MAX(s.sold_at)', 'sale_price' => 'SUM(s.line_price)',
            'postage_charged' => 'SUM(s.postage)', 'refunded' => 'SUM(s.refunded)', 'sale_account_id' => 'MAX(s.account_id)',
            'ebay_order_id' => 'MAX(s.ebay_order_id)',
        ])->where('s.match_status IN (?)', ['matched', 'linked'])->where('s.cancelled = 0')
            ->where('s.ledger_product_id IS NOT NULL')->group('s.ledger_product_id');
        $fees = $db->select()->from(['f' => $t('ghostfrog_ebayledger_fee')], [
            'ledger_product_id',
            'ebay_fees' => "SUM(CASE WHEN f.fee_type <> 'SHIPPING_LABEL' AND f.transaction_type <> 'SHIPPING_LABEL' THEN f.amount ELSE 0 END)",
            'label_fees' => "SUM(CASE WHEN f.fee_type = 'SHIPPING_LABEL' OR f.transaction_type = 'SHIPPING_LABEL' THEN f.amount ELSE 0 END)",
        ])->where('f.ledger_product_id IS NOT NULL')->group('f.ledger_product_id');
        $costs = $db->select()->from(['c' => $t('ghostfrog_ebayledger_cost')], [
            'ledger_product_id',
            'postage_cost' => "SUM(CASE WHEN c.cost_type = 'postage' THEN c.amount ELSE 0 END)",
            'packaging' => "SUM(CASE WHEN c.cost_type = 'packaging' THEN c.amount ELSE 0 END)",
            'other_costs' => "SUM(CASE WHEN c.cost_type IN ('repair', 'other') THEN c.amount ELSE 0 END)",
        ])->where('c.ledger_product_id IS NOT NULL')->group('c.ledger_product_id');
        $payouts = $this->payoutDates();

        $rows = $db->fetchAll($db->select()->from(['p' => $t('ghostfrog_ebayledger_product')],
            ['ledger_product_id', 'stock_unit_id', 'sku', 'part_name', 'planned_price', 'allocated_cost', 'status', 'created_at'])
            ->join(['u' => $t('ghostfrog_ebayledger_stock_unit')], 'u.stock_unit_id = p.stock_unit_id',
                ['reference', 'title', 'model_key', 'account_id'])
            ->joinLeft(['s' => $sale], 's.ledger_product_id = p.ledger_product_id',
                ['sold_at', 'sale_price', 'postage_charged', 'refunded', 'sale_account_id', 'ebay_order_id'])
            ->joinLeft(['f' => $fees], 'f.ledger_product_id = p.ledger_product_id', ['ebay_fees', 'label_fees'])
            ->joinLeft(['c' => $costs], 'c.ledger_product_id = p.ledger_product_id', ['postage_cost', 'packaging', 'other_costs'])
            ->where('p.status <> ?', 'replaced')->order(['s.sold_at DESC', 'p.sku']));
        foreach ($rows as &$row) {
            $row['payout_at'] = $payouts[(string)$row['ebay_order_id']] ?? null;
            $row['sold'] = in_array($row['status'], ['sold', 'refunded'], true) && $row['sold_at'] !== null;
            $row += $row['sold'] ? Calculator::product($row) : ['income' => null, 'postage_total' => null, 'costs' => null, 'profit' => null];
        }
        return $rows;
    }

    /** @return array<string, string> eBay order ID => when eBay paid you for it. */
    private function payoutDates(): array
    {
        $db = $this->resource->getConnection();
        $refunds = $db->select()->from($this->resource->getTableName('ghostfrog_ebayledger_sale_line'),
            ['ebay_order_id', 'account_id' => 'MAX(account_id)', 'refunded' => 'SUM(refunded)'])->group('ebay_order_id');
        return Payouts::dates(
            $db->fetchAll($db->select()->from(['c' => $this->resource->getTableName('ghostfrog_ebayledger_sale_payout')],
                ['ebay_order_id', 'payout_id', 'booked_at', 'net_amount' => new Expression('c.net_amount - r.refunded')])
                ->join(['r' => $refunds], 'r.ebay_order_id = c.ebay_order_id', ['account_id'])),
            $db->fetchAll($db->select()->from($this->resource->getTableName('ghostfrog_ebayledger_payout'),
                ['payout_id', 'account_id', 'amount', 'status', 'payout_at']))
        );
    }

    /**
     * @return list<array> One row per stock unit: its money from Calculator::unit(), and days from buying it to
     *     selling it and from selling it to being paid.
     */
    public function units(array $products): array
    {
        $db = $this->resource->getConnection();
        $t = fn(string $name) => $this->resource->getTableName($name);
        $unitCosts = $db->fetchPairs($db->select()->from($t('ghostfrog_ebayledger_cost'), ['stock_unit_id', 'SUM(amount)'])
            ->where('ledger_product_id IS NULL')->group('stock_unit_id'));
        $byUnit = [];
        foreach ($products as $product) {
            $byUnit[(int)$product['stock_unit_id']][] = $product;
        }
        $units = $db->fetchAll($db->select()->from($t('ghostfrog_ebayledger_stock_unit'), [
            'stock_unit_id', 'reference', 'title', 'account_id', 'model_key', 'status', 'total_cost', 'refund_amount',
            'purchased_at', 'received_at', 'predicted_grade', 'actual_grade', 'ebay_order_status',
        ])->order('stock_unit_id DESC'));
        foreach ($units as &$unit) {
            $id = (int)$unit['stock_unit_id'];
            $products = $byUnit[$id] ?? [];
            $sold = array_filter($products, static fn(array $product): bool => $product['sold']);
            $day = static fn(?string $time): ?string => $time === null ? null : substr($time, 0, 10);
            $unit += Calculator::unit($unit, $products, (float)($unitCosts[$id] ?? 0));
            $unit['cancelled'] = in_array($unit['ebay_order_status'], Store::CANCELLED, true);
            $unit['days_to_sell'] = Calculator::average(array_map(static fn(array $product): ?float =>
                Calculator::days($day($unit['purchased_at']), $day($product['sold_at'])), $sold));
            $unit['days_to_payout'] = Calculator::average(array_map(static fn(array $product): ?float =>
                Calculator::days($day($product['sold_at']), $day($product['payout_at'])), $sold));
            $unit['last_sold_at'] = $sold === [] ? null : max(array_column($sold, 'sold_at'));
            $unit['payout_at'] = $sold === [] || in_array(null, array_column($sold, 'payout_at'), true) ? null
                : max(array_column($sold, 'payout_at'));
        }
        return $units;
    }

    /** Totals by month sold, model and account. */
    public function totals(array $products, array $units): array
    {
        $db = $this->resource->getConnection();
        return self::group($products, $units, $db->fetchPairs($db->select()
            ->from($this->resource->getTableName('ghostfrog_ebayledger_account'), ['account_id', 'label'])));
    }

    /**
     * Each group's profits add up to the units' profits exactly: what is not in a product's own profit (costs entered
     * against the whole unit, or a unit returned or written off) goes in the month the unit first sold or was closed.
     * Pure, for tests.
     *
     * @param array<int, string> $accounts Account ID => label.
     */
    public static function group(array $products, array $units, array $accounts): array
    {
        $totals = ['month' => [], 'model' => [], 'account' => []];
        $add = static function (string $date, ?string $model, int $account, float $income, float $profit, int $sales) use (&$totals, $accounts): void {
            foreach (['month' => substr($date, 0, 7), 'model' => $model ?: 'unknown', 'account' => $accounts[$account] ?? 'unknown'] as $by => $key) {
                $totals[$by][$key] ??= ['income' => 0.0, 'profit' => 0.0, 'sales' => 0];
                $totals[$by][$key]['income'] = round($totals[$by][$key]['income'] + $income, 2);
                $totals[$by][$key]['profit'] = round($totals[$by][$key]['profit'] + $profit, 2);
                $totals[$by][$key]['sales'] += $sales;
            }
        };
        $sold = [];
        foreach ($products as $product) {
            if ($product['sold']) {
                $sold[(int)$product['stock_unit_id']][] = $product;
            }
        }
        foreach ($units as $unit) {
            if ($unit['profit'] === null) {
                continue;
            }
            $rest = (float)$unit['profit'];
            $rows = $sold[(int)$unit['stock_unit_id']] ?? [];
            foreach ($rows as $product) {
                $add((string)$product['sold_at'], $unit['model_key'], (int)$product['sale_account_id'],
                    (float)$product['income'], (float)$product['profit'], 1);
                $rest -= (float)$product['profit'];
            }
            if (abs($rest) >= 0.005) {
                $add((string)($rows === [] ? ($unit['received_at'] ?: $unit['purchased_at']) : min(array_column($rows, 'sold_at'))),
                    $unit['model_key'], (int)($rows[0]['sale_account_id'] ?? $unit['account_id']), 0.0, $rest, 0);
            }
        }
        foreach ($totals as &$group) {
            krsort($group);
        }
        return $totals;
    }

    /** Predicted against actual grades, for units you have graded. */
    public function grades(array $units): array
    {
        $graded = array_filter($units, static fn($unit) => $unit['predicted_grade'] && $unit['actual_grade']);
        $matrix = [];
        foreach ($graded as $unit) {
            $matrix[$unit['predicted_grade']][$unit['actual_grade']] = ($matrix[$unit['predicted_grade']][$unit['actual_grade']] ?? 0) + 1;
        }
        $exact = count(array_filter($graded, static fn($unit) => $unit['predicted_grade'] === $unit['actual_grade']));
        return ['graded' => count($graded), 'exact' => $exact, 'matrix' => $matrix];
    }
}
