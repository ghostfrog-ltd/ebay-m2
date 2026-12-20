<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model\Email;

use GhostFrog\EbayShadow\Model\Email\Format;

/** The pieces Live's emails are laid out with, so they all look the same. Every text given is escaped here. */
class Card
{
    public const ORANGE = '#eb5202';
    public const GREEN = '#1b6e3c';
    public const RED = '#b3261e';
    public const GREY = '#9a968d';
    public const END = '</td></tr></table>';
    private const SMALL = '#52514e';
    private const LINE = '#e3e0d9';
    private const TABLE = '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%';

    public function __construct(private readonly Format $format)
    {
    }

    /** Opens a card; END closes it. */
    public function start(string $colour): string
    {
        return self::TABLE . ';max-width:600px;margin:0 0 24px;border:1px solid ' . self::LINE . ';border-top:5px solid '
            . $colour . ';border-collapse:separate;background:#ffffff"><tr><td style="padding:16px">';
    }

    /** The photo, the title as a link to eBay and the condition. */
    public function item(array $item, ?string $photo, string $condition): string
    {
        $e = $this->format->e(...);
        return self::TABLE . '"><tr>'
            . ($photo === null ? '' : '<td style="width:112px;vertical-align:top;padding:0 14px 0 0"><a href="'
                . $e($item['url']) . '"><img src="' . $e($photo) . '" width="112" alt="The seller\'s first photo" '
                . 'style="display:block;width:112px;height:auto;border:0"></a></td>')
            . '<td style="vertical-align:top"><div style="font-size:16px;line-height:1.35;font-weight:600">'
            . $this->format->link($item) . '</div><div style="font-size:14px;color:' . self::SMALL . ';margin-top:6px">'
            . $e($condition) . '</div></td></tr></table>';
    }

    /** The one thing to see first: an amount with a few words above it, or with no amount, the words alone. */
    public function headline(string $words, ?string $amount = null, string $colour = ''): string
    {
        $e = $this->format->e(...);
        return $amount === null
            ? '<div style="margin:18px 0 0;font-size:24px;line-height:1.25;font-weight:700">' . $e($words) . '</div>'
            : '<div style="margin:18px 0 0;font-size:15px">' . $e($words) . '</div>'
                . '<div style="font-size:38px;line-height:1.15;font-weight:700' . ($colour === '' ? '' : ";color:$colour")
                . '">' . $e($amount) . '</div>';
    }

    /** What goes under the headline. @param list<string> $lines */
    public function under(string $strong, array $lines = []): string
    {
        return '<div style="font-size:15px;line-height:1.5;margin-top:4px"><strong>' . $this->format->e($strong) . '</strong>'
            . implode('', array_map(fn(string $line): string => '<br>' . $this->format->e($line), $lines)) . '</div>';
    }

    public function button(string $url, string $words): string
    {
        return '<div style="margin:14px 0 18px"><a href="' . $this->format->e($url) . '" style="display:inline-block;'
            . 'background:#c24100;color:#ffffff;font-size:16px;font-weight:700;text-decoration:none;padding:12px 22px;'
            . 'border-radius:4px">' . $this->format->e($words) . '</a></div>';
    }

    /** Three figures side by side. @param list<array{0: string, 1: string, 2?: string}> $figures Words, figure, colour. */
    public function figures(array $figures): string
    {
        $out = self::TABLE . ';background:#f7f6f3"><tr>';
        foreach ($figures as $figure) {
            $out .= '<td style="width:33%;padding:10px 8px 10px 12px;vertical-align:top"><div style="font-size:12px;color:'
                . self::SMALL . '">' . $this->format->e($figure[0]) . '</div><div style="font-size:18px;font-weight:700;'
                . 'margin-top:2px;' . (isset($figure[2]) ? "color:{$figure[2]}" : '') . '">' . $this->format->e($figure[1])
                . '</div></td>';
        }
        return $out . '</tr></table>';
    }

    /** @param array<string, string> $facts Name => words. Nothing when empty. */
    public function facts(string $heading, array $facts): string
    {
        $out = $facts === [] ? '' : $this->heading($heading);
        foreach ($facts as $name => $words) {
            $out .= '<div style="font-size:15px;line-height:1.45;margin:0 0 6px"><strong>' . $this->format->e($name)
                . ':</strong> ' . $this->format->e($words) . '</div>';
        }
        return $out;
    }

    /** @param list<string> $points Nothing when empty. */
    public function points(string $heading, array $points): string
    {
        if ($points === []) {
            return '';
        }
        $out = $this->heading($heading) . '<ul style="margin:0;padding:0 0 0 20px;font-size:15px;line-height:1.45">';
        foreach ($points as $point) {
            $out .= '<li style="margin:0 0 6px">' . $this->format->e($point) . '</li>';
        }
        return $out . '</ul>';
    }

    public function words(string $heading, string $words): string
    {
        return $words === '' ? '' : $this->heading($heading) . '<div style="font-size:15px;line-height:1.5">'
            . $this->format->e($words) . '</div>';
    }

    /**
     * Amounts under each other. Nothing when there are none.
     *
     * @param list<array{0: string, 1: float}> $rows
     * @param array{0: string, 1: float}|null $total
     */
    public function sums(string $heading, array $rows, ?array $total = null, string $note = ''): string
    {
        if ($rows === []) {
            return '';
        }
        $out = $this->heading($heading)
            . '<table cellpadding="0" cellspacing="0" style="width:100%;font-size:14px;border-collapse:collapse">';
        foreach ([...$rows, ...($total === null ? [] : [$total])] as $i => [$label, $amount]) {
            $bold = $i === count($rows) ? 'font-weight:700;' : '';
            $out .= '<tr><td style="padding:5px 8px 5px 0;' . $bold . 'border-top:1px solid ' . self::LINE . '">'
                . $this->format->e($label) . '</td><td style="padding:5px 0;text-align:right;white-space:nowrap;' . $bold
                . 'border-top:1px solid ' . self::LINE . '">' . $this->format->e(Format::money($amount)) . '</td></tr>';
        }
        return $out . '</table>' . ($note === '' ? '' : '<div style="font-size:13px;color:' . self::SMALL
            . ';margin-top:6px">' . $this->format->e($note) . '</div>');
    }

    /** "£14 to £19", in whole pounds. @param array{0: float, 1: float} $amounts Lowest and highest. */
    public static function range(array $amounts): string
    {
        [$low, $high] = array_map(static function (float $amount): string {
            $whole = (int)round($amount);
            return ($whole < 0 ? '-£' : '£') . number_format(abs($whole));
        }, $amounts);
        return $low === $high ? $low : "$low to $high";
    }

    /** Green for a profit, red when it could be a loss. */
    public static function colour(float $profit): string
    {
        return $profit < 0 ? self::RED : self::GREEN;
    }

    private function heading(string $words): string
    {
        return '<div style="font-size:15px;font-weight:700;margin:20px 0 6px">' . $this->format->e($words) . '</div>';
    }
}
