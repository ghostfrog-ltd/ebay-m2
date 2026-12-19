<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Cron;

use GhostFrog\YoutubeStudio\Model\Writing\Writer;
use Magento\Framework\Lock\LockManagerInterface;

/** Scripts and shot lists waiting for Claude. One run at a time, so nothing is paid for twice. */
class Write
{
    private const LOCK = 'ghostfrog_youtubestudio_write';

    public function __construct(private readonly Writer $writer, private readonly LockManagerInterface $lock)
    {
    }

    public function execute(): void
    {
        if (!$this->lock->lock(self::LOCK, 0)) {
            return;
        }
        try {
            $this->writer->runWaiting();
        } finally {
            $this->lock->unlock(self::LOCK);
        }
    }
}
