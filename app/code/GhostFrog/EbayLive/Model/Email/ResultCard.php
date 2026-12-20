<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model\Email;

use GhostFrog\EbayLive\Model\Position;
use GhostFrog\EbayShadow\Model\Email\Format;

/**
 * What became of a pick: bought, not bought, cancelled, sold, or sent back. It leads with what you really paid or
 * made, and when something has just been bought it says what to do next.
 */
class ResultCard
{
    public function __construct(private readonly Card $card)
    {
    }

    /**
     * What one email says, for its HTML and its plain text alike. Pure, for tests.
     *
     * @param array{type: string, item: array} $event From Events::of(), for anything but a pick.
     * @param array|null $answer Claude's answer, from Reviewer::earlierAnswer().
     * @return array{words: string, amount: string|null, colour: string, under: string, more: list<string>,
     *     figures: list<array>, repair: array<string, string>, points: array<string, list<string>>,
     *     sums: list<array{0: string, 1: list<array>, 2: array|null, 3?: string}>}
     */
    public static function parts(array $event, ?array $answer): array
    {
        $i = $event['item'];
        return match ($event['type']) {
            Events::WON => self::bought($i, $answer),
            Events::SOLD => self::sold($i),
            Events::CLOSED => self::outcome($i, Position::LABELS[$i['stage']] . '.'),
            Events::LOST => ['words' => ucfirst(Events::lostWords($i)), 'under' => Events::lostLine($i), 'more' => array_filter([
                sprintf('Its %s is back in the pot.', Format::money($i['reserve'])),
                $i['sale_type'] === 'bin'
                    ? 'If you made an offer and the seller takes it later, it will still count as bought.' : '',
            ])],
            default => ['words' => 'Order cancelled', 'under' => 'eBay shows this order as cancelled.',
                'more' => [sprintf('Its %s is back in the pot.', Format::money($i['reserve']))]],
        } + ['amount' => null, 'colour' => '', 'more' => [], 'figures' => [], 'repair' => [], 'points' => [], 'sums' => []];
    }

    public function html(array $event, ?array $answer): string
    {
        $p = self::parts($event, $answer);
        $facts = PickCard::facts($event['item'], $answer);
        $out = $this->card->start(in_array($event['type'], [Events::WON, Events::SOLD], true) ? Card::GREEN : Card::GREY)
            . $this->card->item($event['item'], $facts['photo'], $facts['condition'])
            . $this->card->headline($p['words'], $p['amount'], $p['colour'])
            . $this->card->under($p['under'], array_values($p['more']));
        if ($p['figures'] !== []) {
            $out .= '<div style="height:16px"></div>' . $this->card->figures($p['figures']);
        }
        $out .= $this->card->facts('The repair', $p['repair']);
        foreach ($p['points'] as $heading => $points) {
            $out .= $this->card->points($heading, $points);
        }
        foreach ($p['sums'] as $sums) {
            $out .= $this->card->sums(...$sums);
        }
        return $out . Card::END;
    }

    /** The same in plain text, without the sums. @return list<string> */
    public function lines(array $event, ?array $answer): array
    {
        $p = self::parts($event, $answer);
        $lines = [...($p['amount'] === null ? [] : ["$p[words] $p[amount]."]), $p['under'], ...array_values($p['more'])];
        if ($p['figures'] !== []) {
            $lines[] = implode(' ', array_map(static fn(array $figure): string => "$figure[0]: $figure[1].", $p['figures']));
        }
        foreach ($p['repair'] as $name => $words) {
            $lines[] = "$name: " . rtrim($words, '.') . '.';
        }
        foreach ($p['points'] as $heading => $points) {
            if ($points !== []) {
                array_push($lines, "$heading:", ...array_map(static fn(string $point): string => "• $point", $points));
            }
        }
        return $lines;
    }

    private static function bought(array $i, ?array $answer): array
    {
        $cost = (float)$i['cost'];
        // The expected profit already allows for a repair still to be paid for, so this is the cost with it.
        $inAll = $i['cautious_net'] === null || $i['expected_profit'] === null ? $cost
            : round((float)$i['cautious_net'] - (float)$i['expected_profit'], 2);
        $f = PickCard::facts(['reserve' => $inAll] + $i, $answer);
        $repairing = $f['repair'] !== [];
        $coming = $i['stage'] === Position::INBOUND;
        return [
            'words' => 'You bought it for',
            'amount' => Format::money($cost),
            'under' => Position::LABELS[$i['stage']] . '. Ledger has it as ' . $i['reference'] . '.',
            'figures' => [
                ['Should sell for', Card::range($f['resale'])],
                [$repairing ? 'Profit if fixed' : 'Profit', Card::range($f['profit']), Card::colour($f['profit'][0])],
                ['Live\'s limit, in all', Format::money($i['reserve'])],
            ],
            'repair' => $f['repair'],
            'points' => $coming ? [
                'Do now' => [
                    ...($repairing ? ['Order the part, so it is there when the item arrives'] : []),
                    ...($i['category'] === 'ebay-apple' ? ['Ask the seller to remove it from their Apple account before '
                        . 'posting it. Otherwise it can arrive locked, and you could not sell it'] : []),
                ],
                'Check when it arrives' => $f['watch'],
                'After that' => [
                    'Fill in the date received in Ledger → Stock Units → ' . $i['reference'],
                    'If it is not as described, ask for your money back from the order on eBay, even if the seller '
                        . 'takes no returns',
                ],
            ] : [],
            'sums' => [
                ['What it costs you', self::rows([
                    'The item' => (float)$i['price_paid'],
                    'eBay\'s buyer fee, postage and any costs you entered' => $cost - (float)$i['price_paid'],
                    'The repair, still to pay for' => $inAll - $cost,
                ]), ['In all', $inAll]],
                ['What you make', ...PickCard::makes($f)],
            ],
        ];
    }

    private static function sold(array $i): array
    {
        $soldFor = (float)$i['sold_for'];
        $cost = (float)$i['cost'];
        $profit = (float)$i['profit'];
        return self::outcome($i, 'It sold for ' . Format::money($soldFor) . '.') + [
            'more' => [$i['owed'] > 0 ? sprintf('eBay has still to pay you %s.', Format::money($i['owed'])) : 'eBay has paid you.'],
            'figures' => [['It cost you', Format::money($cost)], ['It sold for', Format::money($soldFor)],
                ['Live\'s careful guess', Format::money($i['expected_profit']) . ' profit']],
            'sums' => [['How it adds up', self::rows(['It sold for' => $soldFor, 'eBay\'s fees and charges' => $profit + $cost - $soldFor,
                'What it cost you' => -$cost]), [$profit < 0 ? 'Loss' : 'Profit', $profit]]],
        ];
    }

    private static function outcome(array $i, string $under): array
    {
        if (abs((float)$i['profit']) < 0.005) {
            return ['words' => rtrim($under, '.'), 'under' => 'You neither made nor lost anything on it.'];
        }
        $profit = (float)$i['profit'];
        return ['words' => $profit < 0 ? 'You lost' : 'You made', 'amount' => Format::money(abs($profit)),
            'colour' => Card::colour($profit), 'under' => $under];
    }

    /** @param array<string, float> $amounts @return list<array{0: string, 1: float}> Without those that are nothing. */
    private static function rows(array $amounts): array
    {
        $amounts = array_filter(array_map(static fn(float $amount): float => round($amount, 2), $amounts),
            static fn(float $amount): bool => $amount !== 0.0);
        return array_map(null, array_keys($amounts), array_values($amounts));
    }
}
