<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model\Demand;

/**
 * Turns verified sales and ended-listing outcomes into one report row per model key and grade. Pure: pricing
 * at max buy is added afterwards by the Builder, which needs Magento config.
 */
final class Calculator
{
    /**
     * Fewer ended auctions than this and sell-through is left blank: with a handful of endings, most of them
     * sales, it reads 100% without meaning anything.
     */
    public const SELL_THROUGH_MIN_ENDINGS = 10;

    /**
     * @param iterable<array{item_id: string, model_key: string, condition_grade: string, category: string,
     *     final_price: float|string, end_time: string, sale_type: ?string, seller: ?string, created_at: ?string}> $sales
     *     Verified sales, one per eBay item.
     * @param array<string, array<string, array{sold: int, unsold: int}>> $outcomes Ended auctions with no
     *     verified price, by model key and grade: sold at an unverified price, or not sold. Sell-through is
     *     auctions only (see Source::SELL_THROUGH_TYPES), so only auction sales count on the sold side.
     * @param string $outcomesFrom UTC. Sales before this are left out of sell-through, because unsold
     *     listings were not recorded before it.
     */
    public function rows(iterable $sales, array $outcomes, int $windowWeeks, string $outcomesFrom, string $now): array
    {
        $cohorts = [];
        foreach ($sales as $sale) {
            $cohorts[$sale['model_key']][$sale['condition_grade']][] = $sale;
        }

        $rows = [];
        foreach ($cohorts as $key => $grades) {
            foreach ($grades as $grade => $cohort) {
                $rows[] = $this->row((string)$key, (string)$grade, $cohort, $outcomes[$key][$grade] ?? null,
                    $windowWeeks, $outcomesFrom, $now);
            }
        }
        return $rows;
    }

    private function row(string $key, string $grade, array $cohort, ?array $outcome, int $windowWeeks,
        string $outcomesFrom, string $now): array
    {
        $prices = [];
        $timeline = [];
        $weeks = [];
        $sellers = [];
        $sellerKnown = 0;
        $days = [];
        $categories = [];
        $verifiedSinceOutcomes = 0;
        foreach ($cohort as $sale) {
            $price = (float)$sale['final_price'];
            $prices[] = $price;
            $timeline[] = [$sale['end_time'], $price];
            $weeks[Statistics::week($sale['end_time'])] = true;
            $categories[$sale['category']] = ($categories[$sale['category']] ?? 0) + 1;
            if (($sale['seller'] ?? '') !== '') {
                $sellers[strtolower($sale['seller'])] = true;
                $sellerKnown++;
            }
            if (($sale['sale_type'] ?? null) === 'bin' && ($sale['created_at'] ?? '') !== '') {
                $listed = strtotime($sale['created_at'] . ' UTC');
                $ended = strtotime($sale['end_time'] . ' UTC');
                if ($listed !== false && $ended !== false && $ended >= $listed) {
                    $days[] = ($ended - $listed) / 86400;
                }
            }
            if ($sale['end_time'] >= $outcomesFrom && in_array($sale['sale_type'] ?? null, Source::SELL_THROUGH_TYPES, true)) {
                $verifiedSinceOutcomes++;
            }
        }

        $sold = $verifiedSinceOutcomes + (int)($outcome['sold'] ?? 0);
        $unsold = (int)($outcome['unsold'] ?? 0);
        $sellThrough = $sold + $unsold >= self::SELL_THROUGH_MIN_ENDINGS
            ? round(100 * $sold / ($sold + $unsold), 1) : null;
        $spread = Statistics::spread($prices);
        $trend = Statistics::trend($timeline);
        $distinctSellers = $sellerKnown > 0 ? count($sellers) : null;
        $times = array_column($timeline, 0);
        sort($times);
        arsort($categories);

        return [
            'category' => (string)array_key_first($categories),
            'model_key' => $key,
            'condition_grade' => $grade,
            'sales_count' => count($prices),
            'distinct_weeks' => count($weeks),
            'distinct_sellers' => $distinctSellers,
            'seller_known_sales' => $sellerKnown,
            'ended_sold' => $sold,
            'ended_unsold' => $unsold,
            'sell_through_percent' => $sellThrough,
            'median_days_to_sell' => $days === [] ? null : round(Statistics::median($days), 1),
            'days_to_sell_samples' => count($days),
            'median_price' => round(Statistics::median($prices), 2),
            'price_low' => $spread['low'],
            'price_high' => $spread['high'],
            'spread_basis' => $spread['basis'],
            'price_spread_percent' => $spread['percent'],
            'price_trend_percent' => $trend,
            'max_buy_price' => null,
            'profit_at_max_buy' => null,
            'roi_at_max_buy' => null,
            'score' => Score::calculate(count($prices), count($weeks), $windowWeeks, $distinctSellers, $sellThrough,
                $spread['percent'], $trend),
            'first_sale_at' => $times[0],
            'last_sale_at' => end($times),
            'days_covered' => Statistics::daysCovered($times[0], end($times)),
            'rebuilt_at' => $now,
        ];
    }
}
