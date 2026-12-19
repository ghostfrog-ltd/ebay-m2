<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Cron;

use GhostFrog\EbayLive\Model\Email\EventMessages;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/** Every minute: sends anything new. Runs with Live switched off too, as items already bought still sell. */
class Messages
{
    private const LOCK = 'ghostfrog_ebaylive_messages';

    public function __construct(
        private readonly EventMessages $messages,
        private readonly LockManagerInterface $lock,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        if (!$this->lock->lock(self::LOCK, 0)) {
            return;
        }
        try {
            $this->messages->send();
        } catch (Throwable $error) {
            $this->logger->error('GhostFrog Live message failed: {message}', ['message' => $error->getMessage()]);
        } finally {
            $this->lock->unlock(self::LOCK);
        }
    }
}
