<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Cron;

use GhostFrog\EbayLive\Model\Email\HourlyMail;
use GhostFrog\EbayLive\Model\Settings;
use Psr\Log\LoggerInterface;
use Throwable;

/** On the hour, inside Live's hours: emails the summary. */
class HourlyEmail
{
    public function __construct(
        private readonly Settings $settings,
        private readonly HourlyMail $mail,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        if (!$this->settings->enabled() || !$this->settings->hourlyEmail()
            || !$this->settings->inHours($this->settings->localHour(time()))) {
            return;
        }
        try {
            $this->mail->send();
        } catch (Throwable $error) {
            $this->logger->error('GhostFrog Live hourly email failed: {message}', ['message' => $error->getMessage()]);
        }
    }
}
