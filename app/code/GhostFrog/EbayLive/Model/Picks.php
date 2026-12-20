<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model;

use GhostFrog\Ebay\Api\AuctionCandidatesInterface;
use GhostFrog\EbayShadow\Model\Decisions;
use GhostFrog\EbayShadow\Model\Engine\Selector;
use GhostFrog\EbayShadow\Model\Review\Reviewer;
use GhostFrog\EbayShadow\Model\Review\ReviewSettings;
use Magento\Framework\App\ResourceConnection;
use Throwable;

/**
 * One run: looks at the auctions ending soon (and Buy It Now listings, when the Shadow it follows takes them), and
 * picks what to buy with real money, with the same valuing, choosing and Claude check as a Shadow. A pick is only
 * a recommendation: nothing here bids or buys. Each listing has one row, and a pick is final.
 */
class Picks
{
    public const TABLE = 'ghostfrog_ebaylive_pick';
    public const PICKED = 'picked';
    /** An auction ending sooner than this leaves you too little time to bid. */
    public const MIN_MINUTES_LEFT = 10;
    /** How long a Buy It Now pick stands before its cash goes back to the pot. */
    public const BUY_NOW_MINUTES = 120;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Settings $settings,
        private readonly Trader $trader,
        private readonly Pot $pot,
        private readonly AuctionCandidatesInterface $candidates,
        private readonly Decisions $decisions,
        private readonly Reviewer $reviewer,
        private readonly ReviewSettings $review
    ) {
    }

    /** Why Live is not picking now, in words, or null when it is. */
    public function stoppedBy(?int $now = null): ?string
    {
        return match (true) {
            !$this->settings->enabled() => 'Off',
            $this->settings->startingMoney() <= 0 => 'Waiting: no starting money set',
            !$this->trader->claudeChecks() => 'Waiting: Claude must check every bid, and that is switched off',
            !$this->settings->inHours($this->settings->localHour($now ?? time())) => sprintf('Resting until %d:00',
                $this->settings->fromHour()),
            default => null,
        };
    }

    /** @return array{looked: int, picked: int}|null Null when Live is not picking now. */
    public function run(?int $now = null): ?array
    {
        $now ??= time();
        if ($this->stoppedBy($now) !== null) {
            return null;
        }
        $this->decisions->clearCache();
        $positions = $this->pot->positions($now);
        $money = $this->pot->money($positions);
        $settings = $this->trader->settings($money['value']);
        $listings = $this->listings($settings, $now);
        $existing = $this->existing(array_keys($listings));
        $evaluated = $this->evaluate($listings, $existing, $settings, $money['value'], $now);
        ['selected' => $selected, 'evaluated' => $evaluated, 'reviews' => $reviews] = $this->decisions->choose($listings,
            $evaluated, $settings, $money['cash'], self::committed($positions), $this->questionsLeft($now), $now,
            max(0, $this->settings->maxOpen() - $money['open']));

        $picked = 0;
        $db = $this->resource->getConnection();
        $db->beginTransaction();
        try {
            foreach ($evaluated as $id => $evaluation) {
                $choice = $selected[$id] ?? ['outcome' => Selector::SKIPPED, 'reason' => $evaluation['reason']];
                // A question Claude's account refused tells nothing and costs nothing.
                $answered = isset($reviews[$id])
                    && !in_array($reviews[$id]['status'], [Reviewer::NO_CREDIT, Reviewer::BAD_KEY], true);
                $this->save($listings[$id], $evaluation, $choice, $settings, $existing[$id] ?? null, $answered, $now);
                $picked += $choice['outcome'] === Selector::BOUGHT ? 1 : 0;
                // A copy of an answer a Shadow already has is not worth keeping twice.
                if ($answered && $reviews[$id]['reused_from'] === null) {
                    $this->reviewer->store(null, $reviews[$id]);
                }
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        return ['looked' => count($evaluated), 'picked' => $picked];
    }

    /** What Live looked at in the last $hours, by reason. @return array{looked: int, picked: int, reasons: array<string, int>} */
    public function activity(int $hours): array
    {
        $db = $this->resource->getConnection();
        $reasons = array_map('intval', $db->fetchPairs($db->select()
            ->from($this->resource->getTableName(self::TABLE), ['reason', 'n' => 'COUNT(*)'])
            ->where('decided_at >= ?', gmdate('Y-m-d H:i:s', time() - $hours * 3600))
            ->group('reason')->order('n DESC')));
        $picked = $reasons[self::PICKED] ?? 0;
        unset($reasons[self::PICKED]);
        return ['looked' => array_sum($reasons) + $picked, 'picked' => $picked, 'reasons' => $reasons];
    }

    private function listings(array $settings, int $now): array
    {
        $listings = $this->candidates->allEndingBetween(gmdate('Y-m-d H:i:s', $now + self::MIN_MINUTES_LEFT * 60),
            gmdate('Y-m-d H:i:s', $now + $settings['general/decision_window_minutes'] * 60));
        if ($settings['general/buy_now']) {
            $listings += $this->candidates->allBuyNowSeenSince(
                gmdate('Y-m-d H:i:s', $now - Decisions::BUY_NOW_SEEN_MINUTES * 60));
        }
        return $listings;
    }

    /** @return array<int, array> Listing ID => its row so far. */
    private function existing(array $listingIds): array
    {
        $db = $this->resource->getConnection();
        return $listingIds === [] ? [] : $db->fetchAssoc($db->select()
            ->from($this->resource->getTableName(self::TABLE), ['listing_id', 'pick_id', 'outcome', 'evaluations'])
            ->where('listing_id IN (?)', $listingIds));
    }

    /** Values the listings worth a look: those that make the minimum profit at the current price, as on a Shadow List. */
    private function evaluate(array $listings, array $existing, array $settings, float $capital, int $now): array
    {
        $evaluated = [];
        foreach ($listings as $id => $listing) {
            if (($existing[$id]['outcome'] ?? null) === self::PICKED) {
                continue;
            }
            $value = $this->decisions->evaluate($listing, $settings, $capital, $now, null, false);
            if ($value['cautious_profit'] === null
                || $value['cautious_profit'] < $settings['capital/min_cautious_profit']
                || (float)$value['roi_percent'] < $settings['capital/min_roi_percent']) {
                continue;
            }
            $evaluation = $this->decisions->evaluate($listing, $settings, $capital, $now);
            $new = !isset($existing[$id]);
            // A first stale price waits for core's last-hour check, and only Buy It Now listings worth buying are kept.
            if ($new && ((Decisions::isBuyNow($listing) && $evaluation['reason'] !== null)
                || Decisions::awaitsPriceCheck($evaluation['reason'], (string)$listing['end_time'], $now))) {
                continue;
            }
            $evaluated[$id] = $evaluation;
        }
        return $evaluated;
    }

    /** New questions Claude may be asked: whatever the Shadows have left of the day's limit. */
    private function questionsLeft(int $now): int
    {
        return max(0, $this->review->dailyLimit() - $this->reviewer->askedSince($now - 86400));
    }

    /** @return array<string, float> Cash in bids and unsold stock per category. */
    private static function committed(array $positions): array
    {
        $committed = [];
        foreach ($positions as $position) {
            $committed[$position['category']] = ($committed[$position['category']] ?? 0.0)
                + $position['held'] + $position['stock'];
        }
        return $committed;
    }

    /** Core's eBay ID, such as v1|123|0, as the plain number Ledger has. That is how Live knows you bought it. */
    public static function itemNumber(string $externalId): string
    {
        return (string)preg_replace('/^v\d+\|(\d+)\|\d+$/', '$1', $externalId);
    }

    /** @param bool $answered Whether Claude's answer was used now. Once true it stays so, as it was paid for. */
    private function save(array $listing, array $evaluation, array $choice, array $settings, ?array $existing,
        bool $answered, int $now): void
    {
        $picked = $choice['outcome'] === Selector::BOUGHT;
        $decision = $this->decisions->decisionRow(null, $listing, $evaluation, $choice, $settings, $now);
        $item = self::itemNumber((string)$listing['external_id']);
        $row = [
            'ebay_item_id' => $item,
            'url' => 'https://www.ebay.co.uk/itm/' . $item,
            'reserve' => $evaluation['reserve'],
            'cautious_net' => $evaluation['costs']['net'] ?? null,
            'outcome' => $picked ? self::PICKED : Selector::SKIPPED,
            'reason' => $picked ? self::PICKED : $choice['reason'],
            'act_by' => Decisions::isBuyNow($listing) ? gmdate('Y-m-d H:i:s', $now + self::BUY_NOW_MINUTES * 60)
                : $listing['end_time'],
        ] + ($answered ? ['claude_checked' => 1] : []) + array_intersect_key($decision, array_flip(['listing_id', 'title', 'category',
            'sale_type', 'model_key', 'condition_grade', 'comp_count', 'current_price', 'expected_price', 'max_bid',
            'predicted_resale', 'cautious_profit', 'roi_percent', 'decided_at', 'settings_snapshot', 'evidence']));
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        if ($existing === null) {
            $db->insert($table, $row);
            return;
        }
        $db->update($table, $row + ['evaluations' => (int)$existing['evaluations'] + 1],
            ['pick_id = ?' => (int)$existing['pick_id'], 'outcome = ?' => Selector::SKIPPED]);
    }
}
