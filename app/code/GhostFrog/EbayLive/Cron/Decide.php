<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Cron;

use GhostFrog\EbayLive\Model\Picks;
use Magento\Framework\Lock\LockManagerInterface;

/**
 * Picks, then tells you at once: an auction may have only minutes left. Takes Shadow's decision lock, so the two
 * never put the same listing to Claude at the same time.
 */
class Decide
{
    private const SHADOW_LOCK = 'ghostfrog_ebayshadow_decide';

    public function __construct(
        private readonly Picks $picks,
        private readonly Messages $messages,
        private readonly LockManagerInterface $lock
    ) {
    }

    public function execute(): void
    {
        if ($this->picks->stoppedBy() !== null || !$this->lock->lock(self::SHADOW_LOCK, 30)) {
            return;
        }
        try {
            $result = $this->picks->run();
        } finally {
            $this->lock->unlock(self::SHADOW_LOCK);
        }
        if (($result['picked'] ?? 0) > 0) {
            $this->messages->execute();
        }
    }
}
