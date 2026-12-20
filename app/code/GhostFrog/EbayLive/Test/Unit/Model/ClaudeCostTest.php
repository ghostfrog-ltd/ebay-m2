<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Test\Unit\Model;

use GhostFrog\EbayLive\Model\ClaudeCost;
use PHPUnit\Framework\TestCase;

final class ClaudeCostTest extends TestCase
{
    public function testTheLineGivesTheCostAndTheProfitAfterIt(): void
    {
        self::assertSame('Claude has checked 12 items for Live, costing about £0.62 of your API credit. '
            . 'Profit after that: £16.38.', ClaudeCost::line(12, '£0.62', '£16.38'));
        self::assertStringContainsString('1 item for', ClaudeCost::line(1, '£0.03', '-£0.03'));
        self::assertSame('Claude has not checked anything for Live yet.', ClaudeCost::line(0, '£0.00', '£0.00'));
    }
}
