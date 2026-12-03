<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\HotPicks;

use DateTimeImmutable;
use DateTimeZone;
use GhostFrog\Ebay\Model\Api\QuotaUnavailable;
use GhostFrog\Ebay\Model\Collection\BrowseClient;
use GhostFrog\Ebay\Model\PriceRefresh\Observation;
use GhostFrog\Ebay\Model\PriceRefresh\Queue;
use GhostFrog\Ebay\Model\PriceRefresh\Settings as RefreshSettings;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Price-checks the top accessory candidates just before a Hot Picks email, so a sold one is not emailed.
 * A listing that cannot be checked stays unchecked and is left out of the email.
 */
final class AccessoryCheck
{
    public function __construct(
        private readonly Picker $picker,
        private readonly RefreshSettings $refreshSettings,
        private readonly Queue $queue,
        private readonly BrowseClient $browse,
        private readonly Observation $observation,
        private readonly LoggerInterface $logger
    ) {
    }

    /** @return array{checked: int, unavailable: int, failed: int, paused: ?string} */
    public function run(): array
    {
        $counts = ['checked' => 0, 'unavailable' => 0, 'failed' => 0, 'paused' => null];
        if (!$this->refreshSettings->enabled()) {
            return ['paused' => 'api_disabled'] + $counts;
        }
        foreach ($this->picker->uncheckedAccessories() as $id) {
            $snapshot = $this->queue->candidateSnapshot($id);
            if ($snapshot === null) {
                continue;
            }
            $startedAt = gmdate('Y-m-d H:i:s');
            try {
                $item = $this->browse->getItem((string)$snapshot['external_id']);
                $fields = $this->observation->fields(
                    (string)$snapshot['external_id'],
                    $item,
                    new DateTimeImmutable('now', new DateTimeZone('UTC'))
                );
                if ($this->queue->record($id, $snapshot, $fields, $startedAt)) {
                    ++$counts[$fields['status'] === 'live' ? 'checked' : 'unavailable'];
                }
            } catch (QuotaUnavailable $exception) {
                $counts['paused'] = $exception->reason;
                break;
            } catch (Throwable $exception) {
                ++$counts['failed'];
                $this->logger->warning('GhostFrog hot picks could not check accessory {listing_id} ({type}).', [
                    'listing_id' => $id, 'type' => get_class($exception),
                ]);
            }
        }
        if ($counts['checked'] || $counts['unavailable'] || $counts['failed'] || $counts['paused']) {
            $this->logger->info('GhostFrog hot picks accessory checks.', $counts);
        }
        return $counts;
    }
}
