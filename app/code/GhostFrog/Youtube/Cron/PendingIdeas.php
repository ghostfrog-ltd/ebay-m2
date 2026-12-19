<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Cron;

use GhostFrog\Youtube\Model\Ideas\Reports;
use Magento\Framework\Lock\LockManagerInterface;

/** Writes the reports that were asked for. One run at a time. */
class PendingIdeas
{
    private const LOCK = 'ghostfrog_youtube_ideas';

    public function __construct(private readonly Reports $reports, private readonly LockManagerInterface $lock)
    {
    }

    public function execute(): void
    {
        if (!$this->lock->lock(self::LOCK, 0)) {
            return;
        }
        try {
            $this->reports->runPending();
        } finally {
            $this->lock->unlock(self::LOCK);
        }
    }
}
