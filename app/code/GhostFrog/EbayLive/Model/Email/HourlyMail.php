<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model\Email;

use GhostFrog\Ebay\Model\HotPicks\Mailer;
use GhostFrog\EbayLive\Model\ClaudeCost;
use GhostFrog\EbayLive\Model\Picks;
use GhostFrog\EbayLive\Model\Position;
use GhostFrog\EbayLive\Model\Pot;
use GhostFrog\EbayLive\Model\Settings;
use GhostFrog\EbayLive\Model\Texts;
use GhostFrog\EbayShadow\Model\Email\Format;

/** Live's hourly summary, laid out like Shadow's. The dashboard shows the same sections. */
class HourlyMail
{
    /** How many picks you did not buy are listed, newest first. */
    private const LOST_SHOWN = 10;

    public function __construct(
        private readonly Pot $pot,
        private readonly Picks $picks,
        private readonly ClaudeCost $claudeCost,
        private readonly Settings $settings,
        private readonly Format $format,
        private readonly Page $page,
        private readonly Mailer $mailer,
        private readonly Texts $texts
    ) {
    }

    public function send(): void
    {
        $data = $this->collect();
        $this->mailer->send($this->settings->recipients(), $this->subject($data),
            $this->page->html($this->sections($data)), $this->text($data));
    }

    public function collect(): array
    {
        $positions = $this->pot->positions();
        $in = static fn(array $stages): array => array_values(array_filter($positions,
            static fn(array $position): bool => in_array($position['stage'], $stages, true)));
        return [
            'money' => $this->pot->money($positions),
            'problem' => implode(' ', array_filter([$this->pot->ledgerProblem(),
                $this->pot->bidProblem($positions), $this->texts->problem()])) ?: null,
            'positions' => $positions,
            'bidding' => $in([Position::BIDDING]),
            'placed' => $in([Position::BID_PLACED]),
            'checking' => $in([Position::CHECKING]),
            'holding' => $in(Position::HOLDING),
            'done' => array_reverse($in(Position::DONE)),
            'lost' => array_slice(array_reverse($in([...Position::UNBOUGHT, Position::CANCELLED])), 0, self::LOST_SHOWN),
            'claude' => $this->claudeCost->total(),
            'hour' => $this->picks->activity(1),
            'day' => $this->picks->activity(24),
        ];
    }

    public function subject(array $data): string
    {
        return sprintf('LIVE hourly: %d to bid on, %d bid on, %d holding, %d sold, profit %s', count($data['bidding']),
            count($data['placed']), count($data['holding']), count($data['done']), Format::money($data['money']['profit']));
    }

    /**
     * The email's body without its page wrapper, for the dashboard too.
     *
     * @param callable(int): string|null $ledgerUrl A Ledger stock unit's page; emails have none, as it needs a sign-in.
     */
    public function sections(array $data, ?callable $ledgerUrl = null): string
    {
        $f = $this->format;
        $m = static fn(mixed $value): string => $f->e(Format::money($value));
        $ledger = static function (array $i) use ($f, $ledgerUrl): string {
            $reference = $f->e((string)$i['reference']);
            return $ledgerUrl === null ? $reference
                : '<a href="' . $f->e($ledgerUrl((int)$i['stock_unit_id'])) . '">' . $reference . '</a>';
        };
        $section = static fn(string $title, array $items, string $none, array $head, callable $cells): string =>
            '<h3 style="margin:18px 0 4px;font-size:16px">' . $f->e($title . ' (' . count($items) . ')') . '</h3>'
            . ($items === [] ? '<p style="color:#52514e">' . $f->e($none) . '</p>' : $f->table($head, array_map($cells, $items)));

        $out = $data['problem'] === null ? ''
            : '<p style="padding:8px 12px;background:#fffbe5;border:1px solid #e8d48b">' . $f->e($data['problem']) . '</p>';
        $out .= '<p style="font-size:15px;margin:0 0 6px"><strong>' . $f->e($this->potLine($data['money'])) . '</strong></p>'
            . '<p style="margin:0 0 6px">' . $f->e($this->claudeLine($data)) . '</p>';
        $out .= $section('Bid on these now', $data['bidding'], 'Nothing.',
            ['Listing', 'Your max bid', 'Price when picked', 'Ends', 'Your bid on eBay', 'In all, at most', 'Cautious profit'],
            fn(array $i): array => [$f->link($i), '<strong>' . $m($i['max_bid']) . '</strong>', $m($i['current_price']),
                $f->e($this->ends($i)), $f->e($this->bid($i)), $m($i['held']), $m($i['cautious_profit'])]);
        if ($data['placed'] !== []) {
            $out .= $section('You have bid on these', $data['placed'], '',
                ['Listing', 'Your bid on eBay', 'Live\'s limit', 'Ends', 'Money held'],
                fn(array $i): array => [$f->link($i), '<strong>' . $f->e($this->bid($i)) . '</strong>', $m($i['max_bid']),
                    $f->e($this->ends($i)), $m($i['held'])]);
        }
        if ($data['checking'] !== []) {
            $out .= $section('Ended, waiting for the result', $data['checking'], '',
                ['Listing', 'Your bid on eBay', 'Live\'s limit', 'Ended', 'Money held'],
                fn(array $i): array => [$f->link($i), $f->e($this->bid($i)), $m($i['max_bid']),
                    $f->e($f->when($i['act_by'])), $m($i['held'])]);
        }
        $out .= $section('Bought, waiting to sell', $data['holding'], 'Nothing.',
            ['Listing', 'Ledger', 'Where it is', 'Cost so far', 'Expected resale', 'Cautious profit'],
            static fn(array $i): array => [$f->link($i), $ledger($i), $f->e(Position::LABELS[$i['stage']]), $m($i['cost']),
                $m($i['predicted_resale']), $m($i['expected_profit'])]);
        $out .= $section('Sold', $data['done'], 'Nothing yet.',
            ['Listing', 'Ledger', 'Where it is', 'Cost', 'Sold for', 'Profit', 'Expected'],
            static fn(array $i): array => [$f->link($i), $ledger($i), $f->e(Position::LABELS[$i['stage']]), $m($i['cost']),
                $m($i['sold_for']), '<strong>' . $m($i['profit']) . '</strong>', $m($i['expected_profit'])]);
        $out .= $section('Latest not bought', $data['lost'], 'Nothing.', ['Listing', 'When', 'Result', 'Why'],
            static fn(array $i): array => [$f->link($i), $f->e($f->when($i['act_by'])), $f->e(Position::LABELS[$i['stage']]),
                $f->e($i['stage'] === Position::CANCELLED ? '–' : Events::lostLine($i))]);
        $out .= '<h3 style="margin:18px 0 4px;font-size:16px">What Live looked at</h3>';
        foreach ($this->activityLines($data) as $line) {
            $out .= '<p style="margin:2px 0">' . $f->e($line) . '</p>';
        }
        return $out;
    }

    private function potLine(array $money): string
    {
        return sprintf('Live pot: worth %s (started with %s), cash %s, held for bids %s, in stock %s, owed by eBay %s. '
            . 'Bought %d of %d picks, finished with %d, profit so far %s.',
            Format::money($money['value']), Format::money($money['start']), Format::money($money['cash']),
            Format::money($money['held']), Format::money($money['stock']), Format::money($money['owed']),
            $money['bought'], $money['picks'], $money['done'], Format::money($money['profit']));
    }

    private function claudeLine(array $data): string
    {
        ['items' => $items, 'cost' => $cost] = $data['claude'];
        return ClaudeCost::line($items, Format::money($cost), Format::money($data['money']['profit'] - $cost));
    }

    private function ends(array $item): string
    {
        return $item['sale_type'] === 'bin' ? 'Buy It Now, until ' . $this->format->when($item['act_by'])
            : $this->format->when($item['act_by'], true);
    }

    /** "Highest bid, checked Sun 14:05". A Buy It Now has no bid. */
    private function bid(array $item): string
    {
        if ($item['sale_type'] === 'bin') {
            return '–';
        }
        return Events::bidWords($item) . ($item['bid_checked_at'] === null ? ''
            : ', checked ' . $this->format->when($item['bid_checked_at']));
    }

    /** @return list<string> */
    private function activityLines(array $data): array
    {
        $lines = [];
        foreach (['hour' => 'Last hour', 'day' => 'Last 24 hours'] as $key => $label) {
            $activity = $data[$key];
            $skips = [];
            foreach ($activity['reasons'] as $reason => $count) {
                $skips[] = $count . ' ' . Format::reason((string)$reason);
            }
            $lines[] = $activity['looked'] === 0 ? "$label: nothing worth a look."
                : sprintf('%s: looked at %d listing%s, picked %d.%s', $label, $activity['looked'],
                    $activity['looked'] === 1 ? '' : 's', $activity['picked'],
                    $skips ? ' Skipped: ' . implode(', ', $skips) . '.' : '');
        }
        return $lines;
    }

    private function text(array $data): string
    {
        $m = Format::money(...);
        $lines = array_filter([$data['problem'], $this->potLine($data['money']), $this->claudeLine($data)]);
        $add = static function (string $title, array $items, callable $line) use (&$lines): void {
            array_push($lines, '', $title . ' (' . count($items) . ')', ...array_map($line, $items));
        };
        $add('BID ON THESE NOW', $data['bidding'], fn(array $i): string => sprintf('- %s: up to %s, ends %s %s',
            $i['title'], $m($i['max_bid']), $this->ends($i), $i['url']));
        $add('YOU HAVE BID ON THESE', $data['placed'], fn(array $i): string => sprintf('- %s: %s, Live\'s limit %s, ends %s',
            $i['title'], $this->bid($i), $m($i['max_bid']), $this->ends($i)));
        $add('ENDED, WAITING FOR THE RESULT', $data['checking'], fn(array $i): string => sprintf('- %s: %s, Live\'s limit %s',
            $i['title'], $this->bid($i), $m($i['max_bid'])));
        $add('BOUGHT, WAITING TO SELL', $data['holding'], static fn(array $i): string => sprintf('- %s (%s): %s, cost %s, expected resale %s',
            $i['title'], $i['reference'], Position::LABELS[$i['stage']], $m($i['cost']), $m($i['predicted_resale'])));
        $add('SOLD', $data['done'], static fn(array $i): string => sprintf('- %s (%s): cost %s, sold for %s, profit %s',
            $i['title'], $i['reference'], $m($i['cost']), $m($i['sold_for']), $m($i['profit'])));
        $add('LATEST NOT BOUGHT', $data['lost'], static fn(array $i): string => sprintf('- %s: %s', $i['title'],
            $i['stage'] === Position::CANCELLED ? Position::LABELS[$i['stage']] : Events::lostLine($i)));
        array_push($lines, '', ...$this->activityLines($data));
        return implode("\n", $lines) . "\n\n" . Page::FOOTER . "\n";
    }
}
