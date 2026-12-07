<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Review;

/**
 * Whether shadow may bid, given Claude's answer: only when Claude also says bid, and never above Claude's max
 * bid. Claude can lower or block a bid but never raise it. Pure, so it can be tested on its own.
 */
final class Gate
{
    public const SKIP = 'claude_skip';
    public const PRICE = 'claude_price';
    public const NO_ANSWER = 'claude_no_answer';
    public const NOT_FIXABLE = 'claude_not_fixable';

    /**
     * @param array $review A review row from Reviewer::ask() or an earlier stored answer.
     * @return array{bid: bool, max_bid: ?float, reason: ?string}
     */
    public static function decide(array $review, float $shadowMaxBid, float $expectedPrice, bool $bidWithoutAnswer): array
    {
        if (($review['status'] ?? null) !== Reviewer::OK) {
            return $bidWithoutAnswer
                ? ['bid' => true, 'max_bid' => $shadowMaxBid, 'reason' => null]
                : ['bid' => false, 'max_bid' => null, 'reason' => self::NO_ANSWER];
        }
        if ($review['verdict'] !== 'bid') {
            return ['bid' => false, 'max_bid' => null, 'reason' => self::SKIP];
        }
        $maxBid = round(min($shadowMaxBid, (float)$review['claude_max_bid']), 2);
        if ($maxBid < $expectedPrice) {
            return ['bid' => false, 'max_bid' => null, 'reason' => self::PRICE];
        }
        return ['bid' => true, 'max_bid' => $maxBid, 'reason' => null];
    }
}
