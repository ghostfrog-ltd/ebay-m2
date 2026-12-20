<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Test\Unit\Model\Email;

use GhostFrog\EbayLive\Model\Email\Card;
use GhostFrog\EbayLive\Model\Email\ResultCard;
use PHPUnit\Framework\TestCase;

final class ResultCardTest extends TestCase
{
    /** The first real buy: an Apple Watch at 162.79 and a 7.21 buyer fee. */
    private static function parts(string $type, string $stage, array $changes = [], ?array $answer = null): array
    {
        return ResultCard::parts(['type' => $type, 'item' => $changes + ['stage' => $stage, 'sale_type' => 'bin',
            'category' => 'ebay-apple', 'max_bid' => '182.70', 'reserve' => '190.71', 'current_price' => '182.70',
            'condition_grade' => 'B', 'comp_count' => 34, 'predicted_resale' => '250.44', 'cautious_net' => '211.61',
            'cost' => 170.0, 'price_paid' => 162.79, 'expected_profit' => 41.61, 'reference' => 'GF-000002',
            'sold_for' => 0.0, 'owed' => 0.0, 'profit' => null, 'went_for' => null, 'bid_price_share' => null,
            'evidence_costs' => json_encode(['inbound_postage' => 0, 'repair_cost' => 0, 'cautious_sell_price' => 237.92,
                'selling_fee_percent' => 7.3])]], $answer);
    }

    private static function answer(array $changes = []): array
    {
        return $changes + ['repair' => '0', 'claude_resale' => '245.00', 'reason' => '', 'input' => null,
            'red_flags' => '["May be an Ultra 1"]'];
    }

    public function testBoughtLeadsWithAllYouPaidAndTheProfitAtThat(): void
    {
        $parts = self::parts('won', 'inbound', [], self::answer());
        self::assertSame('£170.00', $parts['amount']);
        self::assertSame(['Should sell for', '£238 to £250'], $parts['figures'][0]);
        self::assertSame(['Profit', '£42 to £53', Card::GREEN], $parts['figures'][1]);
        self::assertSame([['The item', 162.79], ['eBay\'s buyer fee, postage and any costs you entered', 7.21]],
            $parts['sums'][0][1]);
        self::assertSame(['In all', 170.0], $parts['sums'][0][2]);
    }

    public function testWhatToDoNextIsOnlySaidWhileItIsOnItsWay(): void
    {
        $points = self::parts('won', 'inbound', [], self::answer())['points'];
        self::assertStringContainsString('Apple account', $points['Do now'][0]);
        self::assertSame(['May be an Ultra 1'], $points['Check when it arrives']);
        self::assertSame([], self::parts('won', 'inbound', ['category' => 'ebay-consoles'], self::answer())['points']['Do now']);
        self::assertSame([], self::parts('won', 'listed', [], self::answer())['points']);
    }

    public function testARepairStillToPayForIsCounted(): void
    {
        $parts = self::parts('won', 'inbound', ['expected_profit' => 13.61], self::answer(['repair' => '1', 'fault' => 'Fan',
            'part' => 'Fan', 'part_cost' => '18.00', 'repair_days' => '4', 'success_chance' => '0.7']));
        self::assertSame('£170.00', $parts['amount']);
        self::assertSame(['The repair, still to pay for', 28.0], $parts['sums'][0][1][2]);
        self::assertSame(['In all', 198.0], $parts['sums'][0][2]);
        self::assertSame('Profit if fixed', $parts['figures'][1][0]);
        self::assertStringContainsString('Order the part', $parts['points']['Do now'][0]);
    }

    public function testSoldLeadsWithTheProfitAndAddsUp(): void
    {
        $parts = self::parts('sold', 'sold', ['sold_for' => 250.0, 'profit' => 55.5, 'owed' => 225.5]);
        self::assertSame(['You made', '£55.50', Card::GREEN], [$parts['words'], $parts['amount'], $parts['colour']]);
        self::assertSame(['eBay has still to pay you £225.50.'], $parts['more']);
        [, $rows, $total] = $parts['sums'][0];
        self::assertSame([250.0, -24.5, -170.0], array_column($rows, 1));
        self::assertEqualsWithDelta($total[1], array_sum(array_column($rows, 1)), 0.001);
    }

    public function testALossIsSaidPlainly(): void
    {
        $parts = self::parts('closed', 'written_off', ['profit' => -170.0]);
        self::assertSame(['You lost', '£170.00', Card::RED, 'Written off.'],
            [$parts['words'], $parts['amount'], $parts['colour'], $parts['under']]);
        $parts = self::parts('closed', 'returned', ['profit' => 0.0]);
        self::assertSame(['Returned to the seller', null], [$parts['words'], $parts['amount']]);
    }

    public function testNotBoughtSaysTheMoneyIsBackAndAnOfferStillCounts(): void
    {
        $parts = self::parts('lost', 'not_bought');
        self::assertSame('Not bought', $parts['words']);
        self::assertSame('Its £190.71 is back in the pot.', $parts['more'][0]);
        self::assertStringContainsString('offer', $parts['more'][1]);
        self::assertCount(1, self::parts('lost', 'no_bid', ['sale_type' => 'auction'])['more']);
    }
}
