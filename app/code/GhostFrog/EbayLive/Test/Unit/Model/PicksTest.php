<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Test\Unit\Model;

use GhostFrog\EbayLive\Model\Picks;
use PHPUnit\Framework\TestCase;

final class PicksTest extends TestCase
{
    public function testEbaysLongIdBecomesTheNumberLedgerHas(): void
    {
        self::assertSame('840232223144', Picks::itemNumber('v1|840232223144|0'));
        self::assertSame('840232223144', Picks::itemNumber('v1|840232223144|541234567890'));
        self::assertSame('840232223144', Picks::itemNumber('840232223144'));
    }
}
