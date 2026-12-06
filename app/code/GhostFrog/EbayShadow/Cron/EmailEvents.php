<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Cron;

use GhostFrog\EbayShadow\Model\Email\EventMail;
use Magento\Framework\FlagManager;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/** Every minute: emails anything shadow has just done. After a failed send it waits ten minutes before retrying. */
class EmailEvents
{
    private const LOCK = 'ghostfrog_ebayshadow_event_email';
    private const FAILED_FLAG = 'ghostfrog_ebayshadow_event_email_failed';
    private const RETRY_SECONDS = 600;

    public function __construct(
        private readonly EventMail $mail,
        private readonly FlagManager $flags,
        private readonly LockManagerInterface $lock,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        if (time() - (int)$this->flags->getFlagData(self::FAILED_FLAG) < self::RETRY_SECONDS
            || !$this->lock->lock(self::LOCK, 0)) {
            return;
        }
        try {
            $count = $this->mail->send();
            if ($count > 0) {
                $this->logger->info('GhostFrog Shadow emailed {count} events.', ['count' => $count]);
            }
        } catch (Throwable $exception) {
            $this->flags->saveFlag(self::FAILED_FLAG, time());
            $this->logger->error('GhostFrog Shadow event email failed: {message}',
                ['message' => $exception->getMessage()]);
        } finally {
            $this->lock->unlock(self::LOCK);
        }
    }
}
