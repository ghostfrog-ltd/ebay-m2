<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Test\Unit\Model;

use GhostFrog\EbayLive\Model\Bids;
use PHPUnit\Framework\TestCase;

final class BidsTest extends TestCase
{
    private static function bid(string $state, ?bool $winning = null): array
    {
        return ['state' => $state, 'winning' => $winning, 'price_share' => null];
    }

    public function testWhatEbaySaysIsNoted(): void
    {
        self::assertSame('winning', Bids::status(self::bid('running', true), null, false));
        self::assertSame('outbid', Bids::status(self::bid('running', false), 'winning', false));
        self::assertSame('placed', Bids::status(self::bid('running'), null, false));
        self::assertSame('won', Bids::status(self::bid('won', true), 'outbid', true));
        self::assertSame('lost', Bids::status(self::bid('lost', false), 'none', true));
        self::assertSame('none', Bids::status(null, null, false));
    }

    public function testABidThatIsGoneWasCancelledOnlyWhileTheAuctionRuns(): void
    {
        self::assertSame('none', Bids::status(null, 'winning', false));
        self::assertSame('winning', Bids::status(null, 'winning', true));
        self::assertSame('none', Bids::status(null, 'none', true));
    }

    public function testTheAnswerIsFinalTenMinutesAfterTheEnd(): void
    {
        $pick = static fn(?string $checked): array => ['act_by' => '2026-12-20 14:00:00', 'bid_checked_at' => $checked];
        self::assertFalse(Bids::settled($pick(null)));
        self::assertFalse(Bids::settled($pick('2026-12-20 14:09:59')));
        self::assertTrue(Bids::settled($pick('2026-12-20 14:10:00')));
    }
}
