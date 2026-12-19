<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model\Review;

use GhostFrog\EbayShadow\Model\Review\Reviewer;
use PHPUnit\Framework\TestCase;

final class ReviewerTest extends TestCase
{
    private const ANSWER = ['review_id' => '40', 'decision_id' => '7', 'shadow_id' => '1', 'pot_id' => '1',
        'listing_id' => '99', 'prompt_version' => 'v8', 'status' => 'ok', 'verdict' => 'bid', 'claude_max_bid' => '80.00',
        'shadow_max_bid' => '70.00', 'shadow_resale' => '120.00', 'price_at_review' => '50.00', 'shadow_reason' => 'bought',
        'input_tokens' => '11000', 'output_tokens' => '600', 'cache_read_tokens' => '6700',
        'cache_write_tokens' => '0', 'reused_from' => null, 'reviewed_at' => '2026-12-19 08:00:00'];
    private const DECISION = ['shadow_id' => 2, 'pot_id' => 5, 'listing_id' => 99, 'reason' => 'bought',
        'current_price' => 55.0, 'max_bid' => 90.0, 'predicted_resale' => 125.0];

    public function testAnAnswerIsCopiedForAnotherShadow(): void
    {
        $row = Reviewer::reuse(self::ANSWER, self::DECISION);
        self::assertSame([2, 5], [$row['shadow_id'], $row['pot_id']]);
        self::assertSame(['bid', '80.00', 'v8'], [$row['verdict'], $row['claude_max_bid'], $row['prompt_version']]);
        self::assertSame([55.0, 90.0, 125.0], [$row['price_at_review'], $row['shadow_max_bid'], $row['shadow_resale']]);
        self::assertSame(40, $row['reused_from']);
        self::assertNull($row['input_tokens'], 'the cost stays with the Shadow that asked');
        self::assertNull($row['cache_read_tokens'], 'or the copy would count as a cache hit');
        self::assertArrayNotHasKey('review_id', $row);
        self::assertArrayNotHasKey('decision_id', $row);
    }

    public function testACopyOfACopyPointsAtTheOriginal(): void
    {
        $copy = ['review_id' => '41', 'reused_from' => '40'] + self::ANSWER;
        self::assertSame(40, Reviewer::reuse($copy, self::DECISION)['reused_from']);
    }
}
