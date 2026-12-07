<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Review;

use GhostFrog\Ebay\Api\ListingTextInterface;
use GhostFrog\Ebay\Model\ResourceModel\Listing;
use GhostFrog\EbayShadow\Model\Config\Settings;
use GhostFrog\EbayShadow\Model\Decisions;
use GhostFrog\EbayShadow\Model\Engine\Selector;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\FlagManager;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Asks Claude for a second opinion on shadow's buys, and on its near misses, and stores every answer.
 *
 * Watch only: nothing here changes a decision. Each decision is asked once per prompt version while its
 * auction is still live; a failed call is retried on later runs up to MAX_ATTEMPTS. When the credit runs out,
 * asking pauses for PAUSE_SECONDS so a used-up month does not mean a failed call every minute.
 */
class Reviewer
{
    public const TABLE = 'ghostfrog_ebayshadow_review';
    public const OK = 'ok';
    public const ERROR = 'error';
    public const NO_CREDIT = 'no_credit';
    public const BOUGHT = 'bought';
    public const NEAR_MISS = 'near_miss';
    /** Skips caused only by money rules, so the listing itself passed every evidence check. */
    public const NEAR_MISS_REASONS = ['below_profit', 'below_roi', 'item_cap'];
    public const MAX_ATTEMPTS = 3;
    public const PAUSED_FLAG = 'ghostfrog_ebayshadow_claude_paused_until';
    private const PAUSE_SECONDS = 3600;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Settings $shadow,
        private readonly ReviewSettings $settings,
        private readonly ClaudeClient $claude,
        private readonly ListingTextInterface $text,
        private readonly FlagManager $flags,
        private readonly LoggerInterface $logger
    ) {
    }

    /** @return array{reviewed: int, failed: int, no_credit: bool, paused: bool} */
    public function run(?int $limit = null, ?int $now = null): array
    {
        $counts = ['reviewed' => 0, 'failed' => 0, 'no_credit' => false, 'paused' => false];
        if (!$this->shadow->isActive() || !$this->settings->enabled()) {
            return $counts;
        }
        $now ??= time();
        if ((int)$this->flags->getFlagData(self::PAUSED_FLAG) > $now) {
            $counts['paused'] = true;
            return $counts;
        }
        foreach ($this->due($limit ?? $this->settings->batch(), $now) as $decision) {
            try {
                $this->review($decision, $now);
                ++$counts['reviewed'];
            } catch (NoCreditException) {
                $counts['no_credit'] = true;
                $this->flags->saveFlag(self::PAUSED_FLAG, $now + self::PAUSE_SECONDS);
                $this->logger->info('GhostFrog shadow: Claude credit used up; pausing reviews for an hour.');
                break;
            } catch (Throwable $error) {
                ++$counts['failed'];
                $this->logger->warning('GhostFrog shadow review failed.', [
                    'decision' => $decision['decision_id'], 'error' => $error->getMessage(),
                ]);
            }
        }
        return $counts;
    }

    /** Decisions still waiting for an answer: buys first, then the auctions ending soonest. */
    public function due(int $limit, int $now): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()
            ->from(['d' => $this->resource->getTableName(Decisions::TABLE)])
            ->joinLeft(['r' => $this->resource->getTableName(self::TABLE)],
                $db->quoteInto('r.decision_id = d.decision_id AND r.prompt_version = ?', Prompt::VERSION), [])
            ->where('d.auction_end_at > ?', gmdate('Y-m-d H:i:s', $now))
            ->where('r.review_id IS NULL OR (r.status <> ? AND r.attempts < ' . self::MAX_ATTEMPTS . ')', self::OK)
            ->order(new Expression($db->quoteInto('d.outcome = ? DESC', Selector::BOUGHT)))
            ->order('d.auction_end_at ASC')
            ->limit($limit);
        if ($this->settings->nearMisses()) {
            $select->where($db->quoteInto('d.outcome = ?', Selector::BOUGHT) . ' OR '
                . $db->quoteInto('(d.outcome = ?', Selector::SKIPPED) . ' AND '
                . $db->quoteInto('d.reason IN (?))', self::NEAR_MISS_REASONS));
        } else {
            $select->where('d.outcome = ?', Selector::BOUGHT);
        }
        return $db->fetchAll($select);
    }

    /** Asks about one decision row and stores the answer, or the failure. */
    public function review(array $decision, int $now): void
    {
        $input = Prompt::input($decision, $this->listingText((int)$decision['listing_id']),
            $this->compTitles($decision));
        $row = [
            'decision_id' => (int)$decision['decision_id'],
            'pot_id' => (int)$decision['pot_id'],
            'listing_id' => (int)$decision['listing_id'],
            'prompt_version' => Prompt::VERSION,
            'kind' => $decision['outcome'] === Selector::BOUGHT ? self::BOUGHT : self::NEAR_MISS,
            'shadow_reason' => (string)$decision['reason'],
            'price_at_review' => $decision['current_price'],
            'shadow_max_bid' => $decision['max_bid'],
            'shadow_resale' => $decision['predicted_resale'],
            'model' => $this->settings->model(),
            'input' => json_encode($input, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            'reviewed_at' => gmdate('Y-m-d H:i:s', $now),
            'verdict' => null, 'claude_max_bid' => null, 'claude_resale' => null, 'confidence' => null,
            'reason' => null, 'red_flags' => null, 'response' => null, 'input_tokens' => null,
            'output_tokens' => null, 'error' => null,
        ];
        try {
            $answer = $this->claude->ask(Prompt::SYSTEM, Prompt::question($input), Prompt::schema());
        } catch (NoCreditException $error) {
            $this->save(['status' => self::NO_CREDIT, 'error' => mb_substr($error->getMessage(), 0, 255)] + $row,
                false);
            throw $error;
        } catch (RuntimeException $error) {
            $this->save(['status' => self::ERROR, 'error' => mb_substr($error->getMessage(), 0, 255)] + $row, true);
            throw $error;
        }
        $row = ['model' => $answer['model'], 'response' => $answer['text'],
            'input_tokens' => $answer['input_tokens'], 'output_tokens' => $answer['output_tokens']] + $row;
        try {
            $parsed = Prompt::parse($answer['text']);
        } catch (RuntimeException $error) {
            $this->save(['status' => self::ERROR, 'error' => mb_substr($error->getMessage(), 0, 255)] + $row, true);
            throw $error;
        }
        $this->save([
            'status' => self::OK,
            'verdict' => $parsed['verdict'],
            'claude_max_bid' => $parsed['max_bid'],
            'claude_resale' => $parsed['resale_estimate'],
            'confidence' => $parsed['confidence'],
            'reason' => $parsed['reason'],
            'red_flags' => json_encode($parsed['red_flags'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ] + $row, true);
    }

    /** One row per decision and prompt version; a retry overwrites it and, if it counts, adds an attempt. */
    private function save(array $row, bool $countAttempt): void
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $existing = $db->fetchOne($db->select()->from($table, ['attempts'])
            ->where('decision_id = ?', $row['decision_id'])->where('prompt_version = ?', $row['prompt_version']));
        if ($existing === false) {
            $db->insert($table, $row + ['attempts' => $countAttempt ? 1 : 0]);
            return;
        }
        $db->update($table, $row + ['attempts' => (int)$existing + ($countAttempt ? 1 : 0)], [
            'decision_id = ?' => $row['decision_id'], 'prompt_version = ?' => $row['prompt_version'],
        ]);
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
