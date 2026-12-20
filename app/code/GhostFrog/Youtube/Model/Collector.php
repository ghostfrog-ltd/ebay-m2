<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model;

use GhostFrog\Youtube\Model\Api\QuotaException;
use GhostFrog\Youtube\Model\Collect\Channels;
use GhostFrog\Youtube\Model\Collect\Discovery;
use GhostFrog\Youtube\Model\Collect\Popular;
use GhostFrog\Youtube\Model\Collect\Purge;
use GhostFrog\Youtube\Model\Collect\Stats;
use GhostFrog\Youtube\Model\Collect\Uploads;
use GhostFrog\Youtube\Model\Metrics\Scorer;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The collecting jobs, one at a time. Each is safe to run again: what is not due is skipped. Without an API key
 * only the clean-up and the scores run.
 */
class Collector
{
    private const LOCK = 'ghostfrog_youtube_collect';

    public function __construct(
        private readonly Config $config,
        private readonly Popular $popular,
        private readonly Discovery $discovery,
        private readonly Channels $channels,
        private readonly Uploads $uploads,
        private readonly Stats $stats,
        private readonly Purge $purge,
        private readonly Scorer $scorer,
        private readonly Status $status,
        private readonly LockManagerInterface $lock,
        private readonly LoggerInterface $logger
    ) {
    }

    public function stats(): ?string
    {
        return $this->job('stats', fn(): string => $this->refresh());
    }

    public function uploads(): ?string
    {
        return $this->job('uploads', fn(): string => $this->find() . $this->refresh());
    }

    public function daily(): ?string
    {
        // The clean-up must happen even when the API does not answer.
        if ($this->lock->lock(self::LOCK, 60)) {
            try {
                $this->purge->run();
                $this->scorer->run();
            } finally {
                $this->lock->unlock(self::LOCK);
            }
        }
        return $this->job('daily', fn(): string => sprintf('%d channels refreshed, ', $this->channels->refresh())
            . $this->find() . $this->refresh());
    }

    /** The popular searches are only due once a day. Trying more often catches up after a missed or busy day. */
    private function find(): string
    {
        return sprintf('%d new popular videos, %d channels added, %d new videos; ', $this->popular->run(),
            $this->discovery->run(), $this->uploads->poll());
    }

    private function refresh(): string
    {
        $result = $this->stats->refreshDue();
        return sprintf('%d videos refreshed, %d removed, %d scored.', $result['refreshed'], $result['removed'],
            $this->scorer->run());
    }

    /** @return string|null What was done, or null when it could not run. */
    private function job(string $name, callable $work): ?string
    {
        if (!$this->config->canCollect() || !$this->lock->lock(self::LOCK, $name === 'daily' ? 60 : 0)) {
            return null;
        }
        try {
            $summary = $work();
            $this->status->ran($name, $summary);
            return $summary;
        } catch (QuotaException $error) {
            // Expected on a busy day: what is left is picked up after the reset.
            $this->status->ran($name, 'Stopped: ' . $error->getMessage(), true);
        } catch (Throwable $error) {
            $this->logger->error('GhostFrog YouTube ' . $name . ': ' . $error->getMessage(), ['exception' => $error]);
            $this->status->ran($name, $error->getMessage(), true);
        } finally {
            $this->lock->unlock(self::LOCK);
        }
        return null;
    }
}
