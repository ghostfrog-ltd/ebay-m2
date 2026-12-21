<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model\Email;

use GhostFrog\EbayLive\Model\Settings;
use GhostFrog\EbayShadow\Model\Email\Format;

/**
 * "Bid on this now", laid out to be decided on in seconds: the item, the bid and when it ends, then what you pay,
 * what it sells for and the profit, then what to watch out for. The sums behind the figures come last. Every
 * profit here is for winning at the maximum bid, as that is what you are being asked to risk. A Buy It Now pick
 * that takes offers also names an offer to try first, and the profit if the seller takes it.
 */
class PickCard
{
    private const CONDITIONS = ['A' => 'Like new', 'B' => 'Used, good condition', 'C' => 'Used, heavy wear',
        'F' => 'Faulty, to repair'];

    public function __construct(
        private readonly Format $format,
        private readonly Card $card,
        private readonly Settings $settings
    ) {
    }

    /**
     * The figures and Claude's words for one pick. Pure, for tests.
     *
     * @param array $item A position from Pot::positions().
     * @param array|null $answer Claude's answer, from Reviewer::earlierAnswer().
     * @param float $offerPercent How far under the price an offer to suggest is. 0 suggests none.
     * @return array{buy_now: bool, bid: float, all_in: float, condition: string, bids: int|null,
     *     offer: array{price: float, all_in: float, profit: array{0: float, 1: float}}|null,
     *     paid: array<string, float>, sales: list<array{price: float, label: string, profit: float}>,
     *     resale: array{0: float, 1: float}, profit: array{0: float, 1: float}, repair: array<string, string>,
     *     watch: list<string>, reason: string, photo: string|null} "paid" adds up to all_in; "sales" runs from the best price down;
     *     "resale" and "profit" are the lowest and highest of them. "offer" is what you pay and make if the seller
     *     takes the suggested offer, or null when there is none to suggest.
     */
    public static function facts(array $item, ?array $answer, float $offerPercent = 0.0): array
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
        $offer = self::offer($item, $offerPercent);
        return [
            'buy_now' => $item['sale_type'] === 'bin',
            'bid' => $bid,
            'all_in' => $allIn,
            // Every pound off the price is a pound less to pay and a pound more profit.
            'offer' => $offer === null ? null : ['price' => $offer, 'all_in' => round($allIn - ($bid - $offer), 2),
                'profit' => [round(min($profits) + $bid - $offer, 2), round(max($profits) + $bid - $offer, 2)]],
            'condition' => isset(self::CONDITIONS[$grade]) ? self::CONDITIONS[$grade] . " (grade $grade)" : 'Condition not known',
            'bids' => is_numeric($item['bids_count'] ?? null) ? (int)$item['bids_count'] : null,
            'paid' => array_filter([
                // eBay shows and takes every price with its buyer fee already in it.
                ($item['sale_type'] === 'bin' ? 'The price' : 'Your bid') . ', eBay\'s buyer fee included' => $bid,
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

    /**
     * The offer to try first on a Buy It Now listing that takes offers: $percent under the price, rounded down to
     * whole pounds. Like the price, an offer has eBay's buyer fee in it. Null when there is none to suggest.
     */
    public static function offer(array $item, float $percent): ?float
    {
        $price = (float)$item['max_bid'];
        $offer = floor($price * (1 - $percent / 100));
        return $item['sale_type'] === 'bin' && $percent > 0 && $offer >= 1 && $offer < $price
            && in_array($item['best_offer'] ?? null, [true, 1, '1', 'true'], true) ? $offer : null;
    }

    public function html(array $item, ?array $answer): string
    {
        $f = self::facts($item, $answer, $this->settings->offerPercent());
        $bid = Format::money($f['bid']);
        return $this->card->start(Card::ORANGE)
            . $this->card->item($item, $f['photo'], $f['condition'])
            . $this->card->headline($f['buy_now'] ? 'Buy it now for' : 'Bid up to', $bid)
            . $this->card->under($this->deadline($item, $f),
                array_filter([$f['buy_now'] ? self::offerWords($f) : $this->priceNow($item, $f)]))
            . $this->card->button((string)$item['url'], $f['buy_now'] ? 'Buy it on eBay' : 'Bid on eBay')
            . $this->card->figures([
                ['You pay in all', Format::money($f['all_in'])],
                ['Should sell for', Card::range($f['resale'])],
                [$f['repair'] === [] ? 'Profit' : 'Profit if fixed', Card::range($f['profit']), Card::colour($f['profit'][0])],
            ])
            . $this->card->facts('The repair', $f['repair'])
            . $this->card->points('Watch out for', $f['watch'])
            . $this->card->words('What Claude thinks', $f['reason'])
            . $this->card->sums($f['buy_now'] ? 'What you pay' : "What you pay if you win at $bid",
                array_map(null, array_keys($f['paid']), array_values($f['paid'])), ['In all', $f['all_in']])
            . $this->card->sums('What you make', ...self::makes($f))
            . Card::END;
    }

    /** The profit at each price it may sell for, as Card::sums() takes it. @return array{0: list<array>, 1: null, 2: string} */
    public static function makes(array $facts): array
    {
        return [array_map(static fn(array $sale): array => [sprintf('If it sells for %s, %s', Format::money($sale['price']),
            $sale['label']), $sale['profit']], $facts['sales']), null,
            'After eBay\'s selling fee, postage, packaging and a little for returns.'];
    }

    /** The same in plain text, for Slack and the email's text part. @return list<string> */
    public function lines(array $item, ?array $answer): array
    {
        $f = self::facts($item, $answer, $this->settings->offerPercent());
        $lines = array_values(array_filter([
            $this->deadline($item, $f) . '.' . ($f['buy_now'] ? '' : ' ' . $this->priceNow($item, $f)),
            self::offerWords($f),
            sprintf('You pay %s in all. Should sell for %s. %s %s.', Format::money($f['all_in']), Card::range($f['resale']),
                $f['repair'] === [] ? 'Profit' : 'Profit if fixed', Card::range($f['profit'])),
            $f['condition'] . '.',
        ]));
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
        $f = self::facts($item, $answer, $this->settings->offerPercent());
        return implode("\n", array_filter([
            // The time is the last five characters, as in "Sun 20 Dec 10:02".
            sprintf($f['buy_now'] ? 'LIVE: buy it now for %s, by %s' : 'LIVE: bid up to %s by %s', Format::money($f['bid']),
                substr($this->format->when($item['act_by']), -5)),
            mb_strimwidth(trim((string)preg_replace('/\s+/u', ' ', (string)$item['title'])), 0, 80, '…'),
            sprintf($f['repair'] === [] ? 'Pay %s in all. Profit %s.' : 'Faulty, to repair. Pay %s in all. Profit if fixed %s.',
                Format::money($f['all_in']), Card::range($f['profit'])),
            self::offerWords($f),
            (string)$item['url'],
        ]));
    }

    /** "Takes offers: try £164 first, for a profit of £40 to £52." Null when there is no offer to suggest. */
    private static function offerWords(array $facts): ?string
    {
        return $facts['offer'] === null ? null : sprintf('Takes offers: try £%s first, for a profit%s of %s.',
            number_format($facts['offer']['price']), $facts['repair'] === [] ? '' : ' if fixed',
            Card::range($facts['offer']['profit']));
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

    /** Starts with a capital and has no full stop, as Claude writes these either way. */
    private static function sentence(string $text): string
    {
        $text = rtrim(trim($text), '.');
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }
}
