<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Cron;

use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Ideas\Reports;
use GhostFrog\Youtube\Model\Niches;

/** Asks for each active niche's ideas once a week, once there are scores to base them on. */
class WeeklyIdeas
{
    public function __construct(
        private readonly Config $config,
        private readonly Niches $niches,
        private readonly Reports $reports
    ) {
    }

    public function execute(): void
    {
        if (!$this->config->weeklyIdeas() || !$this->config->claudeEnabled() || !$this->config->canCollect()
            || !$this->config->amendmentAccepted()) {
            return;
        }
        foreach (array_keys($this->niches->all(true)) as $nicheId) {
            $this->reports->request($nicheId);
        }
    }
}
