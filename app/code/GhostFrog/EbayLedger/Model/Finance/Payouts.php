<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Model\Finance;

/**
 * When eBay paid you for each order. eBay names the payout on a sale when it pays out by itself. When sales go into
 * your eBay balance and you withdraw it, it does not, so those withdrawals cover the oldest unpaid sales first.
 * Pure, for tests.
 */
final class Payouts
{
    /**
     * @param list<array> $credits ebay_order_id, account_id, payout_id, net_amount (less refunds) and booked_at.
     * @param list<array> $payouts payout_id, account_id, amount, status and payout_at.
     * @return array<string, string> eBay order ID => UTC time of its payout. Orders still to be paid are left out.
     */
    public static function dates(array $credits, array $payouts): array
    {
        $payouts = array_filter($payouts, static fn(array $payout): bool => !empty($payout['payout_at']));
        $paidAt = array_column($payouts, 'payout_at', 'payout_id');
        $dates = [];
        $waiting = [];
        $named = [];
        foreach ($credits as $credit) {
            $payoutId = (string)($credit['payout_id'] ?? '');
            if ($payoutId === '') {
                $waiting[(int)$credit['account_id']][] = $credit;
                continue;
            }
            $named[$payoutId] = true;
            if (isset($paidAt[$payoutId])) {
                $orderId = (string)$credit['ebay_order_id'];
                $dates[$orderId] = min($dates[$orderId] ?? $paidAt[$payoutId], $paidAt[$payoutId]);
            }
        }
        $withdrawals = array_filter($payouts, static fn(array $payout): bool => !isset($named[$payout['payout_id']])
            && $payout['status'] === 'SUCCEEDED');
        usort($withdrawals, static fn(array $a, array $b): int => $a['payout_at'] <=> $b['payout_at']);
        foreach ($waiting as $accountId => $queue) {
            usort($queue, static fn(array $a, array $b): int => $a['booked_at'] <=> $b['booked_at']);
            $available = 0.0;
            foreach ($withdrawals as $withdrawal) {
                if ((int)$withdrawal['account_id'] !== $accountId) {
                    continue;
                }
                $available += (float)$withdrawal['amount'];
                while ($queue !== [] && $queue[0]['booked_at'] <= $withdrawal['payout_at']
                    && (float)$queue[0]['net_amount'] <= $available + 0.005) {
                    $credit = array_shift($queue);
                    $available -= (float)$credit['net_amount'];
                    $dates[(string)$credit['ebay_order_id']] ??= $withdrawal['payout_at'];
                }
                if ($queue === [] || $queue[0]['booked_at'] > $withdrawal['payout_at']) {
                    // The rest was money from before Ledger's records, so it cannot pay for a later sale.
                    $available = 0.0;
                }
            }
        }
        return $dates;
    }
}
