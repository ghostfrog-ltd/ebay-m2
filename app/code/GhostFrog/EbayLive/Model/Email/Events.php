<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model\Email;

use GhostFrog\EbayLive\Model\Position;
use GhostFrog\EbayShadow\Model\Email\Format;

/** What has happened to each pick, worked out from where it is now, and how to say it. Pure, for tests. */
final class Events
{
    public const PICK = 'pick';
    public const WON = 'won';
    public const LOST = 'lost';
    public const CANCELLED = 'cancelled';
    public const SOLD = 'sold';
    public const CLOSED = 'closed';
    /** The order they go in one email: what needs you first. */
    public const ORDER = [self::PICK, self::WON, self::LOST, self::CANCELLED, self::SOLD, self::CLOSED];

    /**
     * Every event a pick has reached, each with a key that never changes. "Bid now" is only an event while there
     * is still time to bid, so a late message never asks for a bid on a finished auction.
     *
     * @param array $position From Position::of().
     * @return list<array{key: string, type: string, item: array}>
     */
    public static function of(array $position): array
    {
        $stage = $position['stage'];
        $types = match (true) {
            $stage === Position::BIDDING => [self::PICK],
            $stage === Position::LOST => [self::LOST],
            $stage === Position::CANCELLED => [self::CANCELLED],
            in_array($stage, Position::HOLDING, true) => [self::WON],
            in_array($stage, [Position::SOLD, Position::PAID], true) => [self::WON, self::SOLD],
            in_array($stage, [Position::RETURNED, Position::WRITTEN_OFF], true) => [self::WON, self::CLOSED],
            default => [],
        };
        return array_map(static fn(string $type): array => ['key' => $type . ':' . $position['pick_id'],
            'type' => $type, 'item' => $position], $types);
    }

    /**
     * A headline and detail lines in plain text. Claude's and the repair lines are added by the sender.
     *
     * @param callable(?string, bool): string $when Puts a UTC time into local words; true adds the time left.
     * @return array{0: string, 1: list<string>}
     */
    public static function describe(array $event, callable $when): array
    {
        $i = $event['item'];
        $m = Format::money(...);
        $buyNow = $i['sale_type'] === 'bin';
        return match ($event['type']) {
            self::PICK => $buyNow ? ['buy it now at ' . $m($i['max_bid']), [
                sprintf('Buy It Now for %s on eBay. About %s in all, with fees, postage and any repair.',
                    $m($i['max_bid']), $m($i['reserve'])),
                sprintf('If you have not bought it by %s, its money goes back to the pot.', $when($i['act_by'], false)),
                self::valueLine($i),
            ]] : ['bid up to ' . $m($i['max_bid']), [
                sprintf('Put %s on eBay as your maximum bid. It was at %s, and ends %s.', $m($i['max_bid']),
                    $m($i['current_price']), $when($i['act_by'], true)),
                sprintf('If you win at that, it costs about %s in all, with fees, postage and any repair.', $m($i['reserve'])),
                self::valueLine($i),
            ]],
            self::WON => ['you bought it for ' . $m($i['price_paid']), [
                sprintf('It has cost %s so far, with fees, postage and the costs you entered. Ledger has it as %s.',
                    $m($i['cost']), $i['reference']),
                sprintf('Expected resale %s, cautious profit %s.', $m($i['predicted_resale']), $m($i['expected_profit'])),
            ]],
            self::LOST => ['not bought', [self::lostLine($i)]],
            self::CANCELLED => ['order cancelled', [
                sprintf('eBay shows the order as cancelled, so its %s went back to the pot.', $m($i['reserve'])),
            ]],
            self::SOLD => ['sold for ' . $m($i['sold_for']), [
                sprintf('Profit %s after eBay\'s fees and your costs. It cost %s; the cautious profit was %s.',
                    $m($i['profit']), $m($i['cost']), $m($i['expected_profit'])),
                $i['owed'] > 0 ? sprintf('eBay has still to pay you %s.', $m($i['owed'])) : 'eBay has paid you.',
            ]],
            self::CLOSED => [strtolower(Position::LABELS[$i['stage']]), [
                sprintf('%s %s.', (float)$i['profit'] < 0 ? 'Loss' : 'Profit', $m(abs((float)$i['profit']))),
            ]],
            default => [$event['type'], []],
        };
    }

    /** Why an item was not bought, as far as eBay's final price can tell. */
    public static function lostLine(array $item): string
    {
        $max = Format::money($item['max_bid']);
        if ($item['sale_type'] === 'bin') {
            return "You did not buy it at $max in time.";
        }
        if ($item['went_for'] === null) {
            return "Ledger shows no order for it. The max bid was $max.";
        }
        $price = Format::money($item['went_for']);
        return (float)$item['went_for'] > (float)$item['max_bid']
            ? "It went for $price, above the max bid of $max."
            : "It went for $price and the max bid was $max: either no bid was placed, or somebody had bid higher.";
    }

    private static function valueLine(array $item): string
    {
        return sprintf('Expected resale %s, cautious profit %s at the current price. Grade %s, %d past sales.',
            Format::money($item['predicted_resale']), Format::money($item['cautious_profit']),
            $item['condition_grade'] ?: '?', (int)$item['comp_count']);
    }
}
