<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Email;

use Magento\Framework\Escaper;

/** Plain-English wording and small HTML pieces shared by shadow's emails. */
class Format
{
    public const STAGES = [
        'bidding' => 'Bidding',
        'lost' => 'Lost',
        'void' => 'Void',
        'inbound' => 'On its way to you',
        'received' => 'Arrived, to list',
        'listed' => 'Listed for sale',
        'outbound' => 'Sold, posting to buyer',
        'paid_out' => 'Paid out',
        'banked' => 'Banked',
        'written_off' => 'Written off',
    ];

    public const REASONS = [
        'stale_price' => 'price out of date',
        'faulty_excluded' => 'faulty',
        'low_confidence' => 'not sure of condition',
        'below_profit' => 'too little profit',
        'below_roi' => 'return too low',
        'extracted_risk' => 'risk in the description',
        'item_cap' => 'too big for the pot',
        'extraction_pending' => 'still reading the listing',
        'details_pending' => 'waiting for the description',
        'no_cash' => 'no cash left',
        'no_slot' => 'already bidding on enough',
        'claude_skip' => 'Claude said skip',
        'claude_price' => 'above Claude\'s max bid',
        'claude_no_answer' => 'no answer from Claude',
        'claude_not_fixable' => 'Claude says not fixable',
        'claude_limit' => "Claude's daily limit reached",
        'not_the_item' => 'a part or accessory, not the item',
        'bought' => 'bid placed',
    ];

    public function __construct(private readonly Escaper $escaper, private readonly EmailSettings $settings)
    {
    }

    public static function money(mixed $amount): string
    {
        if ($amount === null || $amount === '') {
            return '–';
        }
        $amount = (float)$amount;
        return ($amount < 0 ? '-£' : '£') . number_format(abs($amount), 2);
    }

    public static function stage(string $stage): string
    {
        return self::STAGES[$stage] ?? $stage;
    }

    public static function reason(string $reason): string
    {
        return self::REASONS[$reason] ?? str_replace('_', ' ', $reason);
    }

    /** Local day and time, with time left when it is in the future: "Sat 19:42 (1h 05m)". */
    public function when(?string $utc, bool $countdown = false): string
    {
        if (!$utc) {
            return '–';
        }
        $time = new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
        $local = $time->setTimezone(new \DateTimeZone($this->settings->timezone()))->format('D j M H:i');
        if (!$countdown) {
            return $local;
        }
        $left = $time->getTimestamp() - time();
        $in = $left <= 0 ? 'ended'
            : ($left < 3600 ? (int)ceil($left / 60) . 'm left'
                : sprintf('%dh %02dm left', intdiv($left, 3600), intdiv($left % 3600, 60)));
        return "$local ($in)";
    }

    public function e(mixed $text): string
    {
        return (string)$this->escaper->escapeHtml((string)$text);
    }

    public function link(array $item): string
    {
        $title = $this->e($item['title'] ?: 'Untitled listing');
        return $item['url']
            ? '<a href="' . $this->e($item['url']) . '" target="_blank" rel="noopener noreferrer" style="color:#1a56db">'
                . $title . '</a>'
            : $title;
    }

    /** @param list<string> $headings @param list<list<string>> $rows Cells already escaped. */
    public function table(array $headings, array $rows): string
    {
        $th = 'text-align:left;padding:6px 8px;border-bottom:2px solid #d6d3cc;font-size:12px;color:#52514e';
        $td = 'padding:6px 8px;border-bottom:1px solid #ebe8e2;vertical-align:top';
        $out = '<table style="border-collapse:collapse;width:100%;font-size:14px;margin:6px 0 18px"><tr>';
        foreach ($headings as $heading) {
            $out .= '<th style="' . $th . '">' . $this->e($heading) . '</th>';
        }
        $out .= '</tr>';
        foreach ($rows as $row) {
            $out .= '<tr>';
            foreach ($row as $cell) {
                $out .= '<td style="' . $td . '">' . $cell . '</td>';
            }
            $out .= '</tr>';
        }
        return $out . '</table>';
    }

    public function page(string $body): string
    {
        return '<div style="font-family:-apple-system,Segoe UI,Helvetica,Arial,sans-serif;color:#1f1e1c;max-width:760px">'
            . $body
            . '<p style="color:#52514e;font-size:12px;margin-top:20px">Sent by GhostFrog Shadow. Shadow is simulated: '
            . 'it never bids or buys on eBay. Change these emails under Stores → Configuration → GhostFrog → '
            . 'Shadow Trading → Emails.</p></div>';
    }
}
