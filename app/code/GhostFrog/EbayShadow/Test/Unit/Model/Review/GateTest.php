<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model\Review;

use GhostFrog\EbayShadow\Model\Review\Gate;
use PHPUnit\Framework\TestCase;

final class GateTest extends TestCase
{
    public function testBidsOnlyWhenClaudeAgreesAndNeverAboveItsMax(): void
    {
        $bid = ['status' => 'ok', 'verdict' => 'bid', 'claude_max_bid' => '160.00'];
        self::assertSame(['bid' => true, 'max_bid' => 160.0, 'reason' => null], Gate::decide($bid, 177.26, 125.0, false));
        self::assertSame(['bid' => true, 'max_bid' => 150.0, 'reason' => null],
            Gate::decide(['claude_max_bid' => '200'] + $bid, 150.0, 125.0, false), 'never raises shadow\'s bid');
        self::assertSame(['bid' => false, 'max_bid' => null, 'reason' => 'claude_price'],
            Gate::decide(['claude_max_bid' => '120'] + $bid, 177.26, 125.0, false));
        self::assertSame(['bid' => false, 'max_bid' => null, 'reason' => 'claude_skip'],
            Gate::decide(['status' => 'ok', 'verdict' => 'skip', 'claude_max_bid' => '0'], 177.26, 125.0, true));
    }

    public function testClaudesBidUpToBreakEven(): void
    {
        $bid = ['status' => 'ok', 'verdict' => 'bid', 'claude_max_bid' => '90'];
        self::assertSame(['bid' => true, 'max_bid' => 90.0, 'reason' => null], Gate::decide($bid, 60.0, 50.0, false, 110.0),
            'raises shadow\'s bid to Claude\'s');
        self::assertSame(['bid' => true, 'max_bid' => 80.0, 'reason' => null], Gate::decide($bid, 60.0, 50.0, false, 80.0),
            'never above break-even');
        self::assertSame(['bid' => true, 'max_bid' => 90.0, 'reason' => null], Gate::decide($bid, 120.0, 50.0, false, 150.0),
            'lower when Claude is lower');
    }

    public function testNoAnswerFollowsTheSetting(): void
    {
        foreach (['error', 'no_credit', 'bad_key'] as $status) {
            self::assertSame(['bid' => false, 'max_bid' => null, 'reason' => 'claude_no_answer'],
                Gate::decide(['status' => $status], 177.26, 125.0, false));
            self::assertSame(['bid' => true, 'max_bid' => 177.26, 'reason' => null],
                Gate::decide(['status' => $status], 177.26, 125.0, true));
        }
    }
}
