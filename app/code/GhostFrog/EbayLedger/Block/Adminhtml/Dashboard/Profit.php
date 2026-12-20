<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Block\Adminhtml\Dashboard;

use GhostFrog\EbayLedger\Model\Profit\Calculator;
use GhostFrog\EbayLedger\Model\Profit\Report;
use GhostFrog\EbayLedger\Model\Sale\Unmatched;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

class Profit extends Template
{
    /** Fewer graded items than this says nothing about how good the predicted grades are. */
    private const MIN_GRADED = 5;

    private ?array $data = null;

    public function __construct(
        Context $context,
        private readonly Report $report,
        private readonly Unmatched $unmatched,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /** Every total is the sum of the rows shown under it, so the page adds up. */
    public function data(): array
    {
        if ($this->data === null) {
            $products = $this->report->products();
            // An order that never went through cost nothing and was never stock.
            $units = array_values(array_filter($this->report->units($products), static fn(array $unit): bool => !$unit['cancelled']));
            $finished = array_values(array_filter($units, static fn(array $unit): bool => $unit['profit'] !== null));
            $stock = array_values(array_filter($units, static fn(array $unit): bool => $unit['unsold_cost'] > 0));
            $sum = static fn(array $rows, string $key): float => round(array_sum(array_column($rows, $key)), 2);
            $spent = $sum($finished, 'sold_cost') + $sum($finished, 'extra_costs');
            $grades = $this->report->grades($units);
            $this->data = Calculator::received($products, gmdate('Y-m-d H:i:s')) + [
                'finished' => $finished,
                'stock' => $stock,
                'unmatched' => $this->unmatched->sales(),
                'sold_for' => $sum($finished, 'sold_for'),
                'fees' => $sum($finished, 'fees'),
                'sold_cost' => $sum($finished, 'sold_cost'),
                'extra_costs' => $sum($finished, 'extra_costs'),
                'profit' => $sum($finished, 'profit'),
                'return' => $spent > 0 ? round(100 * $sum($finished, 'profit') / $spent) : null,
                'tied_up' => $sum($stock, 'unsold_cost'),
                'days_to_sell' => Calculator::average(array_column($finished, 'days_to_sell')),
                'days_to_payout' => Calculator::average(array_column($finished, 'days_to_payout')),
                // One group only would repeat the figures above it.
                'totals' => array_filter($this->report->totals($products, $units), static fn(array $group): bool => count($group) > 1),
                'grades' => $grades['graded'] >= self::MIN_GRADED ? $grades : null,
            ];
        }
        return $this->data;
    }

    public function money(?float $value): string
    {
        return $value === null ? '—' : Calculator::money($value);
    }

    public function date(?string $utc): string
    {
        return $utc ? gmdate('j M Y', (int)strtotime($utc . ' UTC')) : '—';
    }

    public function days(?float $days): string
    {
        return $days === null ? '—' : (string)__((int)round($days) === 1 ? '1 day' : '%1 days', (int)round($days));
    }

    public function daysSince(string $utc): string
    {
        return $this->days(Calculator::days(substr($utc, 0, 10), gmdate('Y-m-d')));
    }

    public function monthName(string $month): string
    {
        return gmdate('F Y', (int)strtotime($month . '-01 UTC'));
    }
}
