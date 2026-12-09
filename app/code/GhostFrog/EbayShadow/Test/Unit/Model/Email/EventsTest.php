<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model\Email;

use GhostFrog\EbayShadow\Model\Email\Events;
use PHPUnit\Framework\TestCase;

final class EventsTest extends TestCase
{
    private static function types(array $row): array
    {
        return array_column(Events::fromRow($row + [
            'item_id' => 7, 'stage' => 'bidding', 'price_paid' => null, 'sale_method' => null, 'stale' => 0,
        ]), 'type');
    }

    public function testBiddingIsJustTheBid(): void
    {
        self::assertSame(['bid'], self::types([]));
    }

    public function testWonLostAndVoid(): void
    {
        self::assertSame(['bid', 'won'], self::types(['stage' => 'inbound', 'price_paid' => '99.99']));
        self::assertSame(['bid', 'lost'], self::types(['stage' => 'lost']));
        self::assertSame(['bid', 'void'], self::types(['stage' => 'void']));
    }

    public function testSoldStaleAndWrittenOff(): void
    {
        self::assertSame(['bid', 'won', 'sold'],
            self::types(['stage' => 'outbound', 'price_paid' => '10', 'sale_method' => 'forward']));
        self::assertSame(['bid', 'won', 'stale'], self::types(['stage' => 'listed', 'price_paid' => '10', 'stale' => 1]));
        // Worked out early, but not sold until the item reaches its sale date.
        self::assertSame(['bid', 'won'],
            self::types(['stage' => 'listed', 'price_paid' => '10', 'sale_method' => 'forward']));
        self::assertSame(['bid', 'won', 'written_off'], self::types([
            'stage' => 'written_off', 'price_paid' => '10', 'sale_method' => 'write_off', 'stale' => 1,
        ]));
    }

    public function testKeysAreStablePerItem(): void
    {
        $events = Events::fromRow(['item_id' => 42, 'stage' => 'lost', 'price_paid' => null, 'sale_method' => null,
            'stale' => 0]);
        self::assertSame(['bid:42', 'lost:42'], array_column($events, 'key'));
    }

    public function testCautiousProfitIsAtThePricePaidOnceWon(): void
    {
        $row = ['cautious_profit' => '115.92', 'cautious_net' => '233.58', 'buy_cost' => '207.10'];
        self::assertSame(26.48, Events::atPricePaid($row)['cautious_profit']);
        $bidding = ['cautious_profit' => '115.92', 'cautious_net' => '233.58', 'buy_cost' => null];
        self::assertSame('115.92', Events::atPricePaid($bidding)['cautious_profit']);
    }
}
