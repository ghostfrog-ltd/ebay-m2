<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Test\Unit\Model\Sale;

use GhostFrog\EbayLedger\Model\Sale\Suggestion;
use PHPUnit\Framework\TestCase;

class SuggestionTest extends TestCase
{
    private const SWITCH = ['value' => 'unit:1', 'purchased_at' => '2026-11-27 11:30:03',
        'title' => 'Nintendo Switch HAC-001 32GB Black Console w/ Dock Joy-Con Grip Power Adapter'];
    private const SOLD = 'Nintendo Switch HAC-001 32GB Console Bundle Dock Joy-Cons Grip Charger Tested';

    public function testFindsTheSameItemUnderAnotherTitle(): void
    {
        $phone = ['value' => 'unit:2', 'purchased_at' => '2026-11-01 00:00:00', 'title' => 'Apple iPhone 12 64GB Black Unlocked'];
        $this->assertSame('unit:1', Suggestion::best(self::SOLD, '2026-12-08 11:28:10', [$phone, self::SWITCH])['value']);
    }

    public function testNoSuggestionForSomethingElseOrATie(): void
    {
        $this->assertNull(Suggestion::best('Nintendo Switch Dock', '2026-12-08 11:28:10', [self::SWITCH]));
        $this->assertNull(Suggestion::best(self::SOLD, '2026-12-08 11:28:10', [self::SWITCH, ['value' => 'unit:3'] + self::SWITCH]));
        $this->assertNull(Suggestion::best(self::SOLD, '2026-12-08 11:28:10', []));
    }

    public function testNeverSomethingBoughtAfterTheSale(): void
    {
        $this->assertNull(Suggestion::best(self::SOLD, '2026-11-20 00:00:00', [self::SWITCH]));
    }
}
