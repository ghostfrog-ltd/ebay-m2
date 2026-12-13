<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\ShadowList;

use GhostFrog\Ebay\Api\AuctionCandidatesInterface;
use GhostFrog\Ebay\Api\PriceWatchInterface;
use GhostFrog\EbayShadow\Model\Config\Settings;
use GhostFrog\EbayShadow\Model\Decisions;
use GhostFrog\EbayShadow\Model\Extraction\Extractor;
use GhostFrog\EbayShadow\Model\Extraction\Store as Extractions;
use GhostFrog\EbayShadow\Model\Pots;
use GhostFrog\EbayShadow\Model\Review\ReviewSettings;
use Magento\Framework\App\ResourceConnection;
use Throwable;

/**
 * Builds the Shadow List: every live auction ending within the list window that makes at least the list's
 * minimum profit and ROI at its current price, valued by shadow from past sales of the same model and grade.
 * Each row also records what, if anything, stops shadow bidding on it now. The listings are handed to core's
 * price refresh so their prices are checked in the last hour, like an opportunity.
 */
class Builder
{
    public const AWAITING_PRICE_CHECK = 'awaiting_price_check';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Settings $settings,
        private readonly ReviewSettings $review,
        private readonly Pots $pots,
        private readonly AuctionCandidatesInterface $candidates,
        private readonly Decisions $decisions,
        private readonly Extractor $extractor,
        private readonly Extractions $extractions,
        private readonly PriceWatchInterface $watch
    ) {
    }

    /** @return array{scanned: int, listed: int} */
    public function run(?int $now = null): array
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(Reader::TABLE);
        if (!$this->settings->isActive() || !$this->settings->listEnabled()) {
            $db->delete($table);
            $this->watch->replace([]);
            return ['scanned' => 0, 'listed' => 0];
        }
        $now ??= time();
        $nowUtc = gmdate('Y-m-d H:i:s', $now);
        $settings = $this->settings->resolve();
        $settings['claude/must_agree'] = $this->review->mustAgree();
        $settings['claude/repairs'] = $this->review->repairsEnabled();
        $settings['claude/repair_buffer'] = $this->review->repairBuffer();
        $pot = $this->pots->running($nowUtc)[0] ?? null;
        $capital = $pot !== null ? (float)$pot['starting_capital'] : $settings['capital/default_capital'];
        $minProfit = $this->settings->listMinProfit();
        $minRoi = $this->settings->listMinRoiPercent();

        $listings = $this->candidates->allEndingBetween($nowUtc,
            gmdate('Y-m-d H:i:s', $now + $this->settings->listWindowMinutes() * 60));
        $extractions = $this->extractions->forListings(array_keys($listings), $this->extractor->model($settings),
            $settings['llm/prompt_version'] ?: 'v1');
        $this->decisions->clearCache();

        $priceCheckFrom = $now + max(3600, $settings['general/decision_window_minutes'] * 60);
        $rows = [];
        foreach ($listings as $id => $listing) {
            $extraction = $extractions[$id] ?? null;
            $value = $this->decisions->evaluate($listing, $settings, $capital, $now, $extraction, null, false);
            if ($value['cautious_profit'] === null || $value['cautious_profit'] < $minProfit
                || (float)$value['roi_percent'] < $minRoi) {
                continue;
            }
            $full = $this->decisions->evaluate($listing, $settings, $capital, $now, $extraction);
            $blocker = $full['reason'];
            // Prices are checked in the last hour, so an old price before then is expected, not a problem.
            if ($blocker === 'stale_price' && strtotime($listing['end_time'] . ' UTC') > $priceCheckFrom) {
                $blocker = self::AWAITING_PRICE_CHECK;
            }
            $rows[] = [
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

        $ids = array_column($rows, 'listing_id');
        $db->beginTransaction();
        try {
            $db->delete($table, $ids === [] ? '' : ['listing_id NOT IN (?)' => $ids]);
            if ($rows !== []) {
                // added_at is left out so a listing keeps the time it first joined the list.
                $db->insertOnDuplicate($table, $rows,
                    array_keys(array_diff_key($rows[0], ['listing_id' => 0, 'added_at' => 0])));
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        $this->watch->replace($ids);
        return ['scanned' => count($listings), 'listed' => count($rows)];
    }
}
