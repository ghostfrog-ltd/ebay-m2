<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model;

use GhostFrog\Ebay\Api\SlackInterface;
use GhostFrog\Ebay\Model\HotPicks\Settings as HotPicksSettings;
use GhostFrog\EbayShadow\Model\Alerts;
use GhostFrog\EbayShadow\Model\Email\EmailSettings;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

/** Send Shadow Messages: one switch over the emails and Slack. */
final class MessagesSwitchTest extends TestCase
{
    private function settings(?string $messages, string $each = '1'): EmailSettings
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(static fn(string $path): ?string => match ($path) {
            'ghostfrog_ebayshadow/general/messages' => $messages,
            'ghostfrog_ebayshadow/email/recipients' => 'me@example.test',
            default => $each,
        });
        // Final, and not asked anything here.
        $hotPicks = (new \ReflectionClass(HotPicksSettings::class))->newInstanceWithoutConstructor();
        return new EmailSettings($config, $hotPicks);
    }

    private function slackCalls(EmailSettings $settings): int
    {
        $sent = 0;
        $slack = $this->createStub(SlackInterface::class);
        $slack->method('available')->willReturn(true);
        $slack->method('sendText')->willReturnCallback(static function () use (&$sent): bool {
            ++$sent;
            return true;
        });
        $alerts = new Alerts($slack, $settings);
        $alerts->summary('Pot 1: cash £1.00');
        $alerts->buy('Shadow 1', ['title' => 'Console', 'max_bid' => 50, 'price_current' => 40,
            'end_time' => '2026-12-20 14:00:00', 'predicted_resale' => 90, 'cautious_profit' => 20, 'roi_percent' => 30,
            'score' => 0.1]);
        return $sent;
    }

    public function testOffStopsEveryEmailAndSlackMessage(): void
    {
        $off = $this->settings('0');
        self::assertFalse($off->eventsEnabled());
        self::assertFalse($off->hourlyEnabled());
        self::assertSame(0, $this->slackCalls($off));
    }

    public function testOnLeavesEachMessageToItsOwnSetting(): void
    {
        foreach (['1', null] as $messages) {
            self::assertTrue($this->settings($messages)->eventsEnabled());
            self::assertTrue($this->settings($messages)->hourlyEnabled());
            self::assertFalse($this->settings($messages, '0')->eventsEnabled());
            self::assertSame(2, $this->slackCalls($this->settings($messages)));
        }
    }

    public function testOffKeepsTheRecipientsLiveTradingShares(): void
    {
        self::assertSame(['me@example.test'], $this->settings('0')->recipients());
    }
}
