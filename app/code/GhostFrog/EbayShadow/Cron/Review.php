<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Cron;

use GhostFrog\EbayShadow\Model\Review\Reviewer;
use Magento\Framework\Lock\LockManagerInterface;

/** One run at a time; its own job so a slow Claude call never holds up the decisions. */
class Review
{
    public function __construct(private readonly Reviewer $job, private readonly LockManagerInterface $lock)
    {
    }

    public function execute(): void
    {
        if (!$this->lock->lock('ghostfrog_ebayshadow_review', 0)) {
            return;
        }
        try {
            $this->job->run();
        } finally {
            $this->lock->unlock('ghostfrog_ebayshadow_review');
        }
    }
}
