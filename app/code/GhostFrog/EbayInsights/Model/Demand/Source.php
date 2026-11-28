<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model\Demand;

use GhostFrog\Ebay\Model\Comps\Eligibility;
use GhostFrog\Ebay\Model\Comps\Listings;
use GhostFrog\Ebay\Model\ModelKey\Pending;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;

/**
 * Reads GhostFrog_Ebay's data for the report. Read-only: it never writes to a ghostfrog_ebay_* table and
 * makes no eBay calls.
 *
 * Every method takes an optional list of model keys, so a later indexer can recalculate only the models
 * with new sold comparables.
 */
class Source
{
    /** Ended listings eBay reported as sold, but at a price that could not be verified (mostly best offers). */
    public const SOLD_UNVERIFIED = ['ended_price_unverified'];

    /** Ended listings eBay reported as not sold. */
    public const UNSOLD = ['ended_without_verified_sale', 'reserve_not_met'];

    /** The older checker's reason for an ended listing with no sale; for an auction with no bids it is unsold. */
    public const LEGACY_NO_SALE = 'ended_without_confirmed_sale';

    /**
     * Sell-through uses auctions only. An ended auction's outcome is nearly always known (sold with bids, or
     * no bids), but most Buy It Now listings that drop out of search are never checked, so their unsold
     * side is missing and Buy It Now sell-through would read far too high.
     */
    public const SELL_THROUGH_TYPES = ['auction', 'both'];

    private const SELLER = "JSON_UNQUOTE(JSON_EXTRACT(a.raw_attrs, '$.\"Browse seller username\"'))";
    private const CREATED = "STR_TO_DATE(LEFT(JSON_UNQUOTE(JSON_EXTRACT(a.raw_attrs, '$.\"Browse itemCreationDate\"')), 19),"
        . " '%Y-%m-%dT%H:%i:%s')";

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Listings $listings,
        private readonly Eligibility $eligibility
    ) {
    }

    /**
     * Verified sales of working items (grades A, B and C) that ended in the window. Core's comps index has
     * already deduplicated these to one per eBay item and left out best offers, unconfirmed prices and faulty
     * or for-parts listings (grade F, which is excluded here too).
     */
    public function sales(string $fromUtc, string $untilUtc, ?array $modelKeys = null): iterable
    {
        $db = $this->resource->getConnection();
        $select = $db->select()
            ->from(['c' => $this->resource->getTableName('ghostfrog_ebay_comp_sales')],
                ['item_id', 'model_key', 'condition_grade', 'final_price', 'sale_type'])
            ->join(['a' => $this->resource->getTableName('ghostfrog_ebay_auction_listings')], 'a.id = c.listing_id', [
                'end_time',
                'seller' => new \Zend_Db_Expr(self::SELLER),
                'created_at' => new \Zend_Db_Expr(self::CREATED),
            ])
            ->joinLeft(['s' => $this->resource->getTableName('ghostfrog_ebay_sources')], 's.id = a.source_id',
                ['category' => new \Zend_Db_Expr('COALESCE(s.domain, a.source)')])
            ->where('c.condition_grade IN (?)', ['A', 'B', 'C'])
            ->where('a.end_time >= ?', $fromUtc)
            ->where('a.end_time <= ?', $untilUtc);
        $this->forModels($select, 'c.model_key', $modelKeys);

        $statement = $db->query($select);
        while ($row = $statement->fetch()) {
            $row['item_id'] = (string)$row['item_id'];
            yield $row;
        }
    }

    /**
     * Ended auctions without a verified price, put in their model key and grade by core's own Eligibility
     * rules, as sold (price unverified) or unsold. One per eBay item, and none that is already a verified sale.
     *
     * @param array<string, true> $verifiedItems eBay item IDs of the verified sales
     * @return array<string, array<string, array{sold: int, unsold: int}>>
     */
    public function outcomes(string $fromUtc, string $untilUtc, array $verifiedItems, ?array $modelKeys = null): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()
            ->from(['a' => $this->resource->getTableName('ghostfrog_ebay_auction_listings')],
                ['id', 'external_id', 'end_time', 'backfill_last_reason'])
            ->where('a.status = ?', 'ended')
            ->where('a.sale_type IN (?)', self::SELL_THROUGH_TYPES)
            ->where($db->quoteInto('a.backfill_last_reason IN (?)', array_merge(self::SOLD_UNVERIFIED, self::UNSOLD))
                . ' OR ' . $db->quoteInto('a.backfill_last_reason = ? AND a.bids_count = 0', self::LEGACY_NO_SALE))
            ->where('a.end_time >= ?', $fromUtc)
            ->where('a.end_time <= ?', $untilUtc)
            ->where("a.model_key IS NOT NULL AND a.model_key NOT IN ('', 'unknown')")
            ->where('NOT (' . Pending::sql('a') . ')');
        $this->forModels($select, 'a.model_key', $modelKeys);

        // Latest ended listing per eBay item.
        $ended = [];
        foreach ($db->fetchAll($select) as $row) {
            $item = Listings::itemId((string)$row['external_id']);
            if (isset($verifiedItems[$item])) {
                continue;
            }
            if (!isset($ended[$item]) || $row['end_time'] > $ended[$item]['end_time']) {
                $ended[$item] = $row;
            }
        }

        $outcomes = [];
        foreach (array_chunk(array_keys($ended), 500) as $items) {
            $byId = [];
            foreach ($this->listings->byItemIds(array_map('strval', $items)) as $listing) {
                $byId[(int)$listing['id']] = $listing;
            }
            foreach ($items as $item) {
                $listing = $byId[(int)$ended[$item]['id']] ?? null;
                $group = $listing === null ? null : $this->eligibility->group($listing);
                if ($group === null || $group[1] === Eligibility::FAULTY_GRADE) {
                    continue;
                }
                $bucket = in_array($ended[$item]['backfill_last_reason'], self::SOLD_UNVERIFIED, true) ? 'sold' : 'unsold';
                $outcomes[$group[0]][$group[1]] ??= ['sold' => 0, 'unsold' => 0];
                $outcomes[$group[0]][$group[1]][$bucket]++;
            }
        }
        return $outcomes;
    }

    /**
     * Core's comps rows (365-day valuation the ranking uses), by model key and grade.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function comps(?array $modelKeys = null): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->resource->getTableName('ghostfrog_ebay_comps'),
            ['model_key', 'condition_grade', 'median_final_price', 'samples', 'bin_median_final_price', 'bin_samples']);
        $this->forModels($select, 'model_key', $modelKeys);
        $comps = [];
        foreach ($db->fetchAll($select) as $row) {
            $comps[$row['model_key']][$row['condition_grade']] = $row;
        }
        return $comps;
    }

    /**
     * Source settings by domain, with the keys core's Pricing reads (source_min_profit and so on).
     *
     * @return array<string, array<string, mixed>>
     */
    public function sourceSettings(): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->resource->getTableName('ghostfrog_ebay_sources'), [
            'domain',
            'source_min_profit' => 'min_profit',
            'source_min_roi_percent' => 'min_roi_percent',
            'source_shipping' => 'shipping',
            'source_selling_fee_percent' => 'selling_fee_percent',
            'source_min_comps' => 'min_comps',
        ]);
        return array_column($db->fetchAll($select), null, 'domain');
    }

    private function forModels(Select $select, string $column, ?array $modelKeys): void
    {
        if ($modelKeys !== null) {
            $select->where("$column IN (?)", $modelKeys === [] ? [''] : array_values($modelKeys));
        }
    }
}
