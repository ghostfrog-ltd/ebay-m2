<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model\Email;

use GhostFrog\EbayShadow\Model\Email\Format;

/**
 * "Bid on this now", laid out to be decided on in seconds: the item, the bid and when it ends, then what you pay,
 * what it sells for and the profit, then what to watch out for. The sums behind the figures come last. Every
 * profit here is for winning at the maximum bid, as that is what you are being asked to risk.
 */
class PickCard
{
    private const CONDITIONS = ['A' => 'Like new', 'B' => 'Used, good condition', 'C' => 'Used, heavy wear',
        'F' => 'Faulty, to repair'];
    private const GREY = '#52514e';
    private const LINE = '#e3e0d9';

    public function __construct(private readonly Format $format)
    {
    }

    /**
     * The figures and Claude's words for one pick. Pure, for tests.
     *
     * @param array $item A position from Pot::positions().
     * @param array|null $answer Claude's answer, from Reviewer::earlierAnswer().
     * @return array{buy_now: bool, bid: float, all_in: float, condition: string, bids: int|null,
     *     paid: array<string, float>, sales: list<array{price: float, label: string, profit: float}>,
     *     resale: array{0: float, 1: float}, profit: array{0: float, 1: float}, repair: array<string, string>,
     *     watch: list<string>, reason: string, photo: string|null} "paid" adds up to all_in; "sales" runs from the best price down;
     *     "resale" and "profit" are the lowest and highest of them.
     */
    public static function facts(array $item, ?array $answer): array
    {
        $decode = static fn(mixed $json): array => is_array($data = json_decode((string)$json, true)) ? $data : [];
        $answer ??= [];
        $costs = $decode($item['evidence_costs'] ?? null);
        $bid = (float)$item['max_bid'];
        $allIn = (float)$item['reserve'];
        $postage = (float)($costs['inbound_postage'] ?? 0);
        $repair = (float)($costs['repair_cost'] ?? 0);
        $grade = (string)$item['condition_grade'];

        // What is left of a sale rises with its price by all but eBay's percentage, so any price follows from this one.
        $careful = (float)($costs['cautious_sell_price'] ?? 0);
        $share = 1 - (float)($costs['selling_fee_percent'] ?? 0) / 100;
        $profit = static fn(float $price): float => round((float)$item['cautious_net'] + ($price - $careful) * $share - $allIn, 2);
        $sales = [];
        foreach ([
            sprintf('the usual price, from %d past sales', (int)$item['comp_count']) => $item['predicted_resale'],
            'what Claude expects' => $answer['claude_resale'] ?? null,
            'a careful guess' => $careful,
        ] as $label => $price) {
            if ($careful > 0 && (float)$price > 0) {
                $sales[] = ['price' => (float)$price, 'label' => $label, 'profit' => $profit((float)$price)];
            }
        }
        usort($sales, static fn(array $a, array $b): int => $b['price'] <=> $a['price']);
        $prices = array_column($sales, 'price') ?: [(float)$item['predicted_resale']];
        $profits = array_column($sales, 'profit') ?: [round((float)$item['cautious_net'] - $allIn, 2)];

        $photo = $decode($answer['input'] ?? null)['listing']['photo_urls'][0] ?? null;
        return [
            'buy_now' => $item['sale_type'] === 'bin',
            'bid' => $bid,
            'all_in' => $allIn,
            'condition' => isset(self::CONDITIONS[$grade]) ? self::CONDITIONS[$grade] . " (grade $grade)" : 'Condition not known',
            'bids' => is_numeric($item['bids_count'] ?? null) ? (int)$item['bids_count'] : null,
            'paid' => array_filter([
                $item['sale_type'] === 'bin' ? 'The price' : 'Your bid' => $bid,
                'eBay\'s buyer fee' => round($allIn - $bid - $postage - $repair, 2),
                'Postage to you' => $postage,
                'The repair, with a little spare' => $repair,
            ], static fn(float $amount): bool => abs($amount) >= 0.005),
            'sales' => $sales,
            'resale' => [min($prices), max($prices)],
            'profit' => [min($profits), max($profits)],
            'repair' => (int)($answer['repair'] ?? 0) === 1 ? array_filter([
                'Fault' => trim((string)$answer['fault']),
                'Part to order' => trim((string)$answer['part']) . sprintf(', about %s with postage',
                    Format::money($answer['part_cost'])),
                'Time' => sprintf('about %s days', round((float)$answer['repair_days'], 1)),
                'Chance it works' => round(100 * (float)$answer['success_chance']) . '%',
            ]) : [],
            'watch' => array_values(array_map(static fn(mixed $flag): string => self::sentence((string)$flag),
                $decode($answer['red_flags'] ?? null))),
            'reason' => trim((string)($answer['reason'] ?? '')),
            'photo' => is_string($photo) && preg_match('~\Ahttps://i\d*\.ebayimg\.com/~', $photo)
                ? preg_replace('~/s-l\d+\.~', '/s-l300.', $photo) : null,
        ];
    }

    public function html(array $item, ?array $answer): string
    {
        $f = self::facts($item, $answer);
        $e = $this->format->e(...);
        $m = Format::money(...);
        $out = '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;margin:0 0 24px;'
            . 'border:1px solid ' . self::LINE . ';border-top:5px solid #eb5202;border-collapse:separate;background:#ffffff">'
            . '<tr><td style="padding:16px">';

        $out .= '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%"><tr>'
            . ($f['photo'] === null ? '' : '<td style="width:112px;vertical-align:top;padding:0 14px 0 0"><a href="'
                . $e($item['url']) . '"><img src="' . $e($f['photo']) . '" width="112" alt="The seller\'s first photo" '
                . 'style="display:block;width:112px;height:auto;border:0"></a></td>')
            . '<td style="vertical-align:top"><div style="font-size:16px;line-height:1.35;font-weight:600">'
            . $this->format->link($item) . '</div><div style="font-size:14px;color:' . self::GREY . ';margin-top:6px">'
            . $e($f['condition']) . '</div></td></tr></table>';

        $out .= '<div style="margin:18px 0 0;font-size:15px">' . ($f['buy_now'] ? 'Buy it now for' : 'Bid up to') . '</div>'
            . '<div style="font-size:38px;line-height:1.15;font-weight:700">' . $e($m($f['bid'])) . '</div>'
            . '<div style="font-size:15px;line-height:1.5;margin-top:4px"><strong>' . $e($this->deadline($item, $f)) . '</strong>'
            . ($f['buy_now'] ? '' : '<br>' . $e($this->priceNow($item, $f))) . '</div>'
            . '<div style="margin:14px 0 18px"><a href="' . $e($item['url']) . '" style="display:inline-block;background:#c24100;'
            . 'color:#ffffff;font-size:16px;font-weight:700;text-decoration:none;padding:12px 22px;border-radius:4px">'
            . ($f['buy_now'] ? 'Buy it on eBay' : 'Bid on eBay') . '</a></div>';

        $out .= '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;background:#f7f6f3"><tr>';
        foreach ([['You pay in all', $m($f['all_in'])], ['Should sell for', self::range($f['resale'])],
            [$f['repair'] === [] ? 'Profit' : 'Profit if fixed', self::range($f['profit'])]] as $i => [$label, $value]) {
            $out .= '<td style="width:33%;padding:10px 8px 10px 12px;vertical-align:top"><div style="font-size:12px;color:'
                . self::GREY . '">' . $e($label) . '</div><div style="font-size:18px;font-weight:700;margin-top:2px;'
                . ($i === 2 ? 'color:' . ($f['profit'][0] < 0 ? '#b3261e' : '#1b6e3c') : '') . '">' . $e($value) . '</div></td>';
        }
        $out .= '</tr></table>';

        if ($f['repair'] !== []) {
            $out .= self::heading('The repair');
            foreach ($f['repair'] as $label => $words) {
                $out .= '<div style="font-size:15px;line-height:1.45;margin:0 0 6px"><strong>' . $e($label) . ':</strong> '
                    . $e($words) . '</div>';
            }
        }
        if ($f['watch'] !== []) {
            $out .= self::heading('Watch out for') . '<ul style="margin:0;padding:0 0 0 20px;font-size:15px;line-height:1.45">';
            foreach ($f['watch'] as $flag) {
                $out .= '<li style="margin:0 0 6px">' . $e($flag) . '</li>';
            }
            $out .= '</ul>';
        }
        if ($f['reason'] !== '') {
            $out .= self::heading('What Claude thinks') . '<div style="font-size:15px;line-height:1.5">' . $e($f['reason']) . '</div>';
        }

        $row = static fn(string $label, string $value, bool $total = false): string => '<tr><td style="padding:5px 8px 5px 0;'
            . ($total ? 'font-weight:700;' : '') . 'border-top:1px solid ' . self::LINE . '">' . $e($label)
            . '</td><td style="padding:5px 0;text-align:right;white-space:nowrap;' . ($total ? 'font-weight:700;' : '')
            . 'border-top:1px solid ' . self::LINE . '">' . $e($value) . '</td></tr>';
        $table = '<table cellpadding="0" cellspacing="0" style="width:100%;font-size:14px;border-collapse:collapse">';
        $out .= self::heading($f['buy_now'] ? 'What you pay' : 'What you pay if you win at ' . $m($f['bid'])) . $table;
        foreach ($f['paid'] as $label => $amount) {
            $out .= $row($label, $m($amount));
        }
        $out .= $row('In all', $m($f['all_in']), true) . '</table>';
        if ($f['sales'] !== []) {
            $out .= self::heading('What you make') . $table;
            foreach ($f['sales'] as $sale) {
                $out .= $row(sprintf('If it sells for %s, %s', $m($sale['price']), $sale['label']), $m($sale['profit']));
            }
            $out .= '</table><div style="font-size:13px;color:' . self::GREY . ';margin-top:6px">'
                . 'After eBay\'s selling fee, postage, packaging and a little for returns.</div>';
        }
        return $out . '</td></tr></table>';
    }

    /** The same in plain text, for Slack and the email's text part. @return list<string> */
    public function lines(array $item, ?array $answer): array
    {
        $f = self::facts($item, $answer);
        $lines = [
            $this->deadline($item, $f) . '.' . ($f['buy_now'] ? '' : ' ' . $this->priceNow($item, $f)),
            sprintf('You pay %s in all. Should sell for %s. %s %s.', Format::money($f['all_in']), self::range($f['resale']),
                $f['repair'] === [] ? 'Profit' : 'Profit if fixed', self::range($f['profit'])),
            $f['condition'] . '.',
        ];
        foreach ($f['repair'] as $label => $words) {
            $lines[] = "$label: " . rtrim($words, '.') . '.';
        }
        if ($f['watch'] !== []) {
            array_push($lines, 'Watch out for:', ...array_map(static fn(string $flag): string => "• $flag", $f['watch']));
        }
        return $f['reason'] === '' ? $lines : [...$lines, 'Claude: ' . $f['reason']];
    }

    /** The few words that matter on a phone. The link is last, so Messages can show the listing under it. */
    public function text(array $item, ?array $answer): string
    {
        $f = self::facts($item, $answer);
        return implode("\n", [
            // The time is the last five characters, as in "Sun 20 Dec 10:02".
            sprintf($f['buy_now'] ? 'LIVE: buy it now for %s, by %s' : 'LIVE: bid up to %s by %s', Format::money($f['bid']),
                substr($this->format->when($item['act_by']), -5)),
            mb_strimwidth(trim((string)preg_replace('/\s+/u', ' ', (string)$item['title'])), 0, 80, '…'),
            sprintf($f['repair'] === [] ? 'Pay %s in all. Profit %s.' : 'Faulty, to repair. Pay %s in all. Profit if fixed %s.',
                Format::money($f['all_in']), self::range($f['profit'])),
            (string)$item['url'],
        ]);
    }

    private function deadline(array $item, array $facts): string
    {
        return $facts['buy_now'] ? 'Buy it by ' . $this->format->when($item['act_by']) . ', or its money goes back to the pot'
            : 'Ends ' . str_replace(' left)', ' left when this was sent)', $this->format->when($item['act_by'], true));
    }

    private function priceNow(array $item, array $facts): string
    {
        return 'It was at ' . Format::money($item['current_price']) . match ($facts['bids']) {
            null => '',
            0 => ' with no bids yet',
            1 => ' with 1 bid',
            default => " with {$facts['bids']} bids",
        } . '.';
    }

    /** @param array{0: float, 1: float} $amounts Lowest and highest. */
    private static function range(array $amounts): string
    {
        [$low, $high] = array_map(self::pounds(...), $amounts);
        return $low === $high ? $low : "$low to $high";
    }

    private static function pounds(float $amount): string
    {
        $whole = (int)round($amount);
        return ($whole < 0 ? '-£' : '£') . number_format(abs($whole));
    }

    /** Starts with a capital and has no full stop, as Claude writes these either way. */
    private static function sentence(string $text): string
    {
        $text = rtrim(trim($text), '.');
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    private static function heading(string $text): string
    {
        return '<div style="font-size:15px;font-weight:700;margin:20px 0 6px">' . htmlspecialchars($text) . '</div>';
    }
}
