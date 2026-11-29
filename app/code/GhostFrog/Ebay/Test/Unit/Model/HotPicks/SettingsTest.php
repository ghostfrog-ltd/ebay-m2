<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Test\Unit\Model\HotPicks;

use GhostFrog\Ebay\Model\HotPicks\Settings;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

class SettingsTest extends TestCase
{
    private function settings(array $values): Settings
    {
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(
            static fn (string $path) => $values[str_replace('ghostfrog_ebay/', '', $path)] ?? null
        );
        return new Settings($config);
    }

    public function testDaytimeWindow(): void
    {
        $s = $this->settings(['hot_picks/window_start_hour' => '7', 'hot_picks/window_end_hour' => '23']);
        $this->assertFalse($s->inWindow(6));
        $this->assertTrue($s->inWindow(7));
        $this->assertTrue($s->inWindow(22));
        $this->assertFalse($s->inWindow(23));
    }

    public function testOvernightWindow(): void
    {
        $s = $this->settings(['hot_picks/window_start_hour' => '22', 'hot_picks/window_end_hour' => '2']);
        $this->assertTrue($s->inWindow(23));
        $this->assertTrue($s->inWindow(1));
        $this->assertFalse($s->inWindow(12));
    }

    public function testEqualHoursMeanAllDay(): void
    {
        $s = $this->settings(['hot_picks/window_start_hour' => '0', 'hot_picks/window_end_hour' => '0']);
        $this->assertTrue($s->inWindow(3));
    }

    public function testCountFallsBackAndClamps(): void
    {
        $s = $this->settings(['hot_picks/working_count' => '', 'hot_picks/faulty_count' => '500']);
        $this->assertSame(5, $s->count('working'));
        $this->assertSame(50, $s->count('faulty'));
    }

    public function testRecipientsFallBackToEmailAlerts(): void
    {
        $s = $this->settings(['email/alert_to' => 'a@example.com, bad, b@example.com']);
        $this->assertSame(['a@example.com', 'b@example.com'], $s->recipients());
    }
}
