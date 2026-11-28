<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model\Queue;

use GhostFrog\EbayInsights\Model\Demand\Rebuild;
use GhostFrog\EbayInsights\Model\State;

/**
 * Runs a "Rebuild now" request from the message queue. The message is the request time; a rebuild that
 * started after it already covers it, so repeated clicks cost one rebuild.
 */
class RebuildConsumer
{
    public const TOPIC = 'ghostfrog.insights.demand.rebuild';

    public function __construct(private readonly Rebuild $rebuild, private readonly State $state)
    {
    }

    public function process(string $requestedAt): void
    {
        $started = $this->state->get(State::STARTED_AT);
        if ($started !== null && $started >= $requestedAt) {
            return;
        }
        $this->rebuild->full();
    }
}
