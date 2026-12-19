<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Block;

use GhostFrog\EbayShadow\Block\Adminhtml\Dashboard\ChangeChart;
use PHPUnit\Framework\TestCase;

final class ChangeChartTest extends TestCase
{
    private const ONE = ['name' => 'Shadow 1', 'place' => 0,
        'days' => ['2026-12-17' => 0.0, '2026-12-18' => -3.88, '2026-12-19' => -3.88]];
    private const TWO = ['name' => 'A <b>', 'place' => 1, 'days' => ['2026-12-18' => 0.0, '2026-12-19' => 2.5]];

    public function testEveryLineIsDrawnAndNamed(): void
    {
        $svg = ChangeChart::svg([self::ONE, self::TWO]);
        self::assertNotFalse(simplexml_load_string($svg), 'valid markup');
        self::assertStringContainsString('Shadow 1 -3.9%', $svg);
        self::assertStringContainsString('A &lt;b&gt; +2.5%', $svg);
        self::assertStringContainsString('17 Dec', $svg);
        self::assertSame(2, substr_count($svg, '<circle'));
    }

    public function testAShadowThatStartedLaterHasNoFigureBefore(): void
    {
        $readout = ChangeChart::readout([self::ONE, self::TWO]);
        self::assertSame(['17 Dec', '18 Dec', '19 Dec'], $readout['days']);
        self::assertSame(['0.0%', '-3.9%', '-3.9%'], $readout['lines'][0]['values']);
        self::assertSame([null, '0.0%', '+2.5%'], $readout['lines'][1]['values']);
    }

    public function testTheScaleTakesInZeroAndEveryValue(): void
    {
        self::assertSame([-1.0, 1.0, 0.5], ChangeChart::scale([['days' => ['2026-12-19' => 0.0]]]), 'not moved yet');
        self::assertSame([-4.0, 0.0, 1.0], ChangeChart::scale([self::ONE]));
        self::assertSame([-4.0, 4.0, 2.0], ChangeChart::scale([self::ONE, self::TWO]));
        [$low, $high] = ChangeChart::scale([['days' => ['2026-12-19' => 140.0]]]);
        self::assertTrue($low === 0.0 && $high >= 140.0);
    }

    public function testAShadowKeepsItsLookOnEveryTab(): void
    {
        $alone = ChangeChart::readout([self::TWO])['lines'][0]['colour'];
        self::assertSame($alone, ChangeChart::readout([self::ONE, self::TWO])['lines'][1]['colour']);
    }

    public function testNothingToDraw(): void
    {
        self::assertSame('', ChangeChart::svg([]));
        self::assertSame([], ChangeChart::readout([])['days']);
    }
}
