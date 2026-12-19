<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Email;

use GhostFrog\Ebay\Model\HotPicks\Mailer;
use GhostFrog\EbayShadow\Model\Review\Reviewer;
use GhostFrog\EbayShadow\Model\Review\ReviewSettings;
use Magento\Framework\FlagManager;

/**
 * Emails what shadow has just done: a bid placed, an auction won or lost, a sale, an item going stale or being
 * written off. One email carries every new event found in the run.
 *
 * The first run records everything that already happened without emailing it, so switching this on does not
 * send a backlog. With the email switched off, events are still recorded so switching it back on starts fresh.
 */
class EventMail
{
    public const SEEDED_FLAG = 'ghostfrog_ebayshadow_event_email_seeded';

    /** How long a new bid email waits for Claude's second opinion before going without it. */
    public const CLAUDE_WAIT_SECONDS = 600;

    private const ORDER = [Events::BID, Events::WON, Events::LOST, Events::VOID, Events::SOLD, Events::STALE,
        Events::WRITTEN_OFF];

    public function __construct(
        private readonly Events $events,
        private readonly EmailSettings $settings,
        private readonly Format $format,
        private readonly Mailer $mailer,
        private readonly FlagManager $flags,
        private readonly ReviewSettings $review
    ) {
    }

    /** @return int Events emailed; 0 when none were new, the email is off or this was the first run. */
    public function send(): int
    {
        $events = $this->events->unsent();
        if ($this->review->enabled()) {
            $now = time();
            $events = array_values(array_filter($events,
                static fn (array $e): bool => !self::awaitingClaude($e, $now)));
        }
        if ($events === []) {
            $this->flags->saveFlag(self::SEEDED_FLAG, 1);
            return 0;
        }
        if (!$this->flags->getFlagData(self::SEEDED_FLAG) || !$this->settings->eventsEnabled()) {
            $this->events->markSent($events);
            $this->flags->saveFlag(self::SEEDED_FLAG, 1);
            return 0;
        }
        usort($events, static fn (array $a, array $b): int =>
            array_search($a['type'], self::ORDER, true) <=> array_search($b['type'], self::ORDER, true)
            ?: (int)$a['item']['item_id'] <=> (int)$b['item']['item_id']);
        $this->mailer->send($this->settings->recipients(), $this->subject($events), $this->html($events),
            $this->text($events));
        $this->events->markSent($events);
        return count($events);
    }

    /** A bid Claude has not answered yet, within the wait. Pure, for tests. */
    public static function awaitingClaude(array $event, int $now): bool
    {
        if ($event['type'] !== Events::BID) {
            return false;
        }
        $item = $event['item'];
        if (($item['claude_status'] ?? null) !== null) {
            return false;
        }
        $decided = strtotime(($item['decided_at'] ?? '') . ' UTC') ?: 0;
        return $now - $decided < self::CLAUDE_WAIT_SECONDS;
    }

    /** Claude's second opinion on a bid, in one line, or null when there is none. Pure, for tests. */
    public static function claudeLine(array $item): ?string
    {
        $status = $item['claude_status'] ?? null;
        if ($status === null) {
            return null;
        }
        if ($status !== Reviewer::OK) {
            return match ($status) {
                Reviewer::NO_CREDIT => 'Claude: not asked, API credit used up.',
                Reviewer::BAD_KEY => 'Claude: not asked, API key rejected.',
                default => 'Claude: no answer.',
            };
        }
        $flags = json_decode((string)($item['claude_flags'] ?? '[]'), true);
        $flags = is_array($flags) && $flags !== [] ? ' Red flags: ' . implode('; ', $flags) . '.' : '';
        $verdict = $item['claude_verdict'] === 'bid'
            ? 'would bid up to ' . Format::money($item['claude_max_bid'])
            : 'would skip';
        return rtrim('Claude ' . $verdict . '. ' . trim((string)$item['claude_reason'])) . $flags;
    }

    /** For a faulty item bought to repair: the fault, the part to order and its price. Pure, for tests. */
    public static function repairLine(array $item): ?string
    {
        if (!(int)($item['claude_repair'] ?? 0) || ($item['claude_status'] ?? null) !== Reviewer::OK) {
            return null;
        }
        return sprintf('Repair: %s Part to order: %s, about %s with postage; about %s days; %d%% chance it works.',
            rtrim(trim((string)$item['claude_fault']), '.') . '.', trim((string)$item['claude_part']),
            Format::money($item['claude_part_cost']), rtrim(rtrim(number_format((float)$item['claude_repair_days'], 1), '0'), '.'),
            (int)round(100 * (float)$item['claude_success']));
    }

    /** @param list<array{type: string, item: array}> $events */
    public function subject(array $events): string
    {
        if (count($events) === 1) {
            [$headline] = $this->describe($events[0]);
            return 'Shadow: ' . $headline . ' – ' . mb_strimwidth((string)$events[0]['item']['title'], 0, 60, '…')
                . self::whose($events[0]['item'], ' (%s)');
        }
        $counts = array_count_values(array_column($events, 'type'));
        $words = [
            Events::BID => ['new bid', 'new bids'], Events::WON => ['won', 'won'], Events::LOST => ['lost', 'lost'],
            Events::VOID => ['void', 'void'], Events::SOLD => ['sold', 'sold'],
            Events::STALE => ['not selling', 'not selling'], Events::WRITTEN_OFF => ['written off', 'written off'],
        ];
        $parts = [];
        foreach (self::ORDER as $type) {
            if (isset($counts[$type])) {
                $parts[] = $counts[$type] . ' ' . $words[$type][$counts[$type] === 1 ? 0 : 1];
            }
        }
        return 'Shadow: ' . implode(', ', $parts);
    }

    /** The Shadow an event belongs to, put into $format, or nothing when it is not known. */
    private static function whose(array $item, string $format): string
    {
        return ($item['shadow_name'] ?? '') === '' ? '' : sprintf($format, $item['shadow_name']);
    }

    /**
     * A headline and the detail lines for one event, in plain text.
     *
     * @return array{0: string, 1: list<string>}
     */
    public function describe(array $event): array
    {
        $i = $event['item'];
        $m = static fn (mixed $v): string => Format::money($v);
        $profitLine = sprintf('Expected resale %s, cautious profit %s', $m($i['predicted_resale']),
            $m($i['cautious_profit']));
        $buyNow = ($i['sale_type'] ?? 'auction') === 'bin';
        return match ($event['type']) {
            Events::BID => [($buyNow ? 'buying it now at ' : 'bid up to ') . $m($i['max_bid']), array_values(array_filter([
                $buyNow
                    ? sprintf('Buy It Now at %s. Settled once core shows nobody bought it first.', $m($i['max_bid']))
                    : sprintf('Bid up to %s. Current price %s, ends %s.', $m($i['max_bid']), $m($i['current_price']),
                        $this->format->when($i['auction_end_at'], true)),
                $profitLine . sprintf(', grade %s, %d sold comps.', $i['condition_grade'] ?: '?', (int)$i['comp_count']),
                self::claudeLine($i),
                self::repairLine($i),
            ]))],
            Events::WON => [($buyNow ? 'bought at ' : 'won at ') . $m($i['price_paid']), [
                sprintf(($buyNow ? 'Bought' : 'Won') . ' at %s (%s with postage and buyer protection).',
                    $m($i['price_paid']), $m($i['buy_cost'])),
                $profitLine . sprintf(', expected to sell by %s.', $this->format->when($i['planned_sold_at'])),
            ]],
            Events::LOST => $buyNow ? ['someone else bought it first', [
                sprintf('The listing sold or ended before shadow could buy it at %s.', $m($i['max_bid'])),
            ]] : ['outbid', [
                $i['final_price'] !== null
                    ? sprintf('Went for %s; shadow\'s max bid was %s.', $m($i['final_price']), $m($i['max_bid']))
                    : sprintf('Outbid; shadow\'s max bid was %s.', $m($i['max_bid'])),
            ]],
            Events::VOID => ['no result', [
                $buyNow ? 'Core never showed whether this Buy It Now listing was still there, so the buy was dropped '
                    . 'and the money released.'
                    : 'No final price was found for this auction, so it was dropped and the money released.',
            ]],
            Events::SOLD => ['sold for ' . $m($i['sell_price']), [
                sprintf('Sold for %s. Profit %s (cost %s, expected cautious profit %s).', $m($i['sell_price']),
                    $m($i['realised_profit']), $m($i['buy_cost']), $m($i['cautious_profit'])),
            ]],
            Events::STALE => ['not selling', [
                sprintf('No matching sales yet at the expected price (%s). It will be marked down if it stays unsold.',
                    $m($i['predicted_resale'])),
            ]],
            Events::WRITTEN_OFF => ['written off', [
                sprintf('Did not sell and was written off. Loss %s.', $m(-(float)$i['buy_cost'])),
            ]],
            default => [$event['type'], []],
        };
    }

    private function html(array $events): string
    {
        $out = '';
        foreach ($events as $event) {
            [$headline, $lines] = $this->describe($event);
            $out .= '<div style="margin:0 0 18px;padding:10px 12px;border-left:4px solid '
                . ($event['type'] === Events::BID ? '#1a56db' : '#9a968d') . ';background:#f7f6f3">'
                . '<div style="font-size:12px;font-weight:700;text-transform:uppercase;color:#52514e">'
                . $this->format->e(self::whose($event['item'], '%s · ') . $headline) . ' · '
                . $this->format->e($event['item']['category']) . '</div>'
                . '<div style="font-size:15px;margin:4px 0">' . $this->format->link($event['item']) . '</div>';
            foreach ($lines as $line) {
                $out .= '<div style="font-size:14px">' . $this->format->e($line) . '</div>';
            }
            $out .= '</div>';
        }
        return $this->format->page($out);
    }

    private function text(array $events): string
    {
        $out = [];
        foreach ($events as $event) {
            [$headline, $lines] = $this->describe($event);
            $out[] = self::whose($event['item'], '%s: ') . strtoupper($headline) . ' – ' . $event['item']['title'];
            foreach ($lines as $line) {
                $out[] = '  ' . $line;
            }
            if ($event['item']['url']) {
                $out[] = '  ' . $event['item']['url'];
            }
            $out[] = '';
        }
        return implode("\n", $out) . "\nShadow is simulated: it never bids or buys on eBay.\n";
    }
}
