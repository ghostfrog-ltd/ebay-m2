<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Api;

/**
 * Read-only view of live auction opportunities with the valuation evidence behind them, and of live Buy It Now
 * listings for Shadow.
 *
 * For consumers such as GhostFrog_EbayShadow that must not query core tables directly.
 */
interface AuctionCandidatesInterface
{
    /**
     * Live auctions in the Opportunities index whose end time falls in the window, valued by core's ranking.
     *
     * Each row has: listing_id, external_id, title, url, source (domain), item_type, model_key,
     * condition_grade, price_current, bids_count, end_time, last_seen_at, last_price_checked_at,
     * sold_median, resale_basis, comp_count, comp_minimum, comps_computed_at, expected_profit,
     * max_safe_buy, shipping (inbound plus outbound), inbound_postage (null when the listing gave none),
     * selling_fee_percent, text_grade, text_confidence, text_review, visual_grade, visual_confidence,
     * visual_review, details_at (when the item details, with the seller's description, had been fetched and every
     * condition check had read them, as Y-m-d\TH:i:s\Z UTC; null until then).
     *
     * @param string $fromUtc Y-m-d H:i:s
     * @param string $untilUtc Y-m-d H:i:s
     * @return array<int, array<string, mixed>> Keyed by listing ID.
     */
    public function endingBetween(string $fromUtc, string $untilUtc): array;

    /**
     * Every live plain auction with a known model key whose end time falls in the window, whether or not it is in
     * the Opportunities index and even if search has not seen it for a day, for Shadow to assess. Listings core
     * keeps out of its comparable groups are included with the grade Eligibility::assess() gives them (F for
     * faulty or severely damaged) and core_flags saying why; sold_median, expected_profit and max_safe_buy are
     * 0 or null when core cannot value the listing.
     * Rows as endingBetween(), plus core_flags (empty for endingBetween()).
     *
     * @return array<int, array<string, mixed>> Keyed by listing ID.
     */
    public function allEndingBetween(string $fromUtc, string $untilUtc): array;

    /**
     * Every live Buy It Now listing with a known model key that search or a price check saw at or after $sinceUtc,
     * for Shadow to assess at its asking price (price_current). Graded and flagged as allEndingBetween(); rows as
     * allEndingBetween(), plus sale_type ('bin'), is_accessory and best_offer (the seller takes offers). end_time is
     * null for Good 'Til Cancelled listings.
     *
     * @return array<int, array<string, mixed>> Keyed by listing ID.
     */
    public function allBuyNowSeenSince(string $sinceUtc): array;
}
