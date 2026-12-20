<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model;

use GhostFrog\EbayLedger\Api\MyBidsInterface;
use Magento\Framework\App\ResourceConnection;

/**
 * Asks eBay whether you bid on what Live picked, and notes the answer on the pick. It is asked while an auction
 * runs and once more after it ends, which catches a bid made in the last seconds. Whether you won still comes from
 * Ledger, as that is where the money is.
 */
class Bids
{
    public const NONE = 'none';
    /** There is a bid, but eBay does not say whether it is the highest. */
    public const PLACED = 'placed';
    public const WINNING = 'winning';
    public const OUTBID = 'outbid';
    public const WON = 'won';
    public const LOST = 'lost';

    /** eBay can take a few minutes to move an ended auction to its won or lost list. */
    public const SETTLE_SECONDS = 600;
    /** Give up on an ended auction after this long. */
    private const GIVE_UP_SECONDS = 3 * 86400;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly MyBidsInterface $bids
    ) {
    }

    /** @return int Picks checked. eBay is not asked when there are none to check. */
    public function check(?int $now = null): int
    {
        $now ??= time();
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(Picks::TABLE);
        $picks = array_filter($db->fetchAll($db->select()
            ->from($table, ['pick_id', 'ebay_item_id', 'act_by', 'bid_status', 'bid_price_share', 'bid_checked_at'])
            ->where('outcome = ?', Picks::PICKED)->where('sale_type <> ?', 'bin')
            ->where('act_by > ?', gmdate('Y-m-d H:i:s', $now - self::GIVE_UP_SECONDS))),
            static fn(array $pick): bool => !self::settled($pick));
        if ($picks === []) {
            return 0;
        }
        $found = $this->bids->recent((int)ceil(self::GIVE_UP_SECONDS / 86400) + 1);
        foreach ($picks as $pick) {
            $bid = $found[(string)$pick['ebay_item_id']] ?? null;
            $db->update($table, [
                'bid_status' => self::status($bid, $pick['bid_status'], $now >= self::time($pick['act_by'])),
                'bid_price_share' => $bid['price_share'] ?? $pick['bid_price_share'],
                'bid_checked_at' => gmdate('Y-m-d H:i:s', $now),
            ], ['pick_id = ?' => (int)$pick['pick_id']]);
        }
        return count($picks);
    }

    /** What to note for a pick. Pure, for tests. @param array|null $bid MyBidsInterface's answer, null when no bid. */
    public static function status(?array $bid, ?string $before, bool $ended): string
    {
        if ($bid === null) {
            // While an auction runs, a bid that is gone was cancelled. Once it ends, it may only be between lists.
            return $ended && self::placed($before) ? (string)$before : self::NONE;
        }
        return match ($bid['state']) {
            MyBidsInterface::WON => self::WON,
            MyBidsInterface::LOST => self::LOST,
            default => match ($bid['winning']) {
                true => self::WINNING,
                false => self::OUTBID,
                null => self::PLACED,
            },
        };
    }

    public static function placed(?string $status): bool
    {
        return $status !== null && $status !== self::NONE;
    }

    /** Whether eBay was asked long enough after the auction ended for its answer to be final. */
    public static function settled(array $pick): bool
    {
        return $pick['bid_checked_at'] !== null
            && self::time($pick['bid_checked_at']) >= self::time($pick['act_by']) + self::SETTLE_SECONDS;
    }

    private static function time(?string $utc): int
    {
        return (int)strtotime($utc . ' UTC');
    }
}
