<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Model\Profit;

use GhostFrog\EbayLedger\Model\StockUnit\Status;

/** Profit arithmetic for the dashboard and the CSV: costs are positive, credits negative. */
final class Calculator
{
    /** Finished without a sale of the whole: no longer yours, or not worth selling. */
    public const CLOSED = [Status::RETURNED_TO_SELLER, Status::WRITTEN_OFF];

    /**
     * One product: what the buyer paid (item and postage) less refunds, its allocated cost, eBay's fees, postage
     * you paid (labels bought on eBay and postage you entered), packaging and other costs you entered.
     *
     * @param array $row sale_price, postage_charged, refunded, allocated_cost, ebay_fees, label_fees, postage_cost,
     *     packaging, other_costs (missing values count as 0).
     */
    public static function product(array $row): array
    {
        $value = static fn(string $key) => round((float)($row[$key] ?? 0), 2);
        $income = round($value('sale_price') + $value('postage_charged') - $value('refunded'), 2);
        $postage = round($value('label_fees') + $value('postage_cost'), 2);
        $costs = round($value('allocated_cost') + $value('ebay_fees') + $postage + $value('packaging') + $value('other_costs'), 2);
        return [
            'income' => $income,
            'postage_total' => $postage,
            'costs' => $costs,
            'profit' => round($income - $costs, 2),
        ];
    }

    /**
     * A stock unit's money. Whatever was spent on it is either in the profit of what has sold or still in stock, so
     * over any set of units: sold_for - fees - everything spent + unsold_cost = profit. Costs entered against the
     * unit itself come off with its first sale. A unit returned or written off has nothing left in stock.
     *
     * @param array $unit total_cost, refund_amount (from your seller) and status.
     * @param list<array> $products Product rows with sold (bool), and income once sold.
     * @param float $unitCosts Costs entered against the unit itself.
     * @return array{profit: ?float, complete: bool, unsold_cost: float, sold_for: float, fees: float,
     *     sold_cost: float, extra_costs: float} profit is null until something sells or the unit is closed.
     */
    public static function unit(array $unit, array $products, float $unitCosts): array
    {
        $sum = static fn(array $rows, string ...$keys): float => (float)array_sum(array_map(
            static fn(array $row): float => (float)array_sum(array_map(static fn(string $key): float => (float)($row[$key] ?? 0), $keys)), $rows));
        $cost = (float)$unit['total_cost'] - (float)($unit['refund_amount'] ?? 0);
        $closed = in_array($unit['status'], self::CLOSED, true);
        $sold = array_filter($products, static fn(array $product): bool => $product['sold']);
        $unsold = array_filter($products, static fn(array $product): bool => !$product['sold']);
        $counts = $closed || $sold !== [];

        $soldFor = $sum($sold, 'income');
        $fees = $sum($sold, 'ebay_fees', 'label_fees');
        $soldCost = $closed ? $cost : $sum($sold, 'allocated_cost');
        $extra = $sum($closed ? $products : $sold, 'postage_cost', 'packaging', 'other_costs') + ($counts ? $unitCosts : 0.0);
        $stock = $closed ? 0.0 : ($products === [] ? $cost : $sum($unsold, 'allocated_cost'))
            + $sum($unsold, 'postage_cost', 'packaging', 'other_costs') + ($counts ? 0.0 : $unitCosts);
        return [
            'profit' => $counts ? round($soldFor - $fees - $soldCost - $extra, 2) : null,
            'complete' => $closed || ($sold !== [] && $unsold === []),
            'unsold_cost' => round($stock, 2),
            'sold_for' => round($soldFor, 2),
            'fees' => round($fees, 2),
            'sold_cost' => round($soldCost, 2),
            'extra_costs' => round($extra, 2),
        ];
    }

    /**
     * What eBay has paid out for the products sold, and what it has still to pay, after its fees.
     *
     * @return array{paid_out: float, owed: float}
     */
    public static function received(array $products, string $nowUtc): array
    {
        $result = ['paid_out' => 0.0, 'owed' => 0.0];
        foreach ($products as $product) {
            if ($product['sold']) {
                $paid = $product['payout_at'] !== null && $product['payout_at'] <= $nowUtc;
                $result[$paid ? 'paid_out' : 'owed'] += (float)$product['income'] - (float)$product['ebay_fees'] - (float)$product['label_fees'];
            }
        }
        return array_map(static fn(float $amount): float => round($amount, 2), $result);
    }

    /** Days between two dates, or null when either is missing. */
    public static function days(?string $from, ?string $to): ?float
    {
        if (!$from || !$to) {
            return null;
        }
        $start = strtotime($from . (strlen($from) === 10 ? ' 00:00:00' : '') . ' UTC');
        $end = strtotime($to . (strlen($to) === 10 ? ' 00:00:00' : '') . ' UTC');
        return $start === false || $end === false || $end < $start ? null : round(($end - $start) / 86400, 1);
    }

    public static function money(float $amount): string
    {
        return ($amount < -0.004 ? '-£' : '£') . number_format(abs($amount), 2);
    }

    public static function average(array $values): ?float
    {
        $values = array_filter($values, static fn($value) => $value !== null);
        return $values === [] ? null : round(array_sum($values) / count($values), 1);
    }
}
