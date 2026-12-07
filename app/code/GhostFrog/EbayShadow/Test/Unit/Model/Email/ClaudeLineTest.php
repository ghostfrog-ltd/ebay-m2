<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model\Email;

use GhostFrog\EbayShadow\Model\Email\EventMail;
use PHPUnit\Framework\TestCase;

final class ClaudeLineTest extends TestCase
{
    private const NOW = 1_800_000_000;

    private static function bid(array $item): array
    {
        return ['type' => 'bid', 'item' => $item + ['decided_at' => gmdate('Y-m-d H:i:s', self::NOW - 60)]];
    }

    public function testBidWaitsForClaudeOnlyWithinTheWait(): void
    {
        self::assertTrue(EventMail::awaitingClaude(self::bid(['claude_status' => null]), self::NOW));
        self::assertTrue(EventMail::awaitingClaude(self::bid(['claude_status' => 'error', 'claude_attempts' => 1]),
            self::NOW));
        self::assertFalse(EventMail::awaitingClaude(self::bid(['claude_status' => 'ok']), self::NOW));
        self::assertFalse(EventMail::awaitingClaude(self::bid(['claude_status' => 'error', 'claude_attempts' => 3]),
            self::NOW));
        self::assertFalse(EventMail::awaitingClaude(self::bid(['claude_status' => null,
            'decided_at' => gmdate('Y-m-d H:i:s', self::NOW - 601)]), self::NOW));
        self::assertFalse(EventMail::awaitingClaude(['type' => 'won', 'item' => []], self::NOW));
    }

    public function testLine(): void
    {
        self::assertNull(EventMail::claudeLine(['claude_status' => null]));
        self::assertSame('Claude would bid up to £210.00. Looks right.', EventMail::claudeLine([
            'claude_status' => 'ok', 'claude_verdict' => 'bid', 'claude_max_bid' => '210.00',
            'claude_reason' => 'Looks right.', 'claude_flags' => '[]',
        ]));
        self::assertSame('Claude would skip. Box only. Red flags: box only; no phone.', EventMail::claudeLine([
            'claude_status' => 'ok', 'claude_verdict' => 'skip', 'claude_max_bid' => '0.00',
            'claude_reason' => 'Box only.', 'claude_flags' => '["box only","no phone"]',
        ]));
        self::assertSame('Claude: not asked, API credit used up.', EventMail::claudeLine(['claude_status' => 'no_credit']));
    }
}
