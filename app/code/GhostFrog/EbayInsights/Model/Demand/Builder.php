<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model\Demand;

use GhostFrog\Ebay\Model\Comps\Pricing;
use GhostFrog\Ebay\Model\Comps\ResaleBasis;
use GhostFrog\Ebay\Model\Comps\Valuation;

/** Builds the report rows: statistics and score from the window, profit at max buy from the ranking's logic. */
class Builder
{
    /** Days of sales the report looks back over. */
    public const WINDOW_DAYS = 90;

    /**
     * Unsold listings were first recorded when the current final-price checker started. Sell-through only
     * counts sales from here on, so both sides cover the same period.
     */
    public const OUTCOMES_FROM = '2026-08-28 00:00:00';

    /**
     * Max Buy also needs this many verified sales in the report's own window, on top of the ranking's
     * 365-day comps minimum, so an item with one recent sale gets no buy price.
     */
    public const MAX_BUY_MIN_SALES = 5;

    /**
     * A Max Buy under this share of the resale median means fees, postage and the fixed profit target eat
     * most of the sale price, and you would have to buy at 75%+ off to hit it. That is no real margin, so it
     * is shown as 0 with no profit or ROI. Otherwise ROI (target profit / a tiny Max Buy) reads in the
     * hundreds or thousands and sorts to the top.
     */
    public const MAX_BUY_MIN_SHARE = 0.25;

    public function __construct(
        private readonly Source $source,
        private readonly Calculator $calculator,
        private readonly Pricing $pricing,
        private readonly ResaleBasis $resaleBasis
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function rows(string $nowUtc, ?array $modelKeys = null): array
    {
        $from = gmdate('Y-m-d H:i:s', strtotime($nowUtc . ' UTC') - self::WINDOW_DAYS * 86400);
        $sales = iterator_to_array($this->source->sales($from, $nowUtc, $modelKeys), false);
        $verified = array_fill_keys(array_column($sales, 'item_id'), true);
        $outcomesFrom = max($from, self::OUTCOMES_FROM);
        $outcomes = $this->source->outcomes($outcomesFrom, $nowUtc, $verified, $modelKeys);

        $rows = $this->calculator->rows($sales, $outcomes, (int)ceil(self::WINDOW_DAYS / 7), $outcomesFrom, $nowUtc);
        return $this->withPricing($rows, $modelKeys);
    }

    /**
     * Max buy, and profit and ROI when bought at it, exactly as the Opportunities ranking would value the item:
     * core's comps median (with the configured resale basis), the source's fees, postage and targets, and the
     * packaging reserve. Null where the ranking would not value it (too few comps for the source) or where the
     * window has fewer than MAX_BUY_MIN_SALES sales. 0, with no profit or ROI, where there is no real margin.
     */
    private function withPricing(array $rows, ?array $modelKeys): array
    {
        $comps = $this->source->comps($modelKeys);
        $sources = $this->source->sourceSettings();
        $basis = $this->resaleBasis->current();
        foreach ($rows as &$row) {
            $comp = $comps[$row['model_key']][$row['condition_grade']] ?? null;
            $settings = $sources[$row['category']] ?? [];
            if ($comp === null || $row['sales_count'] < self::MAX_BUY_MIN_SALES) {
                continue;
            }
            [$median] = ResaleBasis::median($comp, $basis);
            $minimum = (int)($settings['source_min_comps'] ?? Valuation::DEFAULT_MINIMUM);
            if ($median <= 0 || (int)$comp['samples'] < $minimum) {
                continue;
            }
            $maxBuy = (float)$this->pricing->calculate($median, $median, $settings)['max_safe_buy'];
            if (!self::hasMargin($maxBuy, $median)) {
                $row['max_buy_price'] = 0.0;
                continue;
            }
            $atMax = $this->pricing->calculate($median, $maxBuy, $settings);
            $row['max_buy_price'] = $maxBuy;
            $row['profit_at_max_buy'] = $atMax['expected_profit'];
            $row['roi_at_max_buy'] = round((float)$atMax['expected_roi_percent'], 1);
        }
        return $rows;
    }

    public static function hasMargin(float $maxBuy, float $resaleMedian): bool
    {
        return $maxBuy > 0 && $maxBuy >= self::MAX_BUY_MIN_SHARE * $resaleMedian;
    }
}
