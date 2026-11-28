<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model\Demand;

/**
 * "Keeps coming back" score, 0 to 100.
 *
 * Five parts, each scaled 0 to 1, combined as a weighted geometric mean so a weak part drags the score down
 * and cannot be made up by a strong one:
 *
 *   volume      = 1 - e^(-sales / 10)                       weight 0.30
 *   regularity  = min(1, weeks with a sale / weeks in window) weight 0.25
 *   sellers     = 1 - e^(-distinct sellers / 5)              weight 0.15   (0.5 when no seller is known)
 *   sell-through= sell-through % / 100                       weight 0.15   (0.5 when not known)
 *   stability   = 1 / (1 + spread % / 100 + |trend %| / 100) weight 0.15
 *
 *   score = 100 x volume^0.30 x regularity^0.25 x sellers^0.15 x sell-through^0.15 x stability^0.15
 *
 * Unknown parts are neutral (0.5) rather than zero, so thin data lowers the score without wiping it out.
 */
final class Score
{
    public const VOLUME_SCALE = 10.0;
    public const SELLER_SCALE = 5.0;
    public const UNKNOWN = 0.5;

    public const WEIGHTS = [
        'volume' => 0.30,
        'regularity' => 0.25,
        'sellers' => 0.15,
        'sell_through' => 0.15,
        'stability' => 0.15,
    ];

    public const DESCRIPTION = 'Score 0-100 = 100 × volume^0.30 × regularity^0.25 × sellers^0.15 × '
        . 'sell-through^0.15 × stability^0.15. Volume = 1 − e^(−sales/10). Regularity = weeks with a sale ÷ '
        . 'weeks in the window. Sellers = 1 − e^(−distinct sellers/5). Sell-through = sell-through % ÷ 100. '
        . 'Stability = 1 ÷ (1 + spread% ÷ 100 + |trend%| ÷ 100). Unknown sellers or sell-through count as 0.5.';

    /** @return array<string, float> Each part, 0 to 1. */
    public static function parts(
        int $sales,
        int $distinctWeeks,
        int $windowWeeks,
        ?int $distinctSellers,
        ?float $sellThroughPercent,
        float $spreadPercent,
        ?float $trendPercent
    ): array {
        return [
            'volume' => 1 - exp(-max(0, $sales) / self::VOLUME_SCALE),
            'regularity' => $windowWeeks > 0 ? min(1.0, max(0, $distinctWeeks) / $windowWeeks) : 0.0,
            'sellers' => $distinctSellers === null ? self::UNKNOWN
                : 1 - exp(-max(0, $distinctSellers) / self::SELLER_SCALE),
            'sell_through' => $sellThroughPercent === null ? self::UNKNOWN
                : min(1.0, max(0.0, $sellThroughPercent / 100)),
            'stability' => 1 / (1 + max(0.0, $spreadPercent) / 100 + abs($trendPercent ?? 0.0) / 100),
        ];
    }

    public static function calculate(
        int $sales,
        int $distinctWeeks,
        int $windowWeeks,
        ?int $distinctSellers,
        ?float $sellThroughPercent,
        float $spreadPercent,
        ?float $trendPercent
    ): float {
        $parts = self::parts($sales, $distinctWeeks, $windowWeeks, $distinctSellers, $sellThroughPercent,
            $spreadPercent, $trendPercent);
        $score = 100.0;
        foreach (self::WEIGHTS as $name => $weight) {
            if ($parts[$name] <= 0) {
                return 0.0;
            }
            $score *= $parts[$name] ** $weight;
        }
        return round($score, 1);
    }
}
