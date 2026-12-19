<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\ShadowList;

use GhostFrog\Ebay\Api\AuctionCandidatesInterface;
use GhostFrog\Ebay\Api\PriceWatchInterface;
use GhostFrog\EbayShadow\Model\Config\Settings;
use GhostFrog\EbayShadow\Model\Cash;
use GhostFrog\EbayShadow\Model\Decisions;
use GhostFrog\EbayShadow\Model\Review\ReviewSettings;
use GhostFrog\EbayShadow\Model\Shadows;
use Magento\Framework\App\ResourceConnection;
use Throwable;

/**
 * Builds the Shadow List: for each Shadow that may trade, every live auction ending within the list window that
 * makes at least the list's minimum profit and ROI at its current price, valued with that Shadow's own settings
 * and pot. Each row also records what, if anything, stops the Shadow bidding on it now. The listings on any list
 * are handed to core's price refresh so their prices are checked in the last hour, like an opportunity.
 */
class Builder
{
    public const AWAITING_PRICE_CHECK = 'awaiting_price_check';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Settings $settings,
        private readonly ReviewSettings $review,
        private readonly Shadows $shadows,
        private readonly AuctionCandidatesInterface $candidates,
        private readonly Decisions $decisions,
        private readonly PriceWatchInterface $watch,
        private readonly Cash $cash
    ) {
    }

    /** @return array{scanned: int, listed: array<int, int>} Listed is per Shadow ID. */
    public function run(?int $now = null): array
    {
        $now ??= time();
        $nowUtc = gmdate('Y-m-d H:i:s', $now);
        $shadows = $this->settings->isActive() && $this->settings->listEnabled()
            ? $this->shadows->active($nowUtc) : [];
        if ($shadows === []) {
            $this->resource->getConnection()->delete($this->resource->getTableName(Reader::TABLE));
            $this->watch->replace([]);
            return ['scanned' => 0, 'listed' => []];
        }

        $listings = $this->candidates->allEndingBetween($nowUtc,
            gmdate('Y-m-d H:i:s', $now + $this->settings->listWindowMinutes() * 60));
        $this->decisions->clearCache();
        $rows = [];
        foreach ($shadows as $shadow) {
            $rows[$shadow['shadow_id']] = $this->rows($shadow, $listings, $now);
        }
        $this->save($rows);
        $this->watch->replace(array_values(array_unique(
            array_merge(...array_map(static fn(array $own): array => array_column($own, 'listing_id'), array_values($rows)))
        )));
        return ['scanned' => count($listings), 'listed' => array_map('count', $rows)];
    }

    /** @return list<array> One Shadow's list. */
    private function rows(array $shadow, array $listings, int $now): array
    {
        $nowUtc = gmdate('Y-m-d H:i:s', $now);
        $settings = $this->review->apply($this->settings->resolve($shadow['settings']));
        $this->cash->ensureCapital($shadow['pot_id'], $shadow['starting_capital'], $shadow['start_date']);
        $capital = $this->cash->potValue($shadow['pot_id']);
        // A Shadow that settles for less than the list asks still gets to see what it would bid on.
        $minProfit = min($this->settings->listMinProfit(), $settings['capital/min_cautious_profit']);
        $minRoi = min($this->settings->listMinRoiPercent(), $settings['capital/min_roi_percent']);

        $priceCheckFrom = $now + max(3600, $settings['general/decision_window_minutes'] * 60);
        $rows = [];
        foreach ($listings as $id => $listing) {
            $value = $this->decisions->evaluate($listing, $settings, $capital, $now, null, false);
            if ($value['cautious_profit'] === null || $value['cautious_profit'] < $minProfit
                || (float)$value['roi_percent'] < $minRoi) {
                continue;
            }
            $full = $this->decisions->evaluate($listing, $settings, $capital, $now);
            $blocker = $full['reason'];
            // Prices are checked in the last hour, so an old price before then is expected, not a problem.
            if ($blocker === 'stale_price' && strtotime($listing['end_time'] . ' UTC') > $priceCheckFrom) {
                $blocker = self::AWAITING_PRICE_CHECK;
            }
            $rows[] = [
                'shadow_id' => $shadow['shadow_id'],
                'listing_id' => (int)$id,
                'external_id' => (string)$listing['external_id'],
                'title' => (string)$listing['title'],
                'url' => $listing['url'],
                'category' => (string)$listing['source'],
                'model_key' => (string)$listing['model_key'],
                'condition_grade' => (string)$listing['condition_grade'],
                'repair' => (int)($value['repair'] !== null),
                'current_price' => (float)$listing['price_current'],
                'bids_count' => $listing['bids_count'],
                'end_time' => $listing['end_time'],
                'price_checked_at' => $listing['last_price_checked_at'] ?: null,
                'comp_count' => (int)$value['comp_count'],
                'predicted_resale' => $value['predicted_resale'],
                'expected_price' => $value['expected_price'],
                'max_bid' => $value['max_bid'],
                'cautious_profit' => $value['cautious_profit'],
                'roi_percent' => $value['roi_percent'],
                'blocker' => $blocker,
                'added_at' => $nowUtc,
                'updated_at' => $nowUtc,
            ];
        }
        return $rows;
    }

    /** @param array<int, list<array>> $lists Shadow ID => its rows. Replaces every list, in one go. */
    private function save(array $lists): void
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(Reader::TABLE);
        $db->beginTransaction();
        try {
            $db->delete($table, ['shadow_id NOT IN (?)' => array_keys($lists)]);
            foreach ($lists as $shadowId => $rows) {
                $ids = array_column($rows, 'listing_id');
                $db->delete($table, ['shadow_id = ?' => $shadowId]
                    + ($ids === [] ? [] : ['listing_id NOT IN (?)' => $ids]));
                if ($rows !== []) {
                    // added_at is left out so a listing keeps the time it first joined the list.
                    $db->insertOnDuplicate($table, $rows, array_keys(array_diff_key($rows[0],
                        ['shadow_id' => 0, 'listing_id' => 0, 'added_at' => 0])));
                }
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
