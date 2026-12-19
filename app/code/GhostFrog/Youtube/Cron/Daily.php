<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Cron;

use GhostFrog\Youtube\Model\Collector;

class Daily
{
    public function __construct(private readonly Collector $collector)
    {
    }

    public function execute(): void
    {
        $this->collector->daily();
    }
}
