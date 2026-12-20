<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Comps;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * A buy meets the target when its profit covers both a fixed minimum and a share of the price paid, so a
 * £500 phone has to earn more than a £100 console. Each source may override either minimum, the
 * shipping cost and the selling fee, since a console costs more to post than a watch and eBay charges some
 * categories more than others; a null override falls back to the admin setting.
 *
 * Shipping uses the listing's own postage when Browse returned it: that is paid to get the item, and the
 * outbound leg costs at least as much again, or half the source estimate when the seller posts cheaper or free.
 * Without listing postage the source's combined inbound and outbound estimate applies.
 *
 * The price of a live listing is what the buyer pays before postage: eBay shows private sellers' prices with its
 * Buyer Protection fee already in them, and a bid or an offer includes it too. So nothing is added to a price here.
 * A final price is stored without the fee; withBuyerProtection() turns it into the price a buyer saw.
 */
final class Pricing
{
    public const CONFIG_PREFIX = 'ghostfrog_ebay/comps/';
    public const SELLING_FEE = 'selling_fee_percent';
    public const TARGET_ROI = 'target_roi_percent';
    public const SHIPPING = 'shipping';
    public const OFFER_DISCOUNT = 'best_offer_discount_percent';
    public const MAX_ROI_PERCENT = 1000.0;

    private const DEFAULTS = [
        'target_profit' => 50.0,
        self::TARGET_ROI => 0.0,
        self::SELLING_FEE => 13.0,
        self::SHIPPING => 12.0,
        self::OFFER_DISCOUNT => 10.0,
    ];
    private const PACKAGING_AND_RESERVE = 5.0;
    // eBay UK Buyer Protection fee: a flat £0.10 plus a rate on each band of the price before the fee.
    private const BUYER_PROTECTION_FLAT = 0.10;
    private const BUYER_PROTECTION_BANDS = [[0.0, 0.07], [20.0, 0.04], [300.0, 0.02], [4000.0, 0.0]];

    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    /**
     * @param array $source Listing or source row; reads source_min_profit, source_min_roi_percent, source_shipping,
     *     source_selling_fee_percent and the listing's raw_attrs postage.
     */
    public function calculate(float $median, float $price, array $source = []): array
    {
        [$minProfit, $minRoi] = $this->targets($source);
        $shipping = $this->shippingFor($source);
        $net = $median * (1 - $this->sellingFee($source) / 100) - $shipping - self::PACKAGING_AND_RESERVE;
        $profit = round($net - $price, 2);
        $ceiling = max(0.0, round(min($net - $minProfit, $net / (1 + $minRoi / 100)), 2));
        $required = max($minProfit, $price * $minRoi / 100);

        return [
            'max_safe_buy' => $ceiling,
            'expected_profit' => $profit,
            'expected_roi_percent' => round(100 * $profit / $price, 2),
            'meets_target' => $price <= $ceiling && $profit >= $required,
            'shipping' => $shipping,
        ];
    }

    /**
     * For a Best Offer listing priced above the max safe buy: the pricing of an offer at the max safe buy, when
     * that is no more than the Best Offer discount setting below the asking price. Null otherwise.
     */
    public function offer(float $median, array $pricing, float $price, array $source = []): ?array
    {
        $offer = (float)$pricing['max_safe_buy'];
        $floor = $price * (1 - $this->setting(self::OFFER_DISCOUNT) / 100);
        if ($pricing['meets_target'] || $offer <= 0 || $offer >= $price || $offer < $floor) {
            return null;
        }
        return ['offer_price' => $offer] + $this->calculate($median, $offer, $source);
    }

    /** @return array{0: float, 1: float} Minimum profit in GBP and minimum ROI percent. */
    public function targets(array $source = []): array
    {
        $profit = $source['source_min_profit'] ?? null;
        $roi = $source['source_min_roi_percent'] ?? null;
        return [
            $profit === null || $profit === '' ? $this->setting('target_profit') : (float)$profit,
            $roi === null || $roi === '' ? $this->setting(self::TARGET_ROI) : (float)$roi,
        ];
    }

    /** Selling fee percent charged on resale for a source, or the global setting when it has none. */
    public function sellingFee(array $source = []): float
    {
        $fee = $source['source_selling_fee_percent'] ?? null;
        return $fee === null || $fee === '' ? $this->setting(self::SELLING_FEE) : (float)$fee;
    }

    /** Combined inbound and outbound shipping in GBP for a source, or the global setting when it has none. */
    public function shipping(array $source = []): float
    {
        $shipping = $source['source_shipping'] ?? null;
        return $shipping === null || $shipping === '' ? $this->setting(self::SHIPPING) : (float)$shipping;
    }

    /** Inbound plus outbound shipping in GBP for a listing, from its own postage where known. */
    public function shippingFor(array $listing): float
    {
        $estimate = $this->shipping($listing);
        $postage = self::listingPostage($listing);
        return $postage === null ? $estimate : round($postage + max($postage, $estimate / 2), 2);
    }

    /** Cheapest GBP postage to the buyer that Browse returned for the listing, or null when it gave none. */
    public static function listingPostage(array $listing): ?float
    {
        $attrs = $listing['raw_attrs'] ?? null;
        if (is_string($attrs)) {
            $attrs = json_decode($attrs, true);
        }
        $costs = [];
        foreach (is_array($attrs) ? (array)($attrs['Browse shippingOptions'] ?? []) : [] as $option) {
            $cost = is_array($option) ? ($option['shippingCost'] ?? null) : null;
            if (is_array($cost) && ($cost['currency'] ?? 'GBP') === 'GBP' && is_numeric($cost['value'] ?? null)
                && (float)$cost['value'] >= 0) {
                $costs[] = (float)$cost['value'];
            }
        }
        return $costs === [] ? null : min($costs);
    }

    /** The fee on a price that does not include it yet, such as a final price. */
    public static function buyerProtection(float $price): float
    {
        $fee = self::BUYER_PROTECTION_FLAT;
        foreach (self::BUYER_PROTECTION_BANDS as $index => [$from, $rate]) {
            $to = self::BUYER_PROTECTION_BANDS[$index + 1][0] ?? INF;
            $fee += max(0.0, min($price, $to) - $from) * $rate;
        }
        return round($fee, 2);
    }

    /**
     * A final price as eBay showed it to buyers, to compare with bids and live prices. The seller is assumed to be
     * private: the account type isn't stored, and a business seller, who has no fee, then looks slightly dearer.
     */
    public static function withBuyerProtection(float $finalPrice): float
    {
        return round($finalPrice + self::buyerProtection($finalPrice), 2);
    }

    /** The same as SQL, for a final price given as a column or expression. Null stays null. */
    public static function withBuyerProtectionSql(string $finalPrice): string
    {
        $terms = [sprintf('%s + %.2F', $finalPrice, self::BUYER_PROTECTION_FLAT)];
        foreach (self::BUYER_PROTECTION_BANDS as $index => [$from, $rate]) {
            $to = self::BUYER_PROTECTION_BANDS[$index + 1][0] ?? null;
            if ($rate > 0) {
                $terms[] = sprintf('GREATEST(0, %s - %.2F) * %.2F',
                    $to === null ? $finalPrice : sprintf('LEAST(%s, %.2F)', $finalPrice, $to), $from, $rate);
            }
        }
        return 'ROUND(' . implode(' + ', $terms) . ', 2)';
    }

    public static function validSetting(mixed $value, string $field): bool
    {
        $max = match ($field) {
            self::SELLING_FEE, self::OFFER_DISCOUNT => 100.0,
            self::TARGET_ROI => self::MAX_ROI_PERCENT,
            default => 999999999.99,
        };
        return is_scalar($value) && preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', trim((string)$value))
            && (float)$value <= $max;
    }

    public static function isSettingPath(string $path): bool
    {
        return $path === self::CONFIG_PREFIX . ResaleBasis::SETTING || (str_starts_with($path, self::CONFIG_PREFIX)
            && isset(self::DEFAULTS[substr($path, strlen(self::CONFIG_PREFIX))]));
    }

    private function setting(string $field): float
    {
        $value = $this->config->getValue(self::CONFIG_PREFIX . $field);
        return self::validSetting($value, $field) ? (float)$value : self::DEFAULTS[$field];
    }
}
