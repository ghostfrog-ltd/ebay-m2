<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Cron;

use GhostFrog\YoutubeStudio\Model\Rendering\Jobs;

/** Picks up what the renderer has finished. */
class Sync
{
    public function __construct(private readonly Jobs $jobs)
    {
    }

    public function execute(): void
    {
        $this->jobs->sync();
    }
}
