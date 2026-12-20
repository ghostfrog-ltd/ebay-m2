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
        $alert = $this->alert();
        $alert->rejected('401 invalid x-api-key');
        $alert->rejected('401 invalid x-api-key');
        $alert->working();
        $alert->rejected('401 invalid x-api-key');
        self::assertSame(array_fill(0, 2, [['me@example.test'], 'Claude API key stopped working']), $alert->sent);
    }

    public function testRunningOutOfCreditHasItsOwnEmail(): void
    {
        $alert = $this->alert();
        $alert->rejected('401 invalid x-api-key');
        $alert->outOfCredit('credit balance is too low');
        $alert->outOfCredit('credit balance is too low');
        $alert->working();
        $alert->outOfCredit('credit balance is too low');
        self::assertSame(['Claude API key stopped working', 'Claude API credit has run out',
            'Claude API credit has run out'], array_column($alert->sent, 1));
    }

    private function alert(): KeyAlert
    {
        $set = [];
        $flags = $this->createMock(FlagManager::class);
        $flags->method('getFlagData')->willReturnCallback(static function ($code) use (&$set) {
            return $set[$code] ?? null;
        });
        $flags->method('saveFlag')->willReturnCallback(static function ($code, $value) use (&$set) {
            $set[$code] = $value;
            return true;
        });
        $flags->method('deleteFlag')->willReturnCallback(static function ($code) use (&$set) {
            unset($set[$code]);
            return true;
        });
        $emails = $this->createMock(EmailSettings::class);
        $emails->method('recipients')->willReturn(['me@example.test']);
        $format = $this->createMock(Format::class);
        $format->method('page')->willReturnArgument(0);
        $format->method('e')->willReturnArgument(0);
        $mailer = (new \ReflectionClass(Mailer::class))->newInstanceWithoutConstructor();
        return new class($emails, $mailer, $format, $flags, new NullLogger()) extends KeyAlert {
            public array $sent = [];

            protected function send(array $to, string $subject, string $html, string $text): void
            {
                $this->sent[] = [$to, $subject];
            }
        };
    }
}
