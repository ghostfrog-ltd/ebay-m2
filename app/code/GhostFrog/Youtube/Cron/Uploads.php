<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Cron;

use GhostFrog\Youtube\Model\Collector;

class Uploads
{
    public function __construct(private readonly Collector $collector)
    {
    }

    public function execute(): void
    {
        $this->collector->uploads();
    }
}
