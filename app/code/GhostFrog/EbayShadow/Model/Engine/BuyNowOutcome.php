<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Engine;

/**
 * Settles a shadow Buy It Now purchase against what really happened to the listing. Pure: no I/O.
 *
 * Shadow buys at the asking price the moment it decides. It got the item unless someone else bought it first, so
 * the purchase stands once core shows the listing was still there after the decision (plus a margin for the
 * time a real purchase takes): it ended later, or core's check found it live on eBay later. A listing that sold
 * or ended before then went to someone else.
 *
 * Being seen in search later proves nothing: search lags eBay by minutes. Listing 733942 sold at 10:07 on
 * 15 Dec 2026 and was still in search results at 10:08.
 */
final class BuyNowOutcome
{
    /** Time a real purchase would take after the decision: Claude's answer and checkout. */
    public const BUY_SECONDS = 120;

    /**
     * @param string $decidedAt When shadow decided to buy, Y-m-d H:i:s UTC.
     * @param float $price The asking price shadow pays.
     * @param array|null $outcome Row from ListingOutcomesInterface, or null when the listing has gone.
     * @return array{result: string, reason: string, price: ?float, final_price: ?float}
     */
    public static function resolve(string $decidedAt, float $price, ?array $outcome, int $now, int $voidAfterDays): array
    {
        $result = static fn(string $result, string $reason, ?float $paid = null, ?float $final = null): array =>
            ['result' => $result, 'reason' => $reason, 'price' => $paid, 'final_price' => $final];
        $decided = strtotime($decidedAt . ' UTC');
        if ($outcome === null || $decided === false) {
            return $result(AuctionOutcome::VOID, 'listing_missing');
        }
        $bought = $decided + self::BUY_SECONDS;
        $final = $outcome['final_price'] !== null && $outcome['final_price'] > 0 ? (float)$outcome['final_price'] : null;
        $status = (string)$outcome['status'];
        $end = $outcome['end_time'] === null ? false : strtotime($outcome['end_time'] . ' UTC');

        if (in_array($status, ['sold', 'ended'], true) && $end !== false) {
            return $end <= $bought
                ? $result(AuctionOutcome::LOST, 'sold_first', null, $final)
                : $result(AuctionOutcome::WON, 'bought_now', round($price, 2), $final);
        }
        $checked = ($outcome['checked_at'] ?? null) === null ? false : strtotime($outcome['checked_at'] . ' UTC');
        if ($status === 'live' && $checked !== false && $checked > $bought) {
            return $result(AuctionOutcome::WON, 'bought_now', round($price, 2));
        }
        if ($now > $decided + $voidAfterDays * 86400) {
            return $result(AuctionOutcome::VOID, 'no_outcome');
        }
        return $result(AuctionOutcome::PENDING, 'awaiting_outcome');
    }
}
