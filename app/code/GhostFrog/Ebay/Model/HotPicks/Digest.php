<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\HotPicks;

use Magento\Framework\Escaper;

/** Marks each hot pick new, price-dropped or already sent, and emails the ones worth sending. */
final class Digest
{
    public const NEW = 'new';
    public const DROP = 'drop';
    public const SENT = 'sent';

    public function __construct(
        private readonly Picker $picker,
        private readonly Sent $sent,
        private readonly Settings $settings,
        private readonly Mailer $mailer,
        private readonly AccessoryCheck $accessoryCheck,
        private readonly Escaper $escaper
    ) {
    }

    /** Current picks, each with 'status' and, once emailed, 'sent_price' and 'last_sent_at'. */
    public function picks(): array
    {
        $picks = $this->picker->picks();
        $sent = $this->sent->forListings(array_column($picks, 'listing_id'));
        $drop = $this->settings->resendDropPercent();
        foreach ($picks as &$pick) {
            $before = $sent[$pick['listing_id']] ?? null;
            $pick['sent_price'] = $before['price'] ?? null;
            $pick['last_sent_at'] = $before['last_sent_at'] ?? null;
            $pick['status'] = match (true) {
                $before === null => self::NEW,
                $drop > 0 && $before['price'] !== null && $pick['price'] <= $before['price'] * (1 - $drop / 100)
                    => self::DROP,
                default => self::SENT,
            };
        }
        return $picks;
    }

    /**
     * Emails the new and price-dropped picks, or every current pick when $all is set.
     *
     * @return int how many picks the email carried; 0 when nothing was sent
     */
    public function send(bool $all = false): int
    {
        $this->accessoryCheck->run();
        $picks = $this->picks();
        if (!$all) {
            $picks = array_values(array_filter($picks, static fn (array $p): bool => $p['status'] !== self::SENT));
        }
        if ($picks === []) {
            return 0;
        }
        $this->mailer->send(
            $this->settings->recipients(),
            $this->subject($picks),
            $this->html($picks),
            $this->text($picks)
        );
        $this->sent->record($picks);
        return count($picks);
    }

    private function subject(array $picks): string
    {
        $new = count(array_filter($picks, static fn (array $p): bool => $p['status'] === self::NEW));
        $drops = count(array_filter($picks, static fn (array $p): bool => $p['status'] === self::DROP));
        $parts = array_filter([
            $new ? "$new new" : null,
            $drops ? "$drops price drop" . ($drops > 1 ? 's' : '') : null,
            !$new && !$drops ? count($picks) . ' current' : null,
        ]);
        $best = max(array_column($picks, 'profit'));
        return sprintf('GhostFrog Hot Picks: %s (best £%s profit)', implode(', ', $parts), number_format($best, 0));
    }

    private function grouped(array $picks): array
    {
        $groups = [];
        foreach ($picks as $pick) {
            $groups[$pick['list']][] = $pick;
        }
        return array_intersect_key(array_replace(Settings::LISTS, $groups), $groups);
    }

    private function html(array $picks): string
    {
        $e = $this->escaper;
        $money = static fn (?float $v): string => $v === null ? '–' : '£' . number_format($v, 2);
        $cell = 'padding:6px 8px;border-bottom:1px solid #e3e2de;vertical-align:top;';
        $num = $cell . 'text-align:right;white-space:nowrap;';
        $out = '<div style="font-family:-apple-system,Segoe UI,Helvetica,Arial,sans-serif;font-size:14px;color:#0b0b0b">';
        foreach ($this->grouped($picks) as $list => $rows) {
            $out .= '<h3 style="margin:20px 0 8px;font-size:16px">' . $e->escapeHtml(Settings::LISTS[$list]) . '</h3>'
                . '<table cellspacing="0" style="border-collapse:collapse;width:100%">'
                . '<tr style="color:#52514e;font-size:12px;text-align:left">'
                . "<th style=\"$cell\">Item</th><th style=\"$num\">Price</th><th style=\"$num\">Max buy</th>"
                . "<th style=\"$num\">Profit</th><th style=\"$num\">ROI</th><th style=\"$cell\">Ends</th></tr>";
            foreach ($rows as $p) {
                $badges = '';
                if ($p['status'] === self::NEW) {
                    $badges .= $this->badge('NEW', '#1f8a4c');
                } elseif ($p['status'] === self::DROP) {
                    $badges .= $this->badge('PRICE DROP from ' . $money($p['sent_price']), '#d03b3b');
                }
                if ($p['offer_only']) {
                    $badges .= $this->badge('OFFER ' . $money($p['max_safe_buy']), '#2a78d6');
                } elseif ($p['best_offer']) {
                    $badges .= $this->badge('BEST OFFER', '#2a78d6');
                }
                $title = $e->escapeHtml($p['title']);
                $link = $p['url'] ? '<a href="' . $e->escapeUrl($p['url']) . '" style="color:#2a78d6">' . $title . '</a>' : $title;
                $out .= '<tr>'
                    . "<td style=\"$cell\">$link<br><span style=\"color:#52514e;font-size:12px\">"
                    . $e->escapeHtml($this->describe($p)) . "</span> $badges</td>"
                    . "<td style=\"$num\">" . $money($p['price']) . '</td>'
                    . "<td style=\"$num\">" . $money($p['max_safe_buy']) . '</td>'
                    . "<td style=\"$num\"><b>" . $money($p['profit']) . '</b></td>'
                    . "<td style=\"$num\">" . ($p['roi'] === null ? '–' : number_format($p['roi'], 0) . '%') . '</td>'
                    . "<td style=\"$cell;white-space:nowrap\">" . $e->escapeHtml($this->ends($p['end_time'])) . '</td>'
                    . '</tr>';
            }
            $out .= '</table>';
        }
        return $out . '<p style="color:#52514e;font-size:12px;margin-top:20px">Sent by GhostFrog Hot Picks. '
            . 'Change what counts as hot under Stores → Configuration → GhostFrog → Ebay → Hot Picks.</p></div>';
    }

    private function text(array $picks): string
    {
        $lines = [];
        foreach ($this->grouped($picks) as $list => $rows) {
            $lines[] = strtoupper(Settings::LISTS[$list]);
            foreach ($rows as $p) {
                $flag = match ($p['status']) {
                    self::NEW => '[NEW] ',
                    self::DROP => sprintf('[PRICE DROP from £%.2f] ', $p['sent_price']),
                    default => '',
                };
                $lines[] = sprintf('- %s%s', $flag, $p['title']);
                $lines[] = sprintf('  £%.2f%s, profit £%.2f%s, %s, ends %s', $p['price'],
                    $p['offer_only'] ? sprintf(' (offer £%.2f)', $p['max_safe_buy']) : '', $p['profit'],
                    $p['roi'] === null ? '' : sprintf(' (%d%%)', $p['roi']), $this->describe($p), $this->ends($p['end_time']));
                if ($p['url']) {
                    $lines[] = '  ' . $p['url'];
                }
            }
            $lines[] = '';
        }
        return implode("\n", $lines);
    }

    private function badge(string $label, string $colour): string
    {
        return '<span style="display:inline-block;margin:2px 4px 0 0;padding:1px 6px;border-radius:3px;font-size:11px;'
            . 'font-weight:600;color:#fff;background:' . $colour . '">' . $this->escaper->escapeHtml($label) . '</span>';
    }

    private function describe(array $p): string
    {
        $type = ['auction' => 'Auction', 'bin' => 'Buy It Now', 'both' => 'Auction + Buy It Now'][$p['sale_type']]
            ?? $p['sale_type'];
        return sprintf('%s · grade %s · %d sold comps', $type, $p['condition_grade'] ?: '?', $p['comp_count']);
    }

    public function ends(?string $utc): string
    {
        if (!$utc) {
            return '–';
        }
        $time = new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
        $left = $time->getTimestamp() - time();
        $local = $time->setTimezone(new \DateTimeZone($this->settings->timezone()));
        $in = $left <= 0 ? 'ended' : ($left < 3600 ? (int)ceil($left / 60) . 'm' : floor($left / 3600) . 'h ' . (int)floor($left % 3600 / 60) . 'm');
        return $local->format('D H:i') . " ($in)";
    }
}
