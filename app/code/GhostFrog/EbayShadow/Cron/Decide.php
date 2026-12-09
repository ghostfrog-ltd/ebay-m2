<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Cron;

use GhostFrog\EbayShadow\Model\Decisions;
use GhostFrog\EbayShadow\Model\ShadowList\Builder as ShadowList;
use Magento\Framework\Lock\LockManagerInterface;

/** Rebuilds the Shadow List, then decides. One run at a time; a run that finds the lock taken does nothing. */
class Decide
{
    public function __construct(
        private readonly Decisions $job,
        private readonly LockManagerInterface $lock,
        private readonly ShadowList $list
    ) {
    }

    public function execute(): void
    {
        if (!$this->lock->lock('ghostfrog_ebayshadow_decide', 0)) {
            return;
        }
        try {
            $this->list->run();
            $this->job->run();
        } finally {
            $this->lock->unlock('ghostfrog_ebayshadow_decide');
        }
    }
}
