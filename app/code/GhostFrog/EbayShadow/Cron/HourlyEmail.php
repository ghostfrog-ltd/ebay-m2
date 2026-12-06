<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Cron;

use GhostFrog\EbayShadow\Model\Email\EmailSettings;
use GhostFrog\EbayShadow\Model\Email\HourlyMail;
use Psr\Log\LoggerInterface;
use Throwable;

/** On the hour, inside the send window: emails the shadow summary. */
class HourlyEmail
{
    public function __construct(
        private readonly EmailSettings $settings,
        private readonly HourlyMail $mail,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        $hour = (int)(new \DateTimeImmutable('now', new \DateTimeZone($this->settings->timezone())))->format('G');
        if (!$this->settings->hourlyEnabled() || !$this->settings->inHourlyWindow($hour)) {
            return;
        }
        try {
            $this->mail->send();
        } catch (Throwable $exception) {
            $this->logger->error('GhostFrog Shadow hourly email failed: {message}',
                ['message' => $exception->getMessage()]);
        }
    }
}
