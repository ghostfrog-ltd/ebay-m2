<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model\Email;

use GhostFrog\Ebay\Api\SlackInterface;
use GhostFrog\Ebay\Model\HotPicks\Mailer;
use GhostFrog\EbayLive\Model\Pot;
use GhostFrog\EbayLive\Model\Settings;
use GhostFrog\EbayShadow\Model\Email\EventMail;
use GhostFrog\EbayShadow\Model\Email\Format;
use GhostFrog\EbayShadow\Model\Review\Reviewer;
use Magento\Framework\App\ResourceConnection;

/**
 * Tells you what Live has just picked, by email and Slack, and by email what Ledger then shows: bought, not
 * bought, sold. Each goes once per channel. With a channel off, its events are ticked off unsent, so switching it
 * back on does not send a backlog.
 */
class EventMessages
{
    public const TABLE = 'ghostfrog_ebaylive_message_sent';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Pot $pot,
        private readonly Settings $settings,
        private readonly Format $format,
        private readonly Page $page,
        private readonly Mailer $mailer,
        private readonly SlackInterface $slack,
        private readonly Reviewer $reviewer
    ) {
    }

    /** @return int Messages sent. */
    public function send(): int
    {
        $events = array_merge([], ...array_map(Events::of(...), $this->pot->positions()));
        // Slack first: a pick has minutes left, and must not wait behind a mail server that is down.
        return $this->slack(array_values(array_filter($events,
            static fn(array $event): bool => $event['type'] === Events::PICK))) + $this->email($events);
    }

    private function slack(array $events): int
    {
        $count = 0;
        $send = $this->settings->slackPicks() && $this->slack->available();
        foreach ($this->unsent('slack', $events) as $event) {
            [$headline, $lines] = $this->describe($event);
            if ($send && !$this->slack->sendText(implode("\n", array_filter(['[LIVE, real money] ' . ucfirst($headline),
                (string)$event['item']['title'], (string)$event['item']['url'], ...$lines])))) {
                continue;
            }
            $this->markSent('slack', [$event]);
            $count += $send ? 1 : 0;
        }
        return $count;
    }

    private function email(array $events): int
    {
        $events = $this->unsent('email', $events);
        if ($events === []) {
            return 0;
        }
        $send = $this->settings->eventEmails();
        if ($send) {
            usort($events, static fn(array $a, array $b): int => array_search($a['type'], Events::ORDER, true)
                <=> array_search($b['type'], Events::ORDER, true) ?: (int)$a['item']['pick_id'] <=> (int)$b['item']['pick_id']);
            $this->mailer->send($this->settings->recipients(), $this->subject($events), $this->html($events),
                $this->text($events));
        }
        $this->markSent('email', $events);
        return $send ? 1 : 0;
    }

    /** @param list<array> $events */
    public function subject(array $events): string
    {
        [$headline] = $this->describe($events[0]);
        $more = count($events) - 1;
        return 'LIVE: ' . $headline . ' – ' . mb_strimwidth((string)$events[0]['item']['title'], 0, 60, '…')
            . ($more > 0 ? " and $more more" : '');
    }

    /** @return array{0: string, 1: list<string>} */
    private function describe(array $event): array
    {
        [$headline, $lines] = Events::describe($event, $this->format->when(...));
        if ($event['type'] === Events::PICK) {
            $answer = $this->claude($event['item']);
            array_push($lines, ...array_filter([EventMail::claudeLine($answer), EventMail::repairLine($answer)]));
        }
        return [$headline, $lines];
    }

    /** Claude's answer about a listing, under the names Shadow's emails use. */
    private function claude(array $item): array
    {
        $answer = $this->reviewer->earlierAnswer(0, (int)$item['listing_id'], (string)$item['model_key']) ?? [];
        $named = [];
        foreach (['status' => 'status', 'verdict' => 'verdict', 'claude_max_bid' => 'max_bid', 'reason' => 'reason',
            'red_flags' => 'flags', 'repair' => 'repair', 'fault' => 'fault', 'part' => 'part',
            'part_cost' => 'part_cost', 'repair_days' => 'repair_days', 'success_chance' => 'success'] as $column => $name) {
            $named["claude_$name"] = $answer[$column] ?? null;
        }
        return $named;
    }

    private function html(array $events): string
    {
        $out = '';
        foreach ($events as $event) {
            [$headline, $lines] = $this->describe($event);
            $out .= '<div style="margin:0 0 18px;padding:10px 12px;border-left:4px solid '
                . ($event['type'] === Events::PICK ? '#eb5202' : '#9a968d') . ';background:#f7f6f3">'
                . '<div style="font-size:12px;font-weight:700;text-transform:uppercase;color:#52514e">'
                . $this->format->e($headline . ' · ' . $event['item']['category']) . '</div>'
                . '<div style="font-size:15px;margin:4px 0">' . $this->format->link($event['item']) . '</div>';
            foreach ($lines as $line) {
                $out .= '<div style="font-size:14px">' . $this->format->e($line) . '</div>';
            }
            $out .= '</div>';
        }
        return $this->page->html($out);
    }

    private function text(array $events): string
    {
        $out = [];
        foreach ($events as $event) {
            [$headline, $lines] = $this->describe($event);
            $out[] = strtoupper($headline) . ' – ' . $event['item']['title'];
            foreach (array_filter([...$lines, (string)$event['item']['url']]) as $line) {
                $out[] = '  ' . $line;
            }
            $out[] = '';
        }
        return implode("\n", $out) . "\n" . Page::FOOTER . "\n";
    }

    private function unsent(string $channel, array $events): array
    {
        if ($events === []) {
            return [];
        }
        $db = $this->resource->getConnection();
        $sent = array_flip($db->fetchCol($db->select()->from($this->resource->getTableName(self::TABLE), ['message_key'])
            ->where('message_key IN (?)', array_map(static fn(array $event): string => "$channel:{$event['key']}", $events))));
        return array_values(array_filter($events,
            static fn(array $event): bool => !isset($sent["$channel:{$event['key']}"])));
    }

    private function markSent(string $channel, array $events): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->resource->getConnection()->insertOnDuplicate($this->resource->getTableName(self::TABLE),
            array_map(static fn(array $event): array => ['message_key' => "$channel:{$event['key']}", 'sent_at' => $now],
                $events), ['message_key']);
    }
}
