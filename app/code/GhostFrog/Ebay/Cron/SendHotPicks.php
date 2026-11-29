<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Cron;

use GhostFrog\Ebay\Model\HotPicks\Digest;
use GhostFrog\Ebay\Model\HotPicks\Settings;
use Magento\Framework\FlagManager;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/** Runs every minute and emails new hot picks at most once per configured interval, inside the send window. */
final class SendHotPicks
{
    private const LOCK = 'ghostfrog_ebay_hot_picks_email';
    public const LAST_ATTEMPT_FLAG = 'ghostfrog_ebay_hot_picks_last_email';

    public function __construct(
        private readonly Settings $settings,
        private readonly Digest $digest,
        private readonly FlagManager $flags,
        private readonly LockManagerInterface $lock,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        if (!$this->settings->emailEnabled()) {
            return;
        }
        $hour = (int)(new \DateTimeImmutable('now', new \DateTimeZone($this->settings->timezone())))->format('G');
        $last = (int)$this->flags->getFlagData(self::LAST_ATTEMPT_FLAG);
        // A few seconds' slack so cron start jitter does not push a 3-minute rate to 4.
        if (!$this->settings->inWindow($hour) || time() - $last < $this->settings->sendEveryMinutes() * 60 - 15
            || !$this->lock->lock(self::LOCK, 0)) {
            return;
        }
        try {
            $count = $this->digest->send(!$this->settings->emailOnlyNew());
            if ($count > 0) {
                $this->flags->saveFlag(self::LAST_ATTEMPT_FLAG, time());
                $this->logger->info('GhostFrog emailed {count} hot picks.', ['count' => $count]);
            }
        } catch (Throwable $exception) {
            // Back off for one interval so a broken SMTP setting does not retry every minute.
            $this->flags->saveFlag(self::LAST_ATTEMPT_FLAG, time());
            $this->logger->error('GhostFrog hot picks email failed: {message}', ['message' => $exception->getMessage()]);
        } finally {
            $this->lock->unlock(self::LOCK);
        }
    }
}
