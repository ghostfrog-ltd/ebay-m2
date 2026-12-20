<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model;

/**
 * Where one pick has got to, and its money, from the pick itself, the bid eBay showed on it and what Ledger says
 * about that eBay item. Nothing here is stored: Ledger is the only record of what was really bought and sold.
 * Pure, for tests.
 */
final class Position
{
    public const BIDDING = 'bidding';
    public const BID_PLACED = 'bid_placed';
    public const CHECKING = 'checking';
    public const LOST = 'lost';
    public const NO_BID = 'no_bid';
    /** A Buy It Now you left, or an auction eBay could not be asked about. */
    public const NOT_BOUGHT = 'not_bought';
    public const CANCELLED = 'cancelled';
    public const INBOUND = 'inbound';
    public const RECEIVED = 'received';
    public const LISTED = 'listed';
    public const PART_SOLD = 'part_sold';
    public const SOLD = 'sold';
    public const PAID = 'paid';
    public const RETURNED = 'returned';
    public const WRITTEN_OFF = 'written_off';

    public const LABELS = [
        self::BIDDING => 'Bid now',
        self::BID_PLACED => 'You have bid',
        self::CHECKING => 'Ended, waiting for the result',
        self::LOST => 'You bid and lost',
        self::NO_BID => 'You did not bid',
        self::NOT_BOUGHT => 'Not bought',
        self::CANCELLED => 'Order cancelled',
        self::INBOUND => 'On its way to you',
        self::RECEIVED => 'Arrived, to list',
        self::LISTED => 'Listed for sale',
        self::PART_SOLD => 'Partly sold',
        self::SOLD => 'Sold, waiting for eBay to pay',
        self::PAID => 'Sold and paid out',
        self::RETURNED => 'Returned to the seller',
        self::WRITTEN_OFF => 'Written off',
    ];

    /** Still waiting to know whether you bought it, so its cash is held. */
    public const OPEN = [self::BIDDING, self::BID_PLACED, self::CHECKING];
    /** Over without you buying it, so its cash is back in the pot. */
    public const UNBOUGHT = [self::LOST, self::NO_BID, self::NOT_BOUGHT];
    /** Bought and not finished with. */
    public const HOLDING = [self::INBOUND, self::RECEIVED, self::LISTED, self::PART_SOLD];
    /** Finished: sold, sent back or written off. */
    public const DONE = [self::SOLD, self::PAID, self::RETURNED, self::WRITTEN_OFF];

    /**
     * Ledger must have imported purchases this long after an auction ended before "not in Ledger" means "not
     * bought": eBay can take a few minutes to make the order.
     */
    public const LEDGER_MARGIN_SECONDS = 600;
    /** How long after an auction ends to wait for eBay to say whether you bid, when Ledger has no order for it. */
    public const BID_ANSWER_SECONDS = 7200;

    private const STAGES = [
        'purchased' => self::INBOUND, 'in_transit' => self::INBOUND,
        'received' => self::RECEIVED, 'planned' => self::RECEIVED,
        'listed' => self::LISTED, 'partly_sold' => self::PART_SOLD, 'sold' => self::SOLD,
        'written_off' => self::WRITTEN_OFF, 'returned_to_seller' => self::RETURNED,
    ];

    /**
     * @param array $pick A picked row: pick_id, decided_at, act_by, sale_type, reserve, cautious_profit, cautious_net,
     *     repair_cost, bid_status and bid_checked_at.
     * @param list<array> $units PurchaseResultsInterface's units for its eBay item.
     * @param string|null $knownUntil PurchaseResultsInterface::purchasesKnownUntil().
     * @return array The pick, with stage, held, cost (with costs you entered), stock, owed, paid_out, sold_for,
     *     profit, expected_profit, price_paid, reference, stock_unit_id and finished_at.
     */
    public static function of(array $pick, array $units, ?string $knownUntil, int $now): array
    {
        // The same listing can have been bought before Live picked it; that one is not Live's.
        $units = array_values(array_filter($units,
            static fn(array $unit): bool => (string)$unit['purchased_at'] >= (string)$pick['decided_at']));
        $kept = array_values(array_filter($units, static fn(array $unit): bool => !$unit['cancelled']));
        $sum = static fn(string $key): float => round(array_sum(array_column($kept, $key)), 2);
        $money = ['cost' => round($sum('cost') + $sum('other_costs'), 2)];
        foreach (['stock', 'owed', 'paid_out', 'sold_for'] as $key) {
            $money[$key] = $sum($key);
        }
        $profits = array_filter(array_column($kept, 'profit'), static fn($profit): bool => $profit !== null);
        $stage = match (true) {
            $kept !== [] => self::boughtStage($kept, $money['owed']),
            $units !== [] => self::CANCELLED,
            default => self::unboughtStage($pick, $knownUntil, $now),
        };
        $expected = $pick['cautious_profit'] === null ? null : (float)$pick['cautious_profit'];
        if ($kept !== [] && $pick['cautious_net'] !== null) {
            // The price is known now. Until the repair's cost is entered in Ledger, Claude's figure stands in for it.
            $expected = round((float)$pick['cautious_net'] - $sum('cost')
                - max($sum('other_costs'), (float)($pick['repair_cost'] ?? 0)), 2);
        }
        $done = in_array($stage, self::DONE, true);
        return [
            'stage' => $stage,
            'held' => in_array($stage, self::OPEN, true) ? round((float)$pick['reserve'], 2) : 0.0,
            'profit' => $profits === [] ? null : round(array_sum($profits), 2),
            'expected_profit' => $expected,
            'price_paid' => $kept === [] ? null : $sum('item_price'),
            'reference' => $kept[0]['reference'] ?? null,
            'stock_unit_id' => $kept[0]['stock_unit_id'] ?? null,
            'finished_at' => !$done ? null
                : ($kept[0]['last_sold_at'] ?? $kept[0]['received_at'] ?? $kept[0]['purchased_at']),
        ] + $money + $pick;
    }

    /**
     * The pot: cash is the starting money less what is held for bids and what was really spent, plus what eBay has
     * really paid out. What it is worth also counts stock at cost and sales eBay has still to pay for.
     *
     * @param list<array> $positions From of().
     * @return array{start: float, cash: float, held: float, stock: float, owed: float, value: float, spent: float,
     *     profit: float, open: int, picks: int, bought: int, lost: int, done: int}
     */
    public static function pot(float $start, array $positions): array
    {
        $sum = static fn(string $key): float => round(array_sum(array_column($positions, $key)), 2);
        $count = static fn(array $stages): int => count(array_filter($positions,
            static fn(array $position): bool => in_array($position['stage'], $stages, true)));
        $cash = round($start - $sum('held') - $sum('cost') + $sum('paid_out'), 2);
        return [
            'start' => $start,
            'cash' => $cash,
            'held' => $sum('held'),
            'stock' => $sum('stock'),
            'owed' => $sum('owed'),
            'value' => round($cash + $sum('held') + $sum('stock') + $sum('owed'), 2),
            'spent' => $sum('cost'),
            'profit' => $sum('profit'),
            'open' => $count(self::OPEN),
            'picks' => count($positions),
            'bought' => $count([...self::HOLDING, ...self::DONE]),
            'lost' => $count(self::UNBOUGHT),
            'done' => $count(self::DONE),
        ];
    }

    /** @param list<array> $units Not cancelled. With more than one, the one furthest from sold speaks for them. */
    private static function boughtStage(array $units, float $owed): string
    {
        $order = array_keys(self::LABELS);
        $stages = array_map(static fn(array $unit): string => self::STAGES[$unit['status']] ?? self::INBOUND, $units);
        usort($stages, static fn(string $a, string $b): int => array_search($a, $order, true) <=> array_search($b, $order, true));
        return $stages[0] === self::SOLD && $owed < 0.005 ? self::PAID : $stages[0];
    }

    private static function unboughtStage(array $pick, ?string $knownUntil, int $now): string
    {
        $end = (int)strtotime($pick['act_by'] . ' UTC');
        $placed = Bids::placed($pick['bid_status']);
        if ($now < $end) {
            return $placed ? self::BID_PLACED : self::BIDDING;
        }
        $known = $knownUntil === null ? 0 : (int)strtotime($knownUntil . ' UTC');
        return match (true) {
            // When eBay says you won, its order is on the way to Ledger, and the money is spent.
            $known < $end + self::LEDGER_MARGIN_SECONDS, $pick['bid_status'] === Bids::WON => self::CHECKING,
            $pick['sale_type'] === 'bin' => self::NOT_BOUGHT,
            $placed => self::LOST,
            Bids::settled($pick) => self::NO_BID,
            $now < $end + self::BID_ANSWER_SECONDS => self::CHECKING,
            default => self::NOT_BOUGHT,
        };
    }
}
