<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model\Review;

use GhostFrog\Ebay\Model\HotPicks\Mailer;
use GhostFrog\EbayShadow\Model\Email\EmailSettings;
use GhostFrog\EbayShadow\Model\Email\Format;
use GhostFrog\EbayShadow\Model\Review\KeyAlert;
use Magento\Framework\FlagManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class KeyAlertTest extends TestCase
{
    public function testEmailsOnceUntilAWorkingCall(): void
    {
        $flag = null;
        $flags = $this->createMock(FlagManager::class);
        $flags->method('getFlagData')->willReturnCallback(static function () use (&$flag) {
            return $flag;
        });
        $flags->method('saveFlag')->willReturnCallback(static function ($code, $value) use (&$flag) {
            $flag = $value;
            return true;
        });
        $flags->method('deleteFlag')->willReturnCallback(static function () use (&$flag) {
            $flag = null;
            return true;
        });
        $emails = $this->createMock(EmailSettings::class);
        $emails->method('recipients')->willReturn(['me@example.test']);
        $format = $this->createMock(Format::class);
        $format->method('page')->willReturnArgument(0);
        $format->method('e')->willReturnArgument(0);
        $mailer = (new \ReflectionClass(Mailer::class))->newInstanceWithoutConstructor();
        $alert = new class($emails, $mailer, $format, $flags, new NullLogger()) extends KeyAlert {
            public array $sent = [];

            protected function send(array $to, string $subject, string $html, string $text): void
            {
                $this->sent[] = [$to, $subject];
            }
        };
        $alert->rejected('401 invalid x-api-key');
        $alert->rejected('401 invalid x-api-key');
        $alert->working();
        $alert->rejected('401 invalid x-api-key');
        self::assertSame(array_fill(0, 2, [['me@example.test'], 'Shadow: Claude API key stopped working']),
            $alert->sent);
    }
}
