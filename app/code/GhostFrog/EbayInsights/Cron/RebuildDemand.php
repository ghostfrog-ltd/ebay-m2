<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Cron;

use GhostFrog\EbayInsights\Model\Demand\Rebuild;

/** Nightly full rebuild of the Repeat Demand report. */
class RebuildDemand
{
    public function __construct(private readonly Rebuild $rebuild)
    {
    }

    public function execute(): void
    {
        $this->rebuild->full();
    }
}
