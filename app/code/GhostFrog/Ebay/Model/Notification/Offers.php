<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Notification;

use GhostFrog\Ebay\Model\Comps\Eligibility;
use GhostFrog\Ebay\Model\Comps\Listings;
use GhostFrog\Ebay\Model\Comps\Pricing;
use GhostFrog\Ebay\Model\Comps\Valuation;
use GhostFrog\Ebay\Model\ModelKey\Pending;
use GhostFrog\Ebay\Model\PriceRefresh\Settings;

final class Offers
{
    public function __construct(
        private readonly Listings $listings,
        private readonly Valuation $valuation,
        private readonly Pricing $pricing,
        private readonly Settings $settings
    ) {
    }

    public function forListing(int $id): array
    {
        $listing = $this->listings->live($id);
        // An early key from collection can be wrong, so alerts wait until the checks confirm it.
        if ($listing === null || Pending::is($listing['raw_attrs'])) {
            return [];
        }

        $value = $this->valuation->forLiveBatch([$listing])[$id] ?? [];
        // Faulty opportunities are listed in their own grid and do not alert.
        if (!isset($value['meets_target']) || $value['condition_grade'] === Eligibility::FAULTY_GRADE) {
            return [];
        }
        // Only a Buy It Now price is a buy: auctions alert no more, as their bid is low until the end.
        $price = $listing['sale_type'] === 'auction' ? 0 : (float)$listing['price_bin_current'];
        $end = Settings::timestamp($listing['end_time']);
        if ($price <= 0 || ($end !== null && $end <= time())) {
            return [];
        }
        $offers = [];
        $pricing = $this->pricing->calculate((float)$value['sold_median'], $price, $listing);
        if ($pricing['meets_target'] && $pricing['expected_profit'] > 0) {
            $offers['bin'] = $pricing + $listing + [
                'comp_count' => $value['comp_count'],
                'offer_price' => $price,
                'fresh' => $this->settings->isFresh($listing, time(), $this->settings->binInterval()),
            ];
        }
        return $offers;
    }
}
