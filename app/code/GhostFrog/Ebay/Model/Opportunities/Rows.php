<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Opportunities;

use GhostFrog\Ebay\Model\Comps\Listings;
use GhostFrog\Ebay\Model\Comps\Valuation;
use GhostFrog\Ebay\Model\ResourceModel\Source;
use Magento\Framework\App\ResourceConnection;

/** Writes opportunity rows inside the caller's index transaction. */
final class Rows
{
    public const TABLE = 'ghostfrog_ebay_opportunities';
    private const MIN_PRICE_SHARE = 0.1;

    /**
     * Auctions only build sold comparables now: their bid is low until the last minutes, so they crowded the
     * list with buys that never held. They stay in the index for Shadow, which reads it through
     * AuctionCandidates, but every screen, alert and Hot Pick leaves them out with this condition.
     */
    public static function shown(string $alias = ''): string
    {
        return ($alias === '' ? '' : "$alias.") . "sale_type <> 'auction'";
    }

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Listings $listings,
        private readonly Valuation $valuation
    ) {
    }

    public function rebuild(): void
    {
        $this->resource->getConnection()->delete($this->table());
        $this->write($this->listings->liveBatch());
    }

    public function refreshListings(array $ids): void
    {
        $this->resource->getConnection()->delete($this->table(), ['listing_id IN (?)' => $ids]);
        $this->write($this->listings->liveBatch($ids));
    }

    public function refreshCohorts(array $cohorts): void
    {
        foreach ($cohorts as $key => $grades) {
            $this->resource->getConnection()->delete(
                $this->table(),
                ['model_key = ?' => $key, 'condition_grade IN (?)' => array_keys($grades)]
            );
        }
        if ($cohorts !== []) {
            $this->write($this->listings->liveBatch(null, array_keys($cohorts)), $cohorts);
        }
    }

    public function expire(): void
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->table(), ['listing_id'])
            ->where('eligible_until <= UTC_TIMESTAMP()')
            ->where('listing_id > :last_id')->order('listing_id ASC')->limit(500);

        $lastId = 0;
        while ($ids = $db->fetchCol($select, ['last_id' => $lastId])) {
            $lastId = end($ids);
            // Re-read the listing in case its deadline was extended since the last update.
            $this->refreshListings($ids);
        }
    }

    private function write(iterable $batches, ?array $cohorts = null): void
    {
        $db = $this->resource->getConnection();
        foreach ($batches as $batch) {
            foreach ($batch as $offset => $listing) {
                // An auction with Buy It Now is a buy only at its Buy It Now price. Without one it is a plain
                // auction, which is left out of the screens, so it is not written at all.
                if ($listing['sale_type'] === 'both') {
                    if ($listing['price_bin_current'] > 0) {
                        $batch[$offset]['price_current'] = $listing['price_bin_current'];
                    } else {
                        unset($batch[$offset]);
                    }
                }
            }
            foreach ($batch as $offset => $listing) {
                // Over the source's maximum buy price, or collection only: not a buy we want to see.
                if (Source::overMaxBuy($listing) || self::collectionOnly($listing)) {
                    unset($batch[$offset]);
                }
            }
            $valuations = $this->valuation->forLiveBatch($batch, $cohorts);
            $rows = [];
            foreach ($batch as $listing) {
                $value = $valuations[$listing['id']] ?? [];
                // Under a tenth of the sold median it is almost never the item: an empty box, a photo or a part
                // keyed as the whole thing. Leave it off rather than show a huge false profit.
                if (($value['sold_median'] ?? 0) > 0
                    && (float)$listing['price_current'] < self::MIN_PRICE_SHARE * $value['sold_median']
                ) {
                    continue;
                }
                // A Best Offer listing priced above the max safe buy is kept, as offer only, when an offer at the
                // max safe buy is within the discount setting. Profit and ROI stay at the asking price; the offer's
                // own profit and ROI go in offer_profit and offer_roi_percent.
                $offer = empty($value['meets_target']) ? ($value['offer'] ?? null) : null;
                if (empty($value['meets_target']) && $offer === null) {
                    continue;
                }
                $rows[] = [
                    'listing_id' => $listing['id'],
                    'title' => $listing['title'],
                    'source' => $listing['source_domain'] ?: $listing['source'],
                    'sale_type' => $listing['sale_type'],
                    'model_key' => $value['model_key'],
                    'condition_grade' => $value['condition_grade'],
                    'current_price' => $listing['price_current'],
                    'bid_price' => $listing['price_bid_current'],
                    'bin_price' => $listing['price_bin_current'],
                    'best_offer' => (int)$listing['best_offer'],
                    'offer_only' => (int)($offer !== null),
                    'is_accessory' => (int)($listing['is_accessory'] ?? 0),
                    'last_seen_at' => $listing['last_seen_at'],
                    'last_price_checked_at' => $listing['last_price_checked_at'],
                    'sold_median' => $value['sold_median'],
                    'working_median' => $value['working_median'] ?? null,
                    'comp_count' => $value['comp_count'],
                    'max_safe_buy' => $value['max_safe_buy'],
                    'shipping' => $value['shipping'],
                    'expected_profit' => $value['expected_profit'],
                    'expected_roi_percent' => $value['expected_roi_percent'],
                    'offer_profit' => $offer['expected_profit'] ?? null,
                    'offer_roi_percent' => $offer['expected_roi_percent'] ?? null,
                    'end_time' => $listing['end_time'],
                    'eligible_until' => $listing['eligible_until'],
                    'external_id' => $listing['external_id'],
                    'url' => $listing['url'],
                ];
            }
            if ($rows !== []) {
                $db->insertOnDuplicate($this->table(), $rows);
            }
        }
    }

    /**
     * Collection only: buying means a trip to the seller. eBay's search gives every listing that can be posted
     * at least one shipping option, so a listing it returned without any can only be collected. Listings it
     * never returned are judged on their wording alone.
     */
    public static function collectionOnly(array $listing): bool
    {
        $attrs = json_decode((string)($listing['raw_attrs'] ?? ''), true);
        $attrs = is_array($attrs) ? $attrs : [];
        if (isset($attrs['Browse categoryId']) && empty($attrs['Browse shippingOptions'])) {
            return true;
        }
        $text = (string)($listing['title'] ?? '') . ' '
            . (is_scalar($attrs['Trading Description'] ?? null) ? (string)$attrs['Trading Description'] : '');
        return (bool)preg_match('~\b(?:collection\s+(?:in\s+person\s+)?only|(?:cash|payment)\s+(?:only\s+)?on\s+'
            . 'collection|pick\s*-?\s*up\s+only|local\s+pick\s*-?\s*up\s+only|no\s+postage)\b~i', $text);
    }

    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
