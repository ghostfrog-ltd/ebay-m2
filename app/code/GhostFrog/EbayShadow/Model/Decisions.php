<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model;

use GhostFrog\Ebay\Api\AuctionCandidatesInterface;
use GhostFrog\Ebay\Api\SoldComparablesInterface;
use GhostFrog\EbayShadow\Model\Config\Settings;
use GhostFrog\EbayShadow\Model\Engine\BidIncrements;
use GhostFrog\EbayShadow\Model\Engine\Lifecycle;
use GhostFrog\EbayShadow\Model\Engine\Pricer;
use GhostFrog\EbayShadow\Model\Engine\Selector;
use GhostFrog\EbayShadow\Model\Engine\Statistics;
use GhostFrog\EbayShadow\Model\Review\Allowance;
use GhostFrog\EbayShadow\Model\Review\Gate;
use GhostFrog\EbayShadow\Model\Review\Reviewer;
use GhostFrog\EbayShadow\Model\Review\ReviewSettings;
use GhostFrog\EbayShadow\Model\ShadowList\Reader as ShadowList;
use Magento\Framework\App\ResourceConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One decision run: for every Shadow that may trade, evaluate the live auctions that end inside the decision
 * window and (when its Buy It Now is on) the live Buy It Now listings core saw in the last hour, place shadow max
 * bids and buys greedily by score, and log every candidate with its outcome and reason. A Buy It Now listing is
 * bought at its asking price.
 *
 * The Shadows run one after another with their own settings and pot, and none knows what another decided: two may
 * go for the same listing. Only Claude's answers are shared, as they are about the listing.
 *
 * Each pot and listing has one decision row. A skipped candidate is re-evaluated on later runs until its
 * auction ends, and its row keeps the latest evaluation. A bought decision is final. The reservation for a
 * max bid is a cash movement keyed by the decision, so a repeated run never reserves twice.
 */
class Decisions
{
    public const TABLE = 'ghostfrog_ebayshadow_decision';
    public const ITEMS = 'ghostfrog_ebayshadow_item';
    public const RUNS = 'ghostfrog_ebayshadow_run';
    private const LOOKBACK_DAYS = 365;
    /** How close to the end a stale price is recorded rather than left for the last-hour price check. */
    public const PRICE_CHECK_GRACE_SECONDS = 600;
    /** Prices move, so value from the last 90 days when there are enough sales, else from the whole year. */
    public const RECENT_DAYS = 90;
    /** Buy It Now listings core saw this recently are candidates; each run checks the ones new since. */
    public const BUY_NOW_SEEN_MINUTES = 60;
    /**
     * A Buy It Now price under this share of the resale is almost never the item itself: a part, a box, a cable or
     * an accessory keyed as the whole thing. Core's own lists use a tenth; a fixed price this low gets no bidders
     * to push it up, so shadow wants a quarter.
     */
    public const BUY_NOW_MIN_PRICE_SHARE = 0.25;
    /** Reason for a candidate that is a part or accessory, not the item being valued. */
    public const NOT_THE_ITEM = 'not_the_item';
    /** Reason for a pick left for a later run because Claude's daily limit was reached. */
    public const CLAUDE_LIMIT = 'claude_limit';
    /** Reason for a listing whose description core has not yet fetched and checked; a later run looks again. */
    public const DETAILS_PENDING = 'details_pending';

    private array $salesCache = [];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Settings $settings,
        private readonly Shadows $shadows,
        private readonly Cash $cash,
        private readonly AuctionCandidatesInterface $candidates,
        private readonly SoldComparablesInterface $comparables,
        private readonly Alerts $alerts,
        private readonly Reviewer $reviewer,
        private readonly ReviewSettings $review,
        private readonly ShadowList $list,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Runs every Shadow that may trade, or only $shadowId. One failing does not stop the rest; the first failure
     * is thrown at the end so the job still shows it.
     *
     * @return array<int, array{candidates: int, bought: int, no_cash: int, free_cash: float}> Per Shadow.
     */
    public function run(?int $shadowId = null, ?int $now = null): array
    {
        if (!$this->settings->isActive()) {
            return [];
        }
        $this->salesCache = [];
        $shadows = $this->shadows->active(gmdate('Y-m-d H:i:s', $now ?? time()));
        $shares = $this->questionShares($shadows);

        $summary = [];
        $failure = null;
        foreach ($shadows as $shadow) {
            $id = $shadow['shadow_id'];
            if ($shadowId !== null && $id !== $shadowId) {
                continue;
            }
            try {
                // Claude can take minutes over one Shadow's picks, so the next starts from the time and prices now.
                $summary[$id] = $this->runShadow($shadow, $shares[$id], $now ?? time());
            } catch (Throwable $error) {
                $this->logger->error('GhostFrog Shadow decision run failed for {shadow}: {message}',
                    ['shadow' => $shadow['name'], 'message' => $error->getMessage()]);
                $failure ??= $error;
            }
        }
        if ($failure !== null) {
            throw $failure;
        }
        return $summary;
    }

    /**
     * @param list<array> $shadows From Shadows::active().
     * @return array<int, int> Shadow ID => Claude's questions per day.
     */
    private function questionShares(array $shadows): array
    {
        $limits = [];
        foreach ($shadows as $shadow) {
            $own = $shadow['settings']['claude/daily_limit'] ?? null;
            $limits[$shadow['shadow_id']] = is_numeric($own) ? (int)$own : null;
        }
        return Allowance::shares($this->review->dailyLimit(), $limits);
    }

    /** New questions a Shadow may ask now. Each costs API credit, so they are limited over any 24 hours. */
    private function questionsLeft(int $shadowId, int $share, int $now): int
    {
        $since = $now - 86400;
        return Allowance::left($this->review->dailyLimit(), $this->reviewer->askedSince($since), $share,
            $this->reviewer->askedSince($since, $shadowId));
    }

    /** The listings one Shadow looks at: auctions ending in the window and, when it takes them, Buy It Now ones. */
    private function listings(int $shadowId, array $settings, int $now): array
    {
        $listings = $this->listingsBetween($shadowId, gmdate('Y-m-d H:i:s', $now),
            gmdate('Y-m-d H:i:s', $now + $settings['general/decision_window_minutes'] * 60));
        if ($settings['general/buy_now']) {
            $listings += $this->candidates->allBuyNowSeenSince(
                gmdate('Y-m-d H:i:s', $now - self::BUY_NOW_SEEN_MINUTES * 60));
        }
        return $listings;
    }

    /** The Shadow's own list in the window when the Shadow List is on, else core's Opportunities index. */
    private function listingsBetween(int $shadowId, string $fromUtc, string $untilUtc): array
    {
        if (!$this->settings->listEnabled()) {
            return $this->candidates->endingBetween($fromUtc, $untilUtc);
        }
        $ids = array_flip($this->list->idsEndingBetween($shadowId, $fromUtc, $untilUtc));
        return $ids === [] ? [] : array_intersect_key($this->candidates->allEndingBetween($fromUtc, $untilUtc), $ids);
    }

    /** @param array $shadow A row from Shadows::active(). */
    private function runShadow(array $shadow, int $questionShare, int $now): array
    {
        $shadowId = $shadow['shadow_id'];
        $potId = $shadow['pot_id'];
        $start = $shadow['starting_capital'];
        $this->cash->ensureCapital($potId, $start, $shadow['start_date']);
        // Limits follow what the pot is worth now, so it grows with profits and shrinks with losses.
        $capital = $this->cash->potValue($potId);
        $settings = $this->review->apply($this->settings->resolve($shadow['settings']));
        $listings = $this->listings($shadowId, $settings, $now);
        $snapshot = $settings + ['shadow/shadow_id' => $shadowId, 'shadow/name' => $shadow['name'],
            'pot/pot_id' => $potId, 'pot/starting_capital' => $start, 'pot/value' => $capital,
            'pot/name' => $shadow['pot_name']];

        $db = $this->resource->getConnection();
        $existing = $listings === [] ? [] : $db->fetchAssoc($db->select()
            ->from($this->resource->getTableName(self::TABLE), ['listing_id', 'decision_id', 'outcome', 'evaluations'])
            ->where('pot_id = ?', $potId)->where('listing_id IN (?)', array_keys($listings)));

        $evaluated = [];
        foreach ($listings as $id => $listing) {
            if (($existing[$id]['outcome'] ?? null) === Selector::BOUGHT) {
                continue;
            }
            $evaluation = $this->evaluate($listing, $settings, $capital, $now);
            if (!isset($existing[$id]) && self::awaitsPriceCheck($evaluation['reason'], (string)$listing['end_time'],
                $now)) {
                continue;
            }
            // Core sees thousands of Buy It Now listings a day, so only those worth buying at their price are logged.
            if (!isset($existing[$id]) && self::isBuyNow($listing) && $evaluation['reason'] !== null) {
                continue;
            }
            $evaluated[$id] = $evaluation;
        }

        $free = $this->cash->balance($potId);
        $questionsLeft = $this->questionsLeft($shadowId, $questionShare, $now);
        ['selected' => $selected, 'evaluated' => $evaluated, 'reviews' => $reviews] = $this->choose($listings,
            $evaluated, $snapshot, $free, $this->committedByCategory($potId), $questionsLeft, $now);

        $counts = ['candidates' => count($evaluated), 'bought' => 0, 'no_cash' => 0, 'free_cash' => $free];
        $bought = [];
        $boughtIds = [];
        $db->beginTransaction();
        try {
            $db->insert($this->resource->getTableName(self::RUNS), [
                'shadow_id' => $shadowId, 'pot_id' => $potId, 'run_at' => gmdate('Y-m-d H:i:s', $now), 'free_cash' => $free,
            ]);
            $runId = (int)$db->lastInsertId();
            foreach ($evaluated as $id => $evaluation) {
                $choice = $selected[$id] ?? ['outcome' => Selector::SKIPPED, 'reason' => $evaluation['reason']];
                $decisionId = $this->saveDecision($runId, $listings[$id], $evaluation, $choice, $snapshot,
                    $existing[$id] ?? null, $now);
                if (isset($reviews[$id])) {
                    $this->reviewer->store($decisionId, $reviews[$id]);
                }
                if ($choice['reason'] === 'no_cash') {
                    ++$counts['no_cash'];
                }
                if ($choice['outcome'] === Selector::BOUGHT && $this->openItem($potId, $decisionId, $listings[$id],
                    $evaluation, $now)) {
                    ++$counts['bought'];
                    $bought[] = $listings[$id] + $evaluation;
                    $boughtIds[] = $decisionId;
                }
            }
            $db->update($this->resource->getTableName(self::RUNS), [
                'candidates' => $counts['candidates'], 'bought' => $counts['bought'], 'no_cash' => $counts['no_cash'],
            ], ['run_id = ?' => $runId]);
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }

        if (!$settings['claude/must_agree']) {
            // The bids are committed, so Claude's second opinion is recorded only; it cannot change them.
            $this->reviewer->reviewBids($boughtIds, $questionsLeft, $now);
        }

        if ($settings['alerts/slack_on_buy']) {
            foreach ($bought as $buy) {
                $this->alerts->buy($shadow['name'], $buy);
            }
        }
        return $counts;
    }

    /**
     * Picks which evaluated listings to buy: best score first, within the cash and limits, and only those Claude
     * agrees to when it must. Saves nothing, so Live Trading chooses real buys with the same code.
     *
     * @param array<int, array> $evaluated Listing ID => evaluate()'s result.
     * @param array $snapshot The trader's settings, with pot/pot_id, pot/value and shadow/shadow_id.
     * @param array<string, float> $committed Cash already committed per category.
     * @param int $questionsLeft New questions that may be put to Claude.
     * @param int|null $maxPicks The most to buy now; null is no limit.
     * @return array{selected: array<int, array{outcome: string, reason: string}>, evaluated: array<int, array>,
     *     reviews: array<int, array>} The choices, the evaluations with Claude's view in them, and the review rows
     *     not stored yet.
     */
    public function choose(array $listings, array $evaluated, array $snapshot, float $free, array $committed,
        int $questionsLeft, int $now, ?int $maxPicks = null): array
    {
        $potId = (int)$snapshot['pot/pot_id'];
        $capital = (float)$snapshot['pot/value'];
        $passing = [];
        foreach ($evaluated as $id => $evaluation) {
            if ($evaluation['reason'] === null) {
                $passing[] = ['key' => $id, 'category' => $listings[$id]['source'], 'score' => $evaluation['score'],
                    'reserve' => $evaluation['reserve']];
            }
        }
        $reviews = [];
        if (!$snapshot['claude/must_agree']) {
            $selected = Selector::select($passing, $free, $capital, $snapshot['capital/max_item_percent'],
                $snapshot['capital/max_category_percent'], $committed, $maxPicks);
            return ['selected' => $selected, 'evaluated' => $evaluated, 'reviews' => $reviews];
        }
        // Claude is asked before anything is saved, so a bid it rejects is never placed. A bid it rejects frees
        // its cash for the next best auction, which is then put to Claude in turn.
        $selected = Selector::selectAgreed($passing, $free, $capital, $snapshot['capital/max_item_percent'],
            $snapshot['capital/max_category_percent'], $committed,
            function ($id) use (&$evaluated, &$reviews, &$questionsLeft, $potId, $listings, $snapshot, $now): array {
                // An answer given before core had the seller's description does not stand: Claude never saw it.
                $earlier = $this->reviewer->earlierAnswer($potId, (int)$id, (string)$listings[$id]['model_key'],
                    self::detailsSince($listings[$id]));
                if ($earlier === null) {
                    if ($questionsLeft <= 0) {
                        return ['agree' => false, 'reserve' => (float)$evaluated[$id]['reserve'],
                            'result' => ['outcome' => Selector::SKIPPED, 'reason' => self::CLAUDE_LIMIT]];
                    }
                    --$questionsLeft;
                }
                [$choice, $evaluated[$id], $fresh] = $this->askClaude($earlier, $listings[$id], $evaluated[$id],
                    ['outcome' => Selector::BOUGHT, 'reason' => 'bought'], $snapshot, $now);
                if ($fresh !== null) {
                    $reviews[$id] = $fresh;
                }
                return ['agree' => $choice['outcome'] === Selector::BOUGHT,
                    'reserve' => (float)$evaluated[$id]['reserve'], 'result' => $choice];
            }, $maxPicks);
        return ['selected' => $selected, 'evaluated' => $evaluated, 'reviews' => $reviews];
    }

    /**
     * Applies shadow's evidence checks and prices one candidate. A non-null reason means skipped.
     *
     * @return array{reason: ?string, ...}
     */
    /**
     * @param array{cost: float, days: float}|null $repair For a faulty listing with repairs on: the repair cost
     *     and days from Claude. Null uses the repair buffer as a first guess until Claude has answered.
     */
    public function evaluate(array $listing, array $settings, float $capital, int $now, ?array $repair = null,
        bool $evidence = true): array
    {
        $grade = (string)$listing['condition_grade'];
        // A faulty listing, with repairs on, is valued as a working one with the repair as an extra cost. Buy It
        // Now takes working items only: Claude turned down every faulty one in its first run.
        $repairing = $grade === 'F' && ($settings['claude/repairs'] ?? false) && !self::isBuyNow($listing);
        $saleGrade = $repairing ? 'B' : $grade;
        $repairCost = $repairing ? (float)($repair['cost'] ?? ($settings['claude/repair_buffer'] ?? 0)) : 0.0;
        $repairDays = $repairing ? (float)($repair['days'] ?? 0) : 0.0;
        $confidences = array_filter([$listing['text_confidence'], $listing['visual_confidence']],
            static fn($value) => $value !== null);
        $confidence = $confidences === [] ? null : min($confidences);
        $priceAt = strtotime(($listing['last_price_checked_at'] ?: $listing['last_seen_at']) . ' UTC') ?: 0;
        if (self::isBuyNow($listing)) {
            // A Buy It Now price only changes when the seller revises it, so the latest sighting dates it.
            $priceAt = max($priceAt, strtotime($listing['last_seen_at'] . ' UTC') ?: 0);
        }
        $evaluation = [
            'reason' => null,
            'grade_confidence' => $confidence,
            'price_age_hours' => round(($now - $priceAt) / 3600, 2),
            'comp_count' => 0, 'prior_sales' => [], 'predicted_resale' => null, 'expected_price' => null,
            'max_bid' => null, 'cautious_profit' => null, 'roi_percent' => null, 'cycle_days' => null,
            'score' => null, 'reserve' => null, 'days_to_sell' => null, 'costs' => null,
            'repair' => $repairing ? ['sale_grade' => $saleGrade, 'cost' => $repairCost, 'days' => $repairDays,
                'from_claude' => $repair !== null] : null,
        ];
        $skip = static fn(string $reason): array => ['reason' => $reason] + $evaluation;

        $categories = $settings['general/categories'];
        if ($categories !== [] && !in_array($listing['source'], $categories, true)) {
            return $skip('category_disabled');
        }
        if (!in_array($grade, ['A', 'B', 'C'], true) && !$repairing) {
            // Faulty listings are valued only against faulty sales; shadow does not trade them in this build.
            return $skip('faulty_excluded');
        }
        if (self::isBuyNow($listing) && !empty($listing['is_accessory'])) {
            return $skip(self::NOT_THE_ITEM);
        }
        // Without evidence: only the value, for the Shadow List, which shows what blocks a listing separately.
        if (!$evidence) {
            return $this->value($listing, $settings, $capital, $now, $evaluation, $saleGrade, $repairCost,
                $repairDays);
        }
        // Nothing is bought, and Claude is not asked, until core has the seller's description and has checked it:
        // a title and photos can look fine while the description admits a fault or a repair.
        if (self::detailsPending($listing)) {
            return $skip(self::DETAILS_PENDING);
        }
        if ($evaluation['price_age_hours'] > $settings['evidence/max_price_age_hours']) {
            return $skip('stale_price');
        }
        // When Claude must agree before any bid, it checks the photos and text, so an unsure or doubtful
        // condition goes to Claude instead of stopping the listing here.
        $claudeChecks = (bool)($settings['claude/must_agree'] ?? false);
        $minConfidence = $settings['evidence/min_grade_confidence'];
        if (!$claudeChecks && $minConfidence > 0 && ($confidence === null || $confidence < $minConfidence)) {
            return $skip('low_confidence');
        }
        if (!$claudeChecks && self::needsReview($listing, $repairing)) {
            return $skip('review_needed');
        }
        return $this->value($listing, $settings, $capital, $now, $evaluation, $saleGrade, $repairCost,
            $repairDays);
    }

    /**
     * Whether a stale price is left unrecorded for now. Shadow decides in the same minute core starts the last-hour
     * price check, so a first stale reading waits for that check: a live listing is then priced, and one that has
     * ended or gone leaves the candidates without a decision. Near the end a stale price is recorded, as a miss.
     */
    public static function awaitsPriceCheck(?string $reason, string $endTime, int $now): bool
    {
        $end = strtotime($endTime . ' UTC');
        return $reason === 'stale_price' && $end !== false && $end - $now > self::PRICE_CHECK_GRACE_SECONDS;
    }

    /** Whether core has yet to fetch the listing's details, with the seller's description, and check them. */
    public static function detailsPending(array $listing): bool
    {
        return self::detailsSince($listing) === null;
    }

    /** When core had the listing's description and had checked it, as Y-m-d H:i:s UTC, or null when not yet. */
    public static function detailsSince(array $listing): ?string
    {
        $at = strtotime((string)($listing['details_at'] ?? ''));
        return $at === false ? null : gmdate('Y-m-d H:i:s', $at);
    }

    /**
     * Whether core's review mark stops shadow. Core marks faulty listings for review; with repairs on, that is
     * the item shadow wants, and Claude checks the photos and must agree before it bids, so the mark is ignored.
     */
    public static function needsReview(array $listing, bool $repairing): bool
    {
        return !$repairing && ($listing['text_review'] || $listing['visual_review']);
    }

    /** Values a candidate that passed the evidence checks: comparables, profit, ROI, item cap and max bid. */
    private function value(array $listing, array $settings, float $capital, int $now, array $evaluation,
        string $saleGrade, float $repairCost, float $repairDays): array
    {
        $skip = static fn(string $reason): array => ['reason' => $reason] + $evaluation;
        // Only sales verified before the decision value the item.
        $sales = self::recentOrAll($this->priorSales((string)$listing['model_key'], $saleGrade, $now), $now,
            max(1, $settings['evidence/min_comparables']));
        $evaluation['comp_count'] = count($sales);
        $evaluation['prior_sales'] = array_map(static fn(array $sale): array =>
            [$sale['listing_id'], $sale['final_price'], $sale['end_time']], $sales);
        if (count($sales) < max(1, $settings['evidence/min_comparables'])) {
            return $skip('few_comparables');
        }
        $predicted = Statistics::of($settings['sell/statistic'], array_column($sales, 'final_price'));
        $window = $settings['sell/forward_window_days'];
        $recent = count(array_filter($sales,
            static fn(array $sale): bool => strtotime($sale['end_time'] . ' UTC') >= $now - $window * 86400));
        $daysToSell = Pricer::daysToSell($recent, $window, $settings['sell/max_days_to_sell']);

        $inbound = Pricer::inboundPostage((float)$listing['shipping'], $listing['inbound_postage']);
        $outbound = Pricer::outboundPostage($settings, (string)$listing['source'], (float)$listing['shipping'],
            $listing['inbound_postage']);
        // The repair is paid up front like inbound postage, so it is part of the buy cost.
        $pricer = new Pricer($settings, (float)$listing['selling_fee_percent'], $inbound + $repairCost, $outbound,
            Pricer::gradeRisk($settings, $saleGrade));
        $price = (float)$listing['price_current'];
        $expected = (int)$listing['bids_count'] > 0 ? BidIncrements::next($price) : $price;
        $profit = $pricer->cautiousProfit($predicted, $expected);
        $cycle = round(Pricer::cycleDays($settings, $daysToSell) + $repairDays, 2);
        $evaluation = [
            'predicted_resale' => $predicted,
            'expected_price' => $expected,
            'cautious_profit' => $profit,
            'roi_percent' => $pricer->roiPercent($profit, $expected),
            'cycle_days' => $cycle,
            'days_to_sell' => $daysToSell,
            'score' => Pricer::score($profit, $pricer->buyCost($expected), $cycle),
            'costs' => [
                'inbound_postage' => $inbound,
                'repair_cost' => $repairCost,
                'repair_days' => $repairDays,
                'outbound_postage' => $outbound,
                'selling_fee_percent' => (float)$listing['selling_fee_percent'],
                'grade_risk_percent' => $pricer->gradeRiskPercent(),
                'cautious_sell_price' => $pricer->cautiousSellPrice($predicted),
                'buy_cost_at_expected' => $pricer->buyCost($expected),
                'sales_in_window' => $recent,
                // Before any caution, so it is the same for every Shadow and can be put to Claude.
                'net_at_predicted_resale' => $pricer->saleNet($predicted)['net'],
            ] + $pricer->saleNet($pricer->cautiousSellPrice($predicted)),
        ] + $evaluation;
        $skip = static fn(string $reason): array => ['reason' => $reason] + $evaluation;

        if (self::isBuyNow($listing) && $price < self::BUY_NOW_MIN_PRICE_SHARE * $predicted) {
            return $skip(self::NOT_THE_ITEM);
        }
        if ($profit < $settings['capital/min_cautious_profit']) {
            return $skip('below_profit');
        }
        if ($evaluation['roi_percent'] < $settings['capital/min_roi_percent']) {
            return $skip('below_roi');
        }
        $itemCap = $capital * $settings['capital/max_item_percent'] / 100;
        if ($pricer->buyCost($expected) > $itemCap) {
            return $skip('item_cap');
        }
        $maxBid = $pricer->maxBid($predicted, $itemCap);
        if ($maxBid === null || $maxBid < $expected) {
            return $skip('below_profit');
        }
        // Buy It Now pays the asking price, so that is the "bid" and the cash to hold.
        $evaluation['max_bid'] = self::isBuyNow($listing) ? $expected : $maxBid;
        $evaluation['reserve'] = $pricer->buyCost($evaluation['max_bid']);
        // The most that still breaks even on shadow's numbers: the ceiling when bidding Claude's max bid.
        $evaluation['break_even_bid'] = $pricer->maxBid($predicted, $itemCap, 0.0, 0.0) ?? $maxBid;
        return $evaluation;
    }

    /** Whether a candidate is a Buy It Now listing, bought outright at its asking price. */
    public static function isBuyNow(array $listing): bool
    {
        return ($listing['sale_type'] ?? 'auction') === 'bin';
    }

    /** Forgets cached sold comparables, so a new run sees sales verified since the last one. */
    public function clearCache(): void
    {
        $this->salesCache = [];
    }

    /**
     * The sales from the last RECENT_DAYS when there are at least $min of them, otherwise all of $sales.
     *
     * @param list<array{end_time: string}> $sales
     * @return list<array>
     */
    public static function recentOrAll(array $sales, int $now, int $min): array
    {
        $since = $now - self::RECENT_DAYS * 86400;
        $recent = array_values(array_filter($sales,
            static fn(array $sale): bool => strtotime($sale['end_time'] . ' UTC') >= $since));
        return count($recent) >= $min ? $recent : $sales;
    }

    private function priorSales(string $modelKey, string $grade, int $now): array
    {
        return $this->salesCache["$modelKey|$grade"] ??= $this->comparables->sales($modelKey, $grade,
            gmdate('Y-m-d H:i:s', $now - self::LOOKBACK_DAYS * 86400), gmdate('Y-m-d H:i:s', $now));
    }

    /** Cash committed to open items per category: the reservation while bidding, then the buy cost. */
    private function committedByCategory(int $potId): array
    {
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll($db->select()->from($this->resource->getTableName(self::ITEMS),
            ['category', 'stage', 'reserved', 'buy_cost'])
            ->where('pot_id = ?', $potId)->where('stage IN (?)', Lifecycle::OPEN));
        $committed = [];
        foreach ($rows as $row) {
            $amount = $row['stage'] === 'bidding' ? (float)$row['reserved'] : (float)$row['buy_cost'];
            $committed[$row['category']] = ($committed[$row['category']] ?? 0.0) + $amount;
        }
        return $committed;
    }

    /**
     * Asks Claude about a bid shadow wants to place, or reuses its earlier answer for this listing, and applies
     * the gate: no bid unless Claude also says bid, at the lower of the two max bids or (when set) at Claude's.
     *
     * @param array|null $earlier Reviewer::earlierAnswer() for this listing, from this Shadow or another.
     * @return array{0: array, 1: array, 2: ?array} The choice and evaluation to save, and a review row to store
     *     once the decision has its ID (null when the decision already has the answer).
     */
    private function askClaude(?array $earlier, array $listing, array $evaluation, array $choice, array $snapshot,
        int $now): array
    {
        $review = $earlier;
        $fresh = null;
        if ($review === null || (int)$review['pot_id'] !== $snapshot['pot/pot_id']) {
            $decision = $this->decisionRow(null, $listing, $evaluation, $choice, $snapshot, $now);
            $review = $fresh = $review === null ? $this->reviewer->ask($decision, $now)
                : Reviewer::reuse($review, $decision);
        }
        if ($evaluation['repair'] !== null && ($review['status'] ?? null) === Reviewer::OK) {
            if (!(int)$review['fixable']) {
                $evaluation['claude'] = ['status' => $review['status'], 'verdict' => $review['verdict'],
                    'claude_max_bid' => $review['claude_max_bid'], 'shadow_max_bid' => $evaluation['max_bid'],
                    'reason' => $review['reason'], 'fault' => $review['fault']];
                return [['outcome' => Selector::SKIPPED, 'reason' => Gate::NOT_FIXABLE], $evaluation, $fresh];
            }
            // Value it again with Claude's part price and repair time in place of the first guess.
            $evaluation = $this->evaluate($listing, $snapshot, (float)$snapshot['pot/value'], $now, [
                'cost' => round((float)$review['part_cost'] + (float)$snapshot['claude/repair_buffer'], 2),
                'days' => (float)$review['repair_days'],
            ]);
            if ($evaluation['reason'] !== null) {
                return [['outcome' => Selector::SKIPPED, 'reason' => $evaluation['reason']], $evaluation, $fresh];
            }
        }
        $gate = Gate::decide($review, (float)$evaluation['max_bid'], (float)$evaluation['expected_price'],
            (bool)$snapshot['claude/bid_without_answer'],
            !empty($snapshot['claude/use_claude_bid']) ? (float)$evaluation['break_even_bid'] : null);
        $evaluation['claude'] = [
            'status' => $review['status'], 'verdict' => $review['verdict'], 'claude_max_bid' => $review['claude_max_bid'],
            'shadow_max_bid' => $evaluation['max_bid'], 'break_even_bid' => $evaluation['break_even_bid'],
            'reason' => $review['reason'], 'gate' => $gate,
        ];
        if (!$gate['bid']) {
            return [['outcome' => Selector::SKIPPED, 'reason' => $gate['reason']], $evaluation, $fresh];
        }
        // A Buy It Now price is fixed: Claude's max bid only has to reach it, which the gate checked.
        if (!self::isBuyNow($listing) && abs($gate['max_bid'] - (float)$evaluation['max_bid']) >= 0.005) {
            $evaluation['max_bid'] = $gate['max_bid'];
            $evaluation['reserve'] = round($gate['max_bid'] + (float)$evaluation['costs']['inbound_postage']
                + (float)($evaluation['costs']['repair_cost'] ?? 0), 2);
        }
        return [$choice, $evaluation, $fresh];
    }

    private function saveDecision(int $runId, array $listing, array $evaluation, array $choice,
        array $snapshot, ?array $existing, int $now): int
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $row = $this->decisionRow($runId, $listing, $evaluation, $choice, $snapshot, $now);
        if ($existing === null) {
            $db->insert($table, $row);
            return (int)$db->lastInsertId();
        }
        // Only a skipped row is re-evaluated; the guard keeps a bought decision final.
        $db->update($table, $row + ['evaluations' => (int)$existing['evaluations'] + 1], [
            'decision_id = ?' => (int)$existing['decision_id'], 'outcome = ?' => Selector::SKIPPED,
        ]);
        return (int)$existing['decision_id'];
    }

    /** The decision row as stored, also used to ask Claude before it is saved, and by Live Trading for its picks. */
    public function decisionRow(?int $runId, array $listing, array $evaluation, array $choice,
        array $snapshot, int $now): array
    {
        $evidence = [
            'listing' => $listing,
            'grade_confidence' => $evaluation['grade_confidence'],
            'price_age_hours' => $evaluation['price_age_hours'],
            'prior_sales' => ['columns' => ['listing_id', 'final_price', 'end_time'], 'rows' => $evaluation['prior_sales']],
            'days_to_sell' => $evaluation['days_to_sell'],
            'costs' => $evaluation['costs'],
            'reserve' => $evaluation['reserve'],
            'evaluation_reason' => $evaluation['reason'],
            'claude' => $evaluation['claude'] ?? null,
            'repair' => $evaluation['repair'] ?? null,
            'core_flags' => $listing['core_flags'] ?? [],
        ];
        return [
            'shadow_id' => $snapshot['shadow/shadow_id'],
            'pot_id' => $snapshot['pot/pot_id'],
            'listing_id' => (int)$listing['listing_id'],
            'external_id' => $listing['external_id'],
            'title' => $listing['title'],
            'url' => $listing['url'],
            'category' => $listing['source'],
            'sale_type' => self::isBuyNow($listing) ? 'bin' : 'auction',
            'model_key' => $listing['model_key'],
            'condition_grade' => $listing['condition_grade'],
            'grade_confidence' => $evaluation['grade_confidence'],
            'comp_count' => $evaluation['comp_count'],
            'current_price' => $listing['price_current'],
            'expected_price' => $evaluation['expected_price'],
            'max_bid' => $evaluation['max_bid'],
            'predicted_resale' => $evaluation['predicted_resale'],
            'cautious_profit' => $evaluation['cautious_profit'],
            'roi_percent' => $evaluation['roi_percent'],
            'cycle_days' => $evaluation['cycle_days'],
            'score' => $evaluation['score'],
            'outcome' => $choice['outcome'],
            'reason' => $choice['reason'],
            'auction_end_at' => $listing['end_time'],
            'decided_at' => gmdate('Y-m-d H:i:s', $now),
            'run_id' => $runId,
            'settings_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'evidence' => json_encode($evidence, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
        ];
    }

    private function openItem(int $potId, int $decisionId, array $listing, array $evaluation, int $now): bool
    {
        $db = $this->resource->getConnection();
        $inserted = $db->insertOnDuplicate($this->resource->getTableName(self::ITEMS), [
            'decision_id' => $decisionId,
            'pot_id' => $potId,
            'listing_id' => (int)$listing['listing_id'],
            'category' => $listing['source'],
            'stage' => 'bidding',
            'reserved' => $evaluation['reserve'],
        ], ['decision_id']);
        if ($inserted !== 1) {
            return false;
        }
        $itemId = (int)$db->lastInsertId();
        $this->cash->record($potId, Cash::BID_RESERVE, -$evaluation['reserve'], "reserve:$decisionId",
            gmdate('Y-m-d H:i:s', $now), $itemId,
            sprintf(self::isBuyNow($listing) ? 'Buy It Now £%.2f' : 'Max bid £%.2f', $evaluation['max_bid']));
        return true;
    }
}
