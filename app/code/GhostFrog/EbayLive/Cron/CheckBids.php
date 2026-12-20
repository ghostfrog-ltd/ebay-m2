<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Cron;

use GhostFrog\EbayLive\Model\Bids;
use Psr\Log\LoggerInterface;
use Throwable;

/** Every five minutes: asks eBay whether you bid on what Live picked. Runs with Live switched off too, for earlier picks. */
class CheckBids
{
    public function __construct(private readonly Bids $bids, private readonly LoggerInterface $logger)
    {
    }

    public function execute(): void
    {
        try {
            $this->bids->check();
        } catch (Throwable $error) {
            $this->logger->warning('GhostFrog Live could not ask eBay about your bids: {message}',
                ['message' => $error->getMessage()]);
        }
    }
}
