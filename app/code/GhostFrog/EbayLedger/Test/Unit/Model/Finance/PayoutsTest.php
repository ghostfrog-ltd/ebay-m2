<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Test\Unit\Model\Finance;

use GhostFrog\EbayLedger\Model\Finance\Payouts;
use PHPUnit\Framework\TestCase;

class PayoutsTest extends TestCase
{
    private static function credit(string $order, float $net, string $booked, ?string $payoutId = null, int $account = 1): array
    {
        return ['ebay_order_id' => $order, 'account_id' => $account, 'payout_id' => $payoutId, 'net_amount' => $net, 'booked_at' => $booked];
    }

    private static function payout(string $id, float $amount, string $at, string $status = 'SUCCEEDED', int $account = 1): array
    {
        return ['payout_id' => $id, 'account_id' => $account, 'amount' => $amount, 'status' => $status, 'payout_at' => $at];
    }

    public function testAPayoutNamedOnTheSale(): void
    {
        $this->assertSame(['A' => '2026-12-10'], Payouts::dates(
            [self::credit('A', 50, '2026-12-08', 'P1'), self::credit('B', 50, '2026-12-09', 'P2')], [self::payout('P1', 50, '2026-12-10')]));
    }

    public function testAWithdrawalPaysForTheSaleBeforeIt(): void
    {
        $this->assertSame(['12-34567-00002' => '2026-12-16 22:00:00'], Payouts::dates(
            [self::credit('12-34567-00002', 105, '2026-12-08 11:00:00')], [self::payout('P-2', 105, '2026-12-16 22:00:00')]));
    }

    public function testWithdrawalsCoverTheOldestSalesFirst(): void
    {
        $credits = [self::credit('B', 40, '2026-12-09'), self::credit('A', 60, '2026-12-08'), self::credit('C', 30, '2026-12-12')];
        $this->assertSame(['A' => '2026-12-10'], Payouts::dates($credits, [self::payout('P1', 60, '2026-12-10')]));
        $this->assertSame(['A' => '2026-12-10', 'B' => '2026-12-13', 'C' => '2026-12-13'], Payouts::dates($credits,
            [self::payout('P2', 70, '2026-12-13'), self::payout('P1', 60, '2026-12-10')]));
    }

    public function testOldMoneyAFailedPayoutOrAnotherAccountDoNotPayForASale(): void
    {
        $sale = [self::credit('A', 50, '2026-12-08')];
        $this->assertSame([], Payouts::dates($sale, [self::payout('P0', 500, '2026-12-01')]));
        $this->assertSame([], Payouts::dates($sale, [self::payout('P1', 50, '2026-12-10', 'TERMINAL_FAILED')]));
        $this->assertSame([], Payouts::dates($sale, [self::payout('P1', 50, '2026-12-10', 'SUCCEEDED', 2)]));
    }
}
