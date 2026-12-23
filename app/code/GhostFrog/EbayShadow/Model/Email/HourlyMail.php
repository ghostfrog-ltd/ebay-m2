<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Email;

use GhostFrog\Ebay\Model\HotPicks\Mailer;
use GhostFrog\EbayShadow\Model\Config\Source\PotStatus;
use GhostFrog\EbayShadow\Model\Decisions;
use GhostFrog\EbayShadow\Model\Engine\Lifecycle;
use GhostFrog\EbayShadow\Model\Pots;
use GhostFrog\EbayShadow\Model\Report;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;

/**
 * The hourly shadow summary: each running pot's money, what its Shadow is bidding on, what it holds, what has sold,
 * and what it looked at in the last hour and day. Sent every time, even when nothing changed. With several Shadows
 * every row says whose it is, and their profits are never added up: two can win the same simulated auction.
 */
class HourlyMail
{
    public function __construct(
        private readonly Report $report,
        private readonly Events $events,
        private readonly ResourceConnection $resource,
        private readonly EmailSettings $settings,
        private readonly Format $format,
        private readonly Mailer $mailer
    ) {
    }

    public function send(): void
    {
        $data = $this->collect();
        $this->mailer->send($this->settings->recipients(), $this->subject($data), $this->html($data),
            $this->text($data));
    }

    /** Every running pot, or only $potId whatever its status (the dashboard shows one pot). */
    public function collect(?int $potId = null): array
    {
        $pots = array_values(array_filter($this->report->pots(), static fn (array $pot): bool => $potId === null
            ? $pot['status'] === PotStatus::RUNNING : (int)$pot['pot_id'] === $potId));
        $potIds = array_map('intval', array_column($pots, 'pot_id'));
        $inPots = static fn (array $rows): array => array_values(array_filter($rows,
            static fn (array $r): bool => in_array((int)$r['pot_id'], $potIds, true)));
        $holding = array_values(array_diff(Lifecycle::OPEN, ['bidding', 'outbound']));
        return [
            'pots' => array_map(fn (array $pot): array => ['name' => Pots::label($pot),
                'hour' => $this->activity((int)$pot['pot_id'], 1),
                'day' => $this->activity((int)$pot['pot_id'], 24),
            ] + $this->report->summary((int)$pot['pot_id']), $pots),
            'bidding' => $inPots($this->events->rows(['bidding'])),
            'holding' => $inPots($this->events->rows($holding)),
            'sold' => $inPots($this->events->rows([...Events::SOLD_STAGES, 'written_off'])),
        ];
    }

    /** @return array{looked: int, bids: int, reasons: array<string, int>} */
    private function activity(int $potId, int $hours): array
    {
        $db = $this->resource->getConnection();
        $reasons = $db->fetchPairs($db->select()
            ->from($this->resource->getTableName(Decisions::TABLE), ['reason', new Expression('COUNT(*)')])
            ->where('pot_id = ?', $potId)
            ->where('decided_at >= ?', gmdate('Y-m-d H:i:s', time() - $hours * 3600))
            ->group('reason')->order(new Expression('COUNT(*) DESC')));
        $reasons = array_map('intval', $reasons);
        $bids = $reasons['bought'] ?? 0;
        unset($reasons['bought']);
        return ['looked' => array_sum($reasons) + $bids, 'bids' => $bids, 'reasons' => $reasons];
    }

    public function subject(array $data): string
    {
        $profits = array_map(static fn (array $pot): string => Format::money($pot['realised'])
            . (self::several($data) ? ' ' . $pot['name'] : ''), $data['pots']);
        return sprintf('Shadow hourly: %d bidding, %d holding, %d sold%s', count($data['bidding']),
            count($data['holding']), count($data['sold']), $profits === [] ? '' : ', profit ' . implode(', ', $profits));
    }

    private static function several(array $data): bool
    {
        return count($data['pots']) > 1;
    }

    /** Whose item it is. */
    private static function owner(array $item): string
    {
        return (string)($item['shadow_name'] ?? $item['pot_name'] ?? '');
    }

    private function potLine(array $s): string
    {
        return sprintf('%s: worth %s (started with %s), cash %s, tied up %s, payouts due %s. Won %d, sold %d, profit so far %s.',
            $s['name'], Format::money($s['value']), Format::money($s['starting_capital']), Format::money($s['cash']),
            Format::money($s['tied_up']), Format::money($s['owed']),
            $s['bought'], $s['sold'], Format::money($s['realised']));
    }

    private function activityLine(string $label, array $a): string
    {
        if ($a['looked'] === 0) {
            return "$label: looked at nothing.";
        }
        $skips = [];
        foreach ($a['reasons'] as $reason => $count) {
            $skips[] = $count . ' ' . Format::reason((string)$reason);
        }
        return sprintf('%s: looked at %d auction%s, bid on %d.%s', $label, $a['looked'], $a['looked'] === 1 ? '' : 's',
            $a['bids'], $skips ? ' Skipped: ' . implode(', ', $skips) . '.' : '');
    }

    private function html(array $data): string
    {
        return $this->format->page($this->sections($data));
    }

    /** The email's body without its page wrapper, so the Shadow dashboard can show the same sections. */
    public function sections(array $data): string
    {
        $f = $this->format;
        $m = static fn (mixed $v): string => $f->e(Format::money($v));
        $h = static fn (string $text): string => '<h3 style="margin:18px 0 4px;font-size:16px">' . $f->e($text) . '</h3>';
        $ends = fn (array $i): string => $this->ends($i);
        // A leading Shadow column, only when there is more than one to tell apart.
        $several = self::several($data);
        $table = static fn (array $head, array $items, callable $cells): string => $f->table(
            $several ? ['Shadow', ...$head] : $head,
            array_map(static fn (array $i): array => $several ? [$f->e(self::owner($i)), ...$cells($i)] : $cells($i),
                $items));
        $out = '';
        foreach ($data['pots'] as $pot) {
            $out .= '<p style="font-size:15px;margin:0 0 6px"><strong>' . $f->e($this->potLine($pot)) . '</strong></p>';
        }
        if ($data['pots'] === []) {
            $out .= '<p>No running pot. Shadow is not trading.</p>';
        }

        $out .= $h('Bidding now (' . count($data['bidding']) . ')');
        $out .= $data['bidding'] === [] ? '<p style="color:#52514e">Nothing.</p>' : $table(
            ['Listing', 'Max bid', 'Current', 'Ends', 'Cautious profit'], $data['bidding'],
            static fn (array $i): array => [$f->link($i), '<strong>' . $m($i['max_bid']) . '</strong>',
                $m($i['current_price']), $f->e($ends($i)), $m($i['cautious_profit'])]);

        $out .= $h('Bought, waiting to sell (' . count($data['holding']) . ')');
        $out .= $data['holding'] === [] ? '<p style="color:#52514e">Nothing.</p>' : $table(
            ['Listing', 'Where it is', 'Cost', 'Expected resale', 'Expected sold by', 'Cautious profit'],
            $data['holding'],
            static fn (array $i): array => [$f->link($i), $f->e(Format::stage((string)$i['stage'])),
                $m($i['buy_cost']), $m($i['predicted_resale']), $f->e($f->when($i['planned_sold_at'])),
                $m($i['cautious_profit'])]);

        $out .= $h('Sold (' . count($data['sold']) . ')');
        $out .= $data['sold'] === [] ? '<p style="color:#52514e">Nothing yet.</p>' : $table(
            ['Listing', 'Cost', 'Sold for', 'Profit', 'Expected', 'Payout'], $data['sold'],
            fn (array $i): array => [$f->link($i), $m($i['buy_cost']), $m($i['sell_price']),
                '<strong>' . $m($i['realised_profit']) . '</strong>', $m($i['cautious_profit']),
                $f->e($this->payout($i))]);

        $out .= $h('What shadow looked at');
        foreach ($this->activityLines($data) as $line) {
            $out .= '<p style="margin:2px 0">' . $f->e($line) . '</p>';
        }
        return $out;
    }

    /** @return list<string> */
    private function activityLines(array $data): array
    {
        $lines = [];
        foreach ($data['pots'] as $pot) {
            $whose = self::several($data) ? $pot['name'] . ', last ' : 'Last ';
            $lines[] = $this->activityLine($whose . 'hour', $pot['hour']);
            $lines[] = $this->activityLine($whose . '24 hours', $pot['day']);
        }
        return $lines ?: ['Nothing.'];
    }

    /** A Buy It Now buy has no end: it waits for core to check eBay that the listing was still for sale. */
    private function ends(array $item): string
    {
        return $item['sale_type'] === 'bin' ? 'Buy It Now, checking eBay'
            : $this->format->when($item['auction_end_at'], true);
    }

    /** Whether a sold item's money has reached the pot yet. */
    private function payout(array $item): string
    {
        return match ($item['stage']) {
            'outbound' => 'Due ' . $this->format->when($item['paid_out_at']),
            'written_off' => 'None, written off',
            default => 'Paid',
        };
    }

    private function text(array $data): string
    {
        $m = static fn (mixed $v): string => Format::money($v);
        $lines = array_map(fn (array $pot): string => $this->potLine($pot), $data['pots']) ?: ['No running pot.'];
        $whose = static fn (array $i): string => self::several($data) ? '[' . self::owner($i) . '] ' : '';
        $lines[] = '';
        $lines[] = 'BIDDING NOW (' . count($data['bidding']) . ')';
        foreach ($data['bidding'] as $i) {
            $i['title'] = $whose($i) . $i['title'];
            $lines[] = $i['sale_type'] === 'bin'
                ? sprintf('- %s: buying it now at %s, checking eBay', $i['title'], $m($i['max_bid']))
                : sprintf('- %s: bid up to %s, current %s, ends %s', $i['title'], $m($i['max_bid']),
                    $m($i['current_price']), $this->ends($i));
        }
        $lines[] = '';
        $lines[] = 'BOUGHT, WAITING TO SELL (' . count($data['holding']) . ')';
        foreach ($data['holding'] as $i) {
            $lines[] = sprintf('- %s: %s, cost %s, expected resale %s by %s', $whose($i) . $i['title'],
                Format::stage((string)$i['stage']), $m($i['buy_cost']), $m($i['predicted_resale']),
                $this->format->when($i['planned_sold_at']));
        }
        $lines[] = '';
        $lines[] = 'SOLD (' . count($data['sold']) . ')';
        foreach ($data['sold'] as $i) {
            $lines[] = sprintf('- %s: cost %s, sold %s, profit %s, payout: %s', $whose($i) . $i['title'], $m($i['buy_cost']),
                $m($i['sell_price']), $m($i['realised_profit']), $this->payout($i));
        }
        $lines[] = '';
        array_push($lines, ...$this->activityLines($data));
        return implode("\n", $lines) . "\n\nShadow is simulated: it never bids or buys on eBay.\n";
    }
}
