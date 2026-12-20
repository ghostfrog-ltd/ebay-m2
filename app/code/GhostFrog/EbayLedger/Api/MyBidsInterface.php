<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Api;

/**
 * Which auctions you have bid on, as eBay has it now. Read only. For modules such as GhostFrog_EbayLive, which
 * must not talk to your eBay account themselves.
 */
interface MyBidsInterface
{
    public const RUNNING = 'running';
    public const WON = 'won';
    public const LOST = 'lost';

    /**
     * Each auction has: state (one of the above), winning (whether you are the highest bidder; null when eBay does
     * not say) and price_share (your maximum bid divided by the auction's price, null when unknown). It is a share
     * because eBay gives some of these amounts in US dollars even for auctions in pounds.
     *
     * @param int $days How far back to look for auctions that have ended, 1 to 60.
     * @return array<string, array{state: string, winning: ?bool, price_share: ?float}> By eBay item number. An
     *     auction you have not bid on is left out.
     * @throws \RuntimeException When eBay cannot be asked about every buying account, so that an auction missing
     *     from the answer always means no bid.
     */
    public function recent(int $days): array;
}
