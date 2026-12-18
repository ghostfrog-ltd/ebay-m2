<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Review;

use GhostFrog\Ebay\Api\ListingTextInterface;
use GhostFrog\Ebay\Model\Condition\ImageLoader;
use GhostFrog\Ebay\Model\ResourceModel\Listing;
use GhostFrog\EbayShadow\Model\Decisions;
use GhostFrog\EbayShadow\Model\Engine\Selector;
use Magento\Framework\App\ResourceConnection;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Asks Claude for a second opinion at the moment shadow decides to bid, and stores the question and answer.
 *
 * Called by the decision run for the buys it has just committed, so the bid is already placed and nothing
 * here can change or stop it. Each buy is asked once; a failure is stored and not retried.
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
        private readonly ImageLoader $photos
    ) {
    }

    /**
     * Asks about the bids just placed. Never throws: a failed question must not affect the decision run.
     *
     * @param list<int> $decisionIds
     * @return array{reviewed: int, failed: int}
     */
    public function reviewBids(array $decisionIds, ?int $now = null): array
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
                $this->review($decision, $now);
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
            'output_tokens' => null, 'error' => null, 'status' => self::ERROR,
            'repair' => (int)$repair, 'fixable' => null, 'fault' => null, 'part' => null, 'part_cost' => null,
            'repair_days' => null, 'success_chance' => null,
        ];
        $fail = static fn (string $status, string $error): array =>
            ['status' => $status, 'error' => mb_substr($error, 0, 255)] + $row;
        try {
            $photos = $this->photos((int)$decision['listing_id']);
            $input = Prompt::input($decision, $this->listingText((int)$decision['listing_id']),
                $this->compTitles($decision), array_column($photos, 'url'), $this->settings->repairer());
            $row['input'] = json_encode($input, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            $answer = $this->claude->ask(Prompt::system($repair, $dock), Prompt::question($input),
                Prompt::schema($repair, $dock),
                array_map(static fn (array $photo): array => array_diff_key($photo, ['url' => true]), $photos),
                $repair);
        } catch (KeyRejectedException $error) {
            $this->keyAlert->rejected($error->getMessage());
            return $fail(self::BAD_KEY, $error->getMessage());
        } catch (NoCreditException $error) {
            return $fail(self::NO_CREDIT, $error->getMessage());
        } catch (Throwable $error) {
            return $fail(self::ERROR, $error->getMessage());
        }
        $this->keyAlert->working();
        $row = ['model' => $answer['model'], 'response' => $answer['text'],
            'input_tokens' => $answer['input_tokens'], 'output_tokens' => $answer['output_tokens']] + $row;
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

    /** Stores a review row from ask() against its decision. */
    public function store(int $decisionId, array $row): void
    {
        $this->save(['decision_id' => $decisionId] + $row);
    }

    /** New questions put to Claude since a time, whatever the answer, for the daily limit. */
    public function askedSince(int $since): int
    {
        $db = $this->resource->getConnection();
        return (int)$db->fetchOne($db->select()->from($this->resource->getTableName(self::TABLE), ['COUNT(*)'])
            ->where('reviewed_at >= ?', gmdate('Y-m-d H:i:s', $since)));
    }

    /**
     * Claude's earlier answer for this pot and listing, so a listing shadow keeps re-evaluating is asked once.
     * Only a real answer to the same question counts; after a failure the next run asks again.
     */
    public function earlierAnswer(int $potId, int $listingId, string $modelKey): ?array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()->from($this->resource->getTableName(self::TABLE))
            ->where('pot_id = ?', $potId)->where('listing_id = ?', $listingId)
            ->where('prompt_version = ?', Prompt::version(Prompt::needsDock(['model_key' => $modelKey])))->where('status = ?', self::OK)
            ->order('review_id DESC')->limit(1));
        return $row ?: null;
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
