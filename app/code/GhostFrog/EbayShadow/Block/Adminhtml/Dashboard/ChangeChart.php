<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Block\Adminhtml\Dashboard;

/**
 * Draws how far each Shadow is up or down on its starting money, day by day, as inline SVG with no libraries.
 * In percent, so pots of different sizes compare fairly. Pure, for tests.
 */
final class ChangeChart
{
    /** One colour and dash per Shadow, by its place in the list, so a Shadow looks the same on every tab. */
    private const STYLES = [
        ['#257de0', ''], ['#f47230', '10 5'], ['#00b894', '2 4'], ['#f2a600', '14 4 2 4'],
        ['#ee7fac', ''], ['#008a17', '10 5'], ['#6a4ce2', '2 4'], ['#ec4647', '14 4 2 4'],
    ];
    private const OTHER = ['#878787', ''];
    private const INK = '#666666';
    private const WIDTH = 900;
    private const LEFT = 48;
    private const RIGHT = 190;
    private const TOP = 14;
    private const BOTTOM = 26;
    /** With more lines than this, the names go in the legend only. */
    private const NAMED_AT_END = 4;
    private const LABEL_GAP = 16;

    /** @return array{0: string, 1: string} Line colour and dash pattern. */
    public static function style(int $place): array
    {
        return self::STYLES[$place] ?? self::OTHER;
    }

    /** "+2.5%", "-3.9%" or "0.0%". */
    public static function percent(float $value): string
    {
        $value = round($value, 1);
        return ($value > 0 ? '+' : ($value < 0 ? '-' : '')) . number_format(abs($value), 1) . '%';
    }

    /**
     * @param list<array{name: string, place: int, days: array<string, float>}> $lines Days are Y-m-d => percent,
     *     one for every day from the pot's start to today.
     */
    public static function svg(array $lines, int $height = 240): string
    {
        $lines = array_values(array_filter($lines, static fn(array $line): bool => $line['days'] !== []));
        if ($lines === []) {
            return '';
        }
        $days = self::days($lines);
        [$low, $high, $step] = self::scale($lines);
        $right = self::WIDTH - self::RIGHT;
        $x = static fn(int $index): float => round(self::LEFT + ($right - self::LEFT) * $index / max(1, count($days) - 1), 1);
        $y = static fn(float $value): float => round(self::TOP + ($height - self::TOP - self::BOTTOM)
            * ($high - $value) / ($high - $low), 1);

        $out = sprintf('<svg viewBox="0 0 %d %d" role="img" tabindex="0" aria-label="%s">', self::WIDTH, $height,
            self::e(self::summary($lines)));
        for ($tick = $low; $tick <= $high + $step / 100; $tick += $step) {
            $zero = abs($tick) < $step / 100;
            $out .= sprintf('<line x1="%d" y1="%s" x2="%d" y2="%2$s" stroke="%s"/>', self::LEFT, $y($tick), $right,
                $zero ? '#9a9a9a' : '#e7e7e7')
                . self::label($zero ? '0%' : self::tick($tick, $step), self::LEFT - 8, $y($tick) + 4, 'end');
        }
        $out .= self::label(self::day($days[0]), self::LEFT, $height - 6)
            . self::label(self::day($days[count($days) - 1]), $right, $height - 6, 'end')
            . sprintf('<line class="gfs-cross" x1="0" y1="%d" x2="0" y2="%d" stroke="#9a9a9a" visibility="hidden"/>',
                self::TOP, $height - self::BOTTOM);

        $index = array_flip($days);
        $ends = [];
        foreach ($lines as $line) {
            [$colour, $dash] = self::style($line['place']);
            $path = '';
            $last = 0.0;
            foreach ($line['days'] as $day => $value) {
                // The worth only moves when a sale pays out, so the line steps rather than slopes.
                $path .= $path === '' ? 'M' . $x($index[$day]) . ' ' . $y($value)
                    : 'H' . $x($index[$day]) . ($value === $last ? '' : 'V' . $y($value));
                $last = $value;
            }
            $out .= sprintf('<path d="%s" fill="none" stroke="%s" stroke-width="2" stroke-linejoin="round" '
                . 'stroke-linecap="round"%s/>', $path, $colour, $dash === '' ? '' : " stroke-dasharray=\"$dash\"")
                . sprintf('<circle cx="%s" cy="%s" r="4" fill="%s" stroke="#fff" stroke-width="2"/>', $right, $y($last), $colour);
            $ends[] = ['y' => $y($last), 'text' => mb_strimwidth($line['name'], 0, 20, '…') . ' ' . self::percent($last)];
        }
        if (count($ends) <= self::NAMED_AT_END) {
            $out .= self::endLabels($ends, $right);
        }
        return $out . '</svg>';
    }

    /** What the chart's hover readout needs: the days, and each line's value on them (null before it started). */
    public static function readout(array $lines): array
    {
        $lines = array_values(array_filter($lines, static fn(array $line): bool => $line['days'] !== []));
        $days = $lines === [] ? [] : self::days($lines);
        return [
            'left' => self::LEFT, 'right' => self::WIDTH - self::RIGHT, 'width' => self::WIDTH,
            'days' => array_map(self::day(...), $days),
            'lines' => array_map(static fn(array $line): array => [
                'name' => $line['name'], 'colour' => self::style($line['place'])[0],
                'values' => array_map(static fn(string $day): ?string => isset($line['days'][$day])
                    ? self::percent($line['days'][$day]) : null, $days),
            ], $lines),
        ];
    }

    /** @return list<string> Every day any line covers. */
    private static function days(array $lines): array
    {
        $days = array_keys(array_merge(...array_column($lines, 'days')));
        sort($days);
        return $days;
    }

    /**
     * Round gridlines that take in zero and every value.
     *
     * @return array{0: float, 1: float, 2: float} Lowest, highest and step.
     */
    public static function scale(array $lines): array
    {
        $values = array_merge([0.0], ...array_map(static fn(array $line): array => array_values($line['days']), $lines));
        // A pot that has not moved yet still gets a chart, at one percent either way.
        $low = min(min($values), max($values) > 0 ? 0.0 : -1.0);
        $high = max(max($values), min($values) < 0 ? 0.0 : 1.0);
        foreach ([0.5, 1, 2, 5, 10, 20, 50, 100, 200, 500, 1000] as $step) {
            if (($high - $low) / $step <= 5) {
                break;
            }
        }
        return [floor($low / $step) * $step, ceil($high / $step) * $step, (float)$step];
    }

    /** Names beside the line ends, spread out when close, each tied to its line. */
    private static function endLabels(array $ends, int $right): string
    {
        usort($ends, static fn(array $a, array $b): int => $a['y'] <=> $b['y']);
        $out = '';
        $previous = -INF;
        foreach ($ends as $end) {
            $at = max($end['y'], $previous + self::LABEL_GAP);
            $previous = $at;
            if ($at !== $end['y']) {
                $out .= sprintf('<path d="M%d %sL%d %s" stroke="#b3b3b3" fill="none"/>', $right + 5, $end['y'], $right + 13, $at);
            }
            $out .= self::label($end['text'], $right + 16, $at + 4, 'start', '#191919');
        }
        return $out;
    }

    private static function tick(float $value, float $step): string
    {
        return ($value > 0 ? '+' : '-') . number_format(abs($value), $step < 1 ? 1 : 0) . '%';
    }

    private static function day(string $day): string
    {
        return gmdate('j M', (int)strtotime($day . ' UTC'));
    }

    private static function summary(array $lines): string
    {
        return 'Change since start: ' . implode(', ', array_map(static fn(array $line): string =>
            $line['name'] . ' ' . self::percent((float)end($line['days'])), $lines));
    }

    private static function label(string $text, float $x, float $y, string $anchor = 'start', string $ink = self::INK): string
    {
        return sprintf('<text x="%s" y="%s" font-size="12" fill="%s" text-anchor="%s">%s</text>', $x, $y, $ink, $anchor,
            self::e($text));
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES);
    }
}
