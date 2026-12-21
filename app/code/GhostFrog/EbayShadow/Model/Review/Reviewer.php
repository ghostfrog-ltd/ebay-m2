<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Review;

use GhostFrog\Ebay\Api\ListingTextInterface;
use GhostFrog\Ebay\Model\Condition\ImageLoader;
use GhostFrog\Ebay\Model\ResourceModel\Listing;
use GhostFrog\EbayShadow\Model\Config\Settings;
use GhostFrog\EbayShadow\Model\Decisions;
use GhostFrog\EbayShadow\Model\Engine\Selector;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Asks Claude for a second opinion when a Shadow wants to bid, and stores the question and answer.
 *
 * The question is about the listing and reads the same whichever Shadow asks, so one answer serves them all: a
 * Shadow whose listing another has already asked about gets a copy, which costs nothing and does not count
 * towards the questions per day.
 */
class Reviewer
{
    public const TABLE = 'ghostfrog_ebayshadow_review';
    public const OK = 'ok';
    public const ERROR = 'error';
    public const NO_CREDIT = 'no_credit';
    public const BAD_KEY = 'bad_key';
    public const BOUGHT = 'bought';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly ReviewSettings $settings,
        private readonly ClaudeClient $claude,
        private readonly ListingTextInterface $text,
        private readonly LoggerInterface $logger,
        private readonly KeyAlert $keyAlert,
        private readonly ImageLoader $photos,
        private readonly Settings $main
    ) {
    }

    /**
     * Asks about the bids just placed, when Claude need not agree first. Nothing here can change or stop them, and
     * it never throws: a failed question must not affect the decision run.
     *
     * @param list<int> $decisionIds
     * @param int $limit New questions allowed; a bid past it goes without Claude's view unless another Shadow has it.
     * @return array{reviewed: int, failed: int}
     */
    public function reviewBids(array $decisionIds, int $limit, ?int $now = null): array
    {
        $counts = ['reviewed' => 0, 'failed' => 0];
        if ($decisionIds === [] || !$this->settings->enabled()) {
            return $counts;
        }
        $now ??= time();
        try {
            $db = $this->resource->getConnection();
            $decisions = $db->fetchAll($db->select()->from($this->resource->getTableName(Decisions::TABLE))
                ->where('decision_id IN (?)', $decisionIds)->where('outcome = ?', Selector::BOUGHT));
        } catch (Throwable $error) {
            $this->logger->warning('GhostFrog shadow review could not load bids.', ['error' => $error->getMessage()]);
            return $counts;
        }
        foreach ($decisions as $decision) {
            try {
                $earlier = $this->earlierAnswer((int)$decision['pot_id'], (int)$decision['listing_id'],
                    (string)$decision['model_key']);
                if ($earlier !== null) {
                    $this->store((int)$decision['decision_id'], self::reuse($earlier, $decision));
                } elseif ($limit > 0) {
                    --$limit;
                    $this->review($decision, $now);
                } else {
                    continue;
                }
                ++$counts['reviewed'];
            } catch (Throwable $error) {
                ++$counts['failed'];
                $this->logger->warning('GhostFrog shadow review failed.', [
                    'decision' => $decision['decision_id'], 'error' => $error->getMessage(),
                ]);
            }
        }
        return $counts;
    }

    /** Asks about one saved decision row and stores the answer, or the failure. */
    public function review(array $decision, int $now): void
    {
        $row = $this->ask($decision, $now);
        $this->store((int)$decision['decision_id'], $row);
        if ($row['status'] !== self::OK) {
            throw new RuntimeException((string)$row['error']);
        }
    }

    /**
     * Asks Claude about one decision row, saved or not yet saved, and returns the review row to store.
     * Never throws: a failure comes back as a row whose status says why.
     */
    public function ask(array $decision, int $now): array
    {
        $repair = Prompt::isRepair($decision);
        $dock = Prompt::needsDock($decision);
        $row = [
            'shadow_id' => (int)$decision['shadow_id'],
            'pot_id' => (int)$decision['pot_id'],
            'listing_id' => (int)$decision['listing_id'],
            'prompt_version' => Prompt::version($dock),
            'kind' => self::BOUGHT,
            'shadow_reason' => (string)$decision['reason'],
            'price_at_review' => $decision['current_price'],
            'shadow_max_bid' => $decision['max_bid'],
            'shadow_resale' => $decision['predicted_resale'],
            'model' => $this->settings->model(),
            'input' => '{}',
            'reviewed_at' => gmdate('Y-m-d H:i:s', $now),
            'verdict' => null, 'claude_max_bid' => null, 'claude_resale' => null, 'confidence' => null,
            'reason' => null, 'red_flags' => null, 'response' => null, 'input_tokens' => null,
            'output_tokens' => null, 'cache_read_tokens' => null, 'cache_write_tokens' => null,
            'web_searches' => null, 'error' => null, 'status' => self::ERROR,
            'repair' => (int)$repair, 'fixable' => null, 'fault' => null, 'part' => null, 'part_cost' => null,
            'repair_days' => null, 'success_chance' => null, 'reused_from' => null,
        ];
        $main = $this->main->resolve();
        $fail = static fn (string $status, string $error): array =>
            ['status' => $status, 'error' => mb_substr($error, 0, 255)] + $row;
        try {
            $photos = $this->photos((int)$decision['listing_id']);
            $input = Prompt::input($decision, $this->listingText((int)$decision['listing_id']),
                $this->compTitles($decision), array_column($photos, 'url'), $this->settings->repairer(), [
                    'minimum_profit' => $main['capital/min_cautious_profit'],
                    'minimum_roi_percent' => $main['capital/min_roi_percent'],
                ]);
            $row['input'] = json_encode($input, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            $answer = $this->claude->ask(Prompt::system($repair, $dock), Prompt::question($input),
                Prompt::schema($repair, $dock),
                array_map(static fn (array $photo): array => array_diff_key($photo, ['url' => true]), $photos),
                $repair);
        } catch (KeyRejectedException $error) {
            $this->keyAlert->rejected($error->getMessage());
            return $fail(self::BAD_KEY, $error->getMessage());
        } catch (NoCreditException $error) {
            $this->keyAlert->outOfCredit($error->getMessage());
            return $fail(self::NO_CREDIT, $error->getMessage());
        } catch (Throwable $error) {
            return $fail(self::ERROR, $error->getMessage());
        }
        $this->keyAlert->working();
        $row = ['model' => $answer['model'], 'response' => $answer['text'],
            'input_tokens' => $answer['input_tokens'], 'output_tokens' => $answer['output_tokens'],
            'cache_read_tokens' => $answer['cache_read_tokens'],
            'cache_write_tokens' => $answer['cache_write_tokens'],
            'web_searches' => $answer['web_searches']] + $row;
        try {
            $parsed = Prompt::parse($answer['text'], $repair, $dock);
        } catch (RuntimeException $error) {
            return ['status' => self::ERROR, 'error' => mb_substr($error->getMessage(), 0, 255)] + $row;
        }
        return [
            'status' => self::OK,
            'verdict' => $parsed['verdict'],
            'claude_max_bid' => $parsed['max_bid'],
            'claude_resale' => $parsed['resale_estimate'],
            'confidence' => $parsed['confidence'],
            'reason' => $parsed['reason'],
            'red_flags' => json_encode($parsed['red_flags'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ] + ($repair ? [
            'fixable' => (int)$parsed['fixable'], 'fault' => $parsed['fault'], 'part' => $parsed['part'],
            'part_cost' => $parsed['part_cost'], 'repair_days' => $parsed['repair_days'],
            'success_chance' => $parsed['success_chance'],
        ] : []) + $row;
    }

    /** Stores a review row from ask() against its decision, or against none when Live Trading asked. */
    public function store(?int $decisionId, array $row): void
    {
        $this->save(['decision_id' => $decisionId] + $row);
    }

    /** New questions put to Claude since a time, by one Shadow or all, whatever the answer. Copies do not count. */
    public function askedSince(int $since, ?int $shadowId = null): int
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->resource->getTableName(self::TABLE), ['COUNT(*)'])
            ->where('reviewed_at >= ?', gmdate('Y-m-d H:i:s', $since))->where('reused_from IS NULL');
        if ($shadowId !== null) {
            $select->where('shadow_id = ?', $shadowId);
        }
        return (int)$db->fetchOne($select);
    }

    /**
     * Claude's earlier answer about a listing, so it is asked once however often, and by however many Shadows, the
     * listing is evaluated. This pot's own answer comes first. Only a real answer to the same question counts;
     * after a failure the next run asks again.
     *
     * @param string|null $notBefore Y-m-d H:i:s UTC: only an answer given then or later counts, such as one given
     *     once core had the seller's description.
     */
    public function earlierAnswer(int $potId, int $listingId, string $modelKey, ?string $notBefore = null): ?array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->resource->getTableName(self::TABLE))
            ->where('listing_id = ?', $listingId)
            ->where('prompt_version IN (?)', Prompt::reusable(Prompt::needsDock(['model_key' => $modelKey])))
            ->where('status = ?', self::OK)
            ->order([new Expression('pot_id = ' . $potId . ' DESC'), 'review_id DESC'])->limit(1);
        if ($notBefore !== null) {
            $select->where('reviewed_at >= ?', $notBefore);
        }
        $row = $db->fetchRow($select);
        return $row ?: null;
    }

    /**
     * Another pot's answer as a row for this decision, with this Shadow's own price, max bid and resale beside it.
     * The tokens stay with the original, so the cost is counted once.
     */
    public static function reuse(array $answer, array $decision): array
    {
        $original = (int)($answer['reused_from'] ?? 0) ?: (int)$answer['review_id'];
        unset($answer['review_id'], $answer['decision_id']);
        return [
            'shadow_id' => (int)$decision['shadow_id'],
            'pot_id' => (int)$decision['pot_id'],
            'shadow_reason' => (string)$decision['reason'],
            'price_at_review' => $decision['current_price'],
            'shadow_max_bid' => $decision['max_bid'],
            'shadow_resale' => $decision['predicted_resale'],
            'input_tokens' => null,
            'output_tokens' => null,
            'cache_read_tokens' => null,
            'cache_write_tokens' => null,
            'web_searches' => null,
            'reused_from' => $original,
        ] + $answer;
    }

    /** One row per decision and prompt version; asking again (by hand) overwrites it. */
    private function save(array $row): void
    {
        $this->resource->getConnection()->insertOnDuplicate($this->resource->getTableName(self::TABLE), $row,
            array_keys($row));
    }

    /**
     * Up to six of the seller's photos at 800px, downloaded with core's photo loader. No photos is not an
     * error: the question is still asked, and the input records that none were attached.
     *
     * @return list<array{url: string, media_type: string, data: string}>
     */
    private function photos(int $listingId): array
    {
        try {
            $db = $this->resource->getConnection();
            $attrs = json_decode((string)$db->fetchOne($db->select()
                ->from($this->resource->getTableName(Listing::TABLE), ['raw_attrs'])->where('id = ?', $listingId)), true);
            $loaded = is_array($attrs) ? $this->photos->load($attrs) : ['urls' => [], 'images' => []];
        } catch (Throwable $error) {
            $this->logger->info('GhostFrog shadow review: photos could not be loaded.', [
                'listing' => $listingId, 'error' => $error->getMessage(),
            ]);
            return [];
        }
        $photos = [];
        foreach ($loaded['images'] as $index => $data) {
            $type = Prompt::mediaType($data);
            if ($type !== null) {
                $photos[] = ['url' => $loaded['urls'][$index], 'media_type' => $type, 'data' => $data];
            }
        }
        return $photos;
    }

    private function listingText(int $listingId): ?array
    {
        $evidence = $this->text->evidence($listingId);
        return $evidence === null ? null : ($evidence['captured_text'] ?? null);
    }

    /** @return array<int, string> Comparable listing ID => title. */
    private function compTitles(array $decision): array
    {
        $evidence = json_decode((string)$decision['evidence'], true);
        $ids = array_map(static fn(array $row): int => (int)$row[0],
            is_array($evidence) ? ($evidence['prior_sales']['rows'] ?? []) : []);
        if ($ids === []) {
            return [];
        }
        $db = $this->resource->getConnection();
        return $db->fetchPairs($db->select()->from($this->resource->getTableName(Listing::TABLE), ['id', 'title'])
            ->where('id IN (?)', array_slice($ids, -60)));
    }
}
