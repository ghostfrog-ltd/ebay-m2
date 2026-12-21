<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model;

use GhostFrog\Ebay\Api\ListingOutcomesInterface;
use GhostFrog\EbayLedger\Api\PurchaseResultsInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;

/** Live's real pot, worked out from its picks and Ledger each time it is asked for. */
class Pot
{
    /** Ledger imports every half hour, so purchases older than this mean it has stopped. */
    private const LEDGER_LATE_SECONDS = 7200;
    /** eBay is asked about your bids every five minutes. */
    private const BIDS_LATE_SECONDS = 1800;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Settings $settings,
        private readonly PurchaseResultsInterface $ledger,
        private readonly ListingOutcomesInterface $outcomes
    ) {
    }

    /** @return list<array> Every pick with where it has got to (Position::of()), and went_for: its final price as eBay shows it. */
    public function positions(?int $now = null): array
    {
        $db = $this->resource->getConnection();
        $picks = $db->fetchAll($db->select()->from($this->resource->getTableName(Picks::TABLE), [
            'pick_id', 'listing_id', 'ebay_item_id', 'title', 'url', 'category', 'sale_type', 'model_key',
            'condition_grade', 'comp_count', 'current_price', 'max_bid', 'reserve', 'predicted_resale',
            'cautious_profit', 'cautious_net', 'act_by', 'decided_at',
            'bid_status', 'bid_price_share', 'bid_checked_at',
            'evidence_costs' => new Expression("JSON_EXTRACT(evidence, '$.costs')"),
            'bids_count' => new Expression("JSON_UNQUOTE(JSON_EXTRACT(evidence, '$.listing.bids_count'))"),
            // "true" when the seller takes offers; null on picks from before this was recorded.
            'best_offer' => new Expression("JSON_UNQUOTE(JSON_EXTRACT(evidence, '$.listing.best_offer'))"),
            'repair_cost' => new Expression("JSON_UNQUOTE(JSON_EXTRACT(evidence, '$.costs.repair_cost'))"),
        ])->where('outcome = ?', Picks::PICKED)->order('pick_id ASC'));
        if ($picks === []) {
            return [];
        }
        $bought = $this->ledger->byItemIds(array_column($picks, 'ebay_item_id'));
        $knownUntil = $this->ledger->purchasesKnownUntil();
        $outcomes = $this->outcomes->forListings(array_map('intval', array_column($picks, 'listing_id')));
        return array_map(static fn(array $pick): array => Position::of($pick, $bought[$pick['ebay_item_id']] ?? [],
            $knownUntil, $now ?? time()) + ['went_for' => $outcomes[(int)$pick['listing_id']]['final_price_shown'] ?? null],
            $picks);
    }

    /** @param list<array> $positions From positions(). */
    public function money(array $positions): array
    {
        return Position::pot($this->settings->startingMoney(), $positions);
    }

    /** What stops Ledger telling Live what you bought, in words, or null when nothing does. */
    public function ledgerProblem(?int $now = null): ?string
    {
        $known = $this->ledger->purchasesKnownUntil();
        if ($known === null) {
            return 'No eBay account that buys is connected under Ledger > Accounts, so Live cannot see what you buy.';
        }
        return ($now ?? time()) - (int)strtotime($known . ' UTC') > self::LEDGER_LATE_SECONDS
            ? "The Ledger last imported your eBay purchases at $known UTC, so newer ones are not shown yet."
            : null;
    }

    /**
     * What stops Live seeing your bids, in words, or null when nothing does.
     *
     * @param list<array> $positions From positions().
     */
    public function bidProblem(array $positions, ?int $now = null): ?string
    {
        $late = gmdate('Y-m-d H:i:s', ($now ?? time()) - self::BIDS_LATE_SECONDS);
        foreach ($positions as $position) {
            if ($position['sale_type'] !== 'bin' && in_array($position['stage'], Position::OPEN, true)
                && !Bids::settled($position) && ($position['bid_checked_at'] ?? $position['decided_at']) < $late) {
                return 'eBay has not said which items you have bid on for over half an hour, so a bid may be missing here.';
            }
        }
        return null;
    }

    /**
     * How far the pot is up or down on its starting money at the end of each day, in percent. Moves when something
     * bought is sold, sent back or written off.
     *
     * @param list<array> $positions From positions().
     * @return array<string, float> Y-m-d (UTC) => percent, from Live's first decision to today.
     */
    public function changeSeries(array $positions): array
    {
        $db = $this->resource->getConnection();
        $first = $db->fetchOne($db->select()->from($this->resource->getTableName(Picks::TABLE),
            [new Expression('MIN(decided_at)')]));
        $start = $this->settings->startingMoney();
        if (!$first || $start <= 0) {
            return [];
        }
        $profits = [];
        foreach ($positions as $position) {
            if ($position['finished_at'] !== null && $position['profit'] !== null) {
                $day = substr((string)$position['finished_at'], 0, 10);
                $profits[$day] = ($profits[$day] ?? 0.0) + $position['profit'];
            }
        }
        $series = [];
        $total = 0.0;
        $today = strtotime(gmdate('Y-m-d') . ' UTC');
        for ($day = strtotime(substr((string)$first, 0, 10) . ' UTC'); $day <= $today; $day += 86400) {
            $key = gmdate('Y-m-d', $day);
            $total += $profits[$key] ?? 0.0;
            $series[$key] = round(100 * $total / $start, 2);
        }
        return $series;
    }
}
