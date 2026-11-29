<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Research;

use GhostFrog\Ebay\Model\Api\QuotaUnavailable;
use GhostFrog\Ebay\Model\Api\Usage;
use GhostFrog\Ebay\Model\Collection\BrowseClient;
use GhostFrog\Ebay\Model\Collection\ListingSummary;
use GhostFrog\Ebay\Model\Collection\SourceSearches;
use GhostFrog\Ebay\Model\ResourceModel\Listing;
use GhostFrog\Ebay\Model\ResourceModel\Source;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Daily snapshot of research listings: one Browse getItem per listing per UTC day, storing the quantity
 * available and eBay's estimated sold quantity, so units sold per week is the difference between snapshots.
 *
 * Cron runs it hourly; each run takes listings not yet read today, up to the batch size and what is left of
 * the daily cap. It is the lowest-priority Browse work: it stops while the balance above the discovery
 * reserve is under the configured headroom, leaving opportunity refreshes and searches their share.
 */
final class Snapshots
{
    private const CONFIG = 'ghostfrog_ebay/research/';
    private const LOCK = 'ghostfrog_ebay_research_snapshots';
    private const MAX_ERRORS = 5;
    // A listing that has not come back in a research search for this long stops being tracked.
    private const TRACK_DAYS = 30;
    private const LIVE_STATUSES = ['live', 'active', 'open', 'ending', 'ending_soon', 'unknown'];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly ScopeConfigInterface $config,
        private readonly BrowseClient $browse,
        private readonly ListingSummary $summary,
        private readonly Usage $usage,
        private readonly LockManagerInterface $lock,
        private readonly LoggerInterface $logger
    ) {
    }

    /** Cron entry point. */
    public function execute(): void
    {
        if (!$this->config->isSetFlag(self::CONFIG . 'snapshot_enabled')) {
            return;
        }
        $result = $this->run();
        if (($result['checked'] ?? 0) > 0 || isset($result['stopped'])) {
            $this->logger->info('GhostFrog research snapshots: ' . json_encode($result, JSON_THROW_ON_ERROR));
        }
    }

    /** @return array<string, mixed> counts by outcome, the stop reason when the run ended early */
    public function run(?int $limit = null, bool $preview = false): array
    {
        if (!$preview && !$this->apiEnabled()) {
            return ['status' => 'disabled'];
        }
        if (!$preview && !$this->lock->lock(self::LOCK, 0)) {
            return ['status' => 'already_running'];
        }
        try {
            $doneToday = $this->doneToday();
            $cap = max(0, (int)$this->setting('snapshot_daily_cap', '1500'));
            $batch = $limit ?? max(1, (int)$this->setting('snapshot_batch', '500'));
            $take = max(0, min($batch, $cap - $doneToday));
            $due = $this->due($take);
            $result = ['status' => $preview ? 'preview' : 'ran', 'done_today' => $doneToday, 'daily_cap' => $cap,
                'due_total' => $this->dueCount(), 'selected' => count($due), 'checked' => 0,
                'live' => 0, 'ended' => 0, 'not_found' => 0, 'errors' => 0];
            if ($preview) {
                return $result;
            }
            $headroom = max(0, (int)$this->setting('snapshot_headroom', '600'));
            foreach ($due as $listing) {
                if (!$this->headroomLeft($headroom)) {
                    $result['stopped'] = 'browse_headroom';
                    break;
                }
                try {
                    if ((int)$listing['variation_group'] === 1) {
                        $group = explode('|', (string)$listing['external_id'])[1];
                        $items = $this->browse->researchItemGroup($group);
                        $item = $items[0] ?? null;
                        $reading = $items === null ? null : self::groupReading($items, $this->summary);
                    } else {
                        $item = $this->browse->researchItem((string)$listing['external_id']);
                        $reading = $item === null ? null : self::reading($item, $this->summary);
                    }
                } catch (QuotaUnavailable $exception) {
                    $result['stopped'] = 'quota:' . $exception->bucket;
                    break;
                } catch (Throwable $exception) {
                    // Timeouts and HTTP errors count against this listing only. Only BrowseClient's own messages
                    // are kept: other exceptions can carry request details.
                    $result['errors']++;
                    $result['last_error'] = get_class($exception) === RuntimeException::class
                        || str_starts_with($exception->getMessage(), 'Connection timed out')
                        ? $exception->getMessage() : get_class($exception);
                    if ($result['errors'] >= self::MAX_ERRORS) {
                        $result['stopped'] = 'errors';
                        break;
                    }
                    continue;
                }
                $status = $this->save($listing, $item, $reading);
                $result['checked']++;
                $result[$status]++;
            }
            return $result;
        } finally {
            if (!$preview) {
                $this->lock->unlock(self::LOCK);
            }
        }
    }

    /** Stores one reading. Returns live, ended or not_found. */
    private function save(array $listing, ?array $item, ?array $reading): string
    {
        $db = $this->resource->getConnection();
        $now = gmdate('Y-m-d H:i:s');
        $today = gmdate('Y-m-d');
        $reading ??= ['status' => 'not_found'];
        $db->beginTransaction();
        try {
            $db->insertOnDuplicate($this->resource->getTableName(Store::SNAPSHOTS), [
                'listing_id' => (int)$listing['listing_id'],
                'snapshot_date' => $today,
                'checked_at' => $now,
            ] + $reading + [
                'availability_status' => null,
                'available_quantity' => null,
                'sold_quantity' => null,
                'remaining_quantity' => null,
                'price' => null,
            ], ['checked_at', 'status', 'availability_status', 'available_quantity', 'sold_quantity',
                'remaining_quantity', 'price']);

            $research = ['last_snapshot_date' => $today, 'last_snapshot_status' => $reading['status']];
            if ($item !== null) {
                // getItem is authoritative for seller, location and start; search evidence filled them first.
                $details = Store::details((string)($item['title'] ?? $listing['title']), [
                    'seller' => $item['seller']['username'] ?? null,
                    'country' => $item['itemLocation']['country'] ?? null,
                    'city' => $item['itemLocation']['city'] ?? null,
                    'started' => $item['itemCreationDate'] ?? null,
                ]);
                $research += array_filter($details, static fn ($value): bool => $value !== null);
            }
            $db->update($this->resource->getTableName(Store::LISTINGS), $research,
                ['listing_id = ?' => (int)$listing['listing_id']]);

            // Only listings a research source owns are updated here; other sources keep their own pipeline.
            if ((int)$listing['owned'] === 1 && (int)$listing['finalized'] !== 1
                && in_array($listing['status'], self::LIVE_STATUSES, true)
            ) {
                $update = match ($reading['status']) {
                    'live' => ['status' => 'live', 'last_seen_at' => $now]
                        + ($reading['price'] !== null
                            ? ['price_current' => $reading['price'], 'price_bin_current' => $reading['price']] : []),
                    'ended' => ['status' => 'ended'],
                    default => ['status' => 'unknown'],
                };
                $db->update($this->resource->getTableName(Listing::TABLE), $update, ['id = ?' => (int)$listing['listing_id']]);
            }
            $db->commit();
        } catch (Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }
        return $reading['status'];
    }

    /** The snapshot columns for a Browse getItem response. */
    public static function reading(array $item, ListingSummary $summary): array
    {
        $availabilities = $item['estimatedAvailabilities'] ?? [];
        if (!is_array($availabilities)) {
            $availabilities = [];
        } elseif (!array_is_list($availabilities)) {
            $availabilities = [$availabilities];
        }
        $sum = static function (string $field) use ($availabilities): ?int {
            $total = null;
            foreach ($availabilities as $availability) {
                if (is_array($availability) && is_numeric($availability[$field] ?? null)) {
                    $total = ($total ?? 0) + (int)$availability[$field];
                }
            }
            return $total;
        };
        $first = is_array($availabilities[0] ?? null) ? $availabilities[0] : [];
        $end = $summary->endTime($item);
        $ended = $summary->availability($item) === false || ($end !== null && $end->getTimestamp() <= time());
        return [
            'status' => $ended ? 'ended' : 'live',
            'availability_status' => is_string($first['estimatedAvailabilityStatus'] ?? null)
                ? mb_substr($first['estimatedAvailabilityStatus'], 0, 32) : null,
            'available_quantity' => $sum('estimatedAvailableQuantity'),
            'sold_quantity' => $sum('estimatedSoldQuantity'),
            'remaining_quantity' => $sum('estimatedRemainingQuantity'),
            'price' => $summary->price($item['price'] ?? [], true),
        ];
    }

    /**
     * One reading for a multi-variation listing: quantities summed over its variations, the lowest price,
     * and live while any variation can still be bought.
     */
    public static function groupReading(array $items, ListingSummary $summary): array
    {
        $readings = array_map(static fn (array $item): array => self::reading($item, $summary), $items);
        $sum = static function (string $field) use ($readings): ?int {
            $values = array_filter(array_column($readings, $field), static fn ($value): bool => $value !== null);
            return $values === [] ? null : (int)array_sum($values);
        };
        $live = array_values(array_filter($readings, static fn (array $reading): bool => $reading['status'] === 'live'));
        $prices = array_filter(array_column($live ?: $readings, 'price'), static fn ($price): bool => $price !== null);
        usort($prices, static fn (string $a, string $b): int => bccomp($a, $b, 2));
        return [
            'status' => $live === [] ? 'ended' : 'live',
            'availability_status' => ($live[0] ?? $readings[0])['availability_status'] ?? null,
            'available_quantity' => $sum('available_quantity'),
            'sold_quantity' => $sum('sold_quantity'),
            'remaining_quantity' => $sum('remaining_quantity'),
            'price' => $prices[0] ?? null,
        ];
    }

    private function due(int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }
        return $this->resource->getConnection()->fetchAll(
            $this->dueSelect()
                ->columns([
                    'listing_id' => 'r.listing_id',
                    'external_id' => 'a.external_id',
                    'title' => 'a.title',
                    'status' => 'a.status',
                    'finalized' => new Expression('COALESCE(a.finalized, 0)'),
                    'owned' => new Expression('NOT (' . Source::notResearch($this->resource) . ')'),
                    'variation_group' => new Expression("COALESCE(JSON_EXTRACT(a.raw_attrs, '$."
                        . ListingSummary::VARIATION_GROUP . "') = TRUE, 0)"),
                ])
                ->order([new Expression('r.last_snapshot_date IS NOT NULL'), 'r.last_snapshot_date ASC', 'r.listing_id ASC'])
                ->limit($limit)
        );
    }

    private function dueCount(): int
    {
        return (int)$this->resource->getConnection()->fetchOne(
            $this->dueSelect()->columns([new Expression('COUNT(*)')])
        );
    }

    private function dueSelect(): \Magento\Framework\DB\Select
    {
        $db = $this->resource->getConnection();
        return $db->select()
            ->from(['r' => $this->resource->getTableName(Store::LISTINGS)], [])
            ->join(['a' => $this->resource->getTableName(Listing::TABLE)], 'a.id = r.listing_id', [])
            // The research source that found the listing must be switched on.
            ->join(['rs' => $this->resource->getTableName(Source::TABLE)],
                'rs.domain = r.research_source AND COALESCE(rs.enabled, 0) = 1', [])
            ->where('rs.domain IN (?)', SourceSearches::research() ?: [''])
            ->where('r.last_snapshot_date IS NULL OR r.last_snapshot_date < UTC_DATE()')
            ->where("COALESCE(r.last_snapshot_status, 'live') = 'live'")
            ->where('r.last_found_at >= UTC_TIMESTAMP() - INTERVAL ' . self::TRACK_DAYS . ' DAY')
            ->where("a.external_id REGEXP '^v[12][|][0-9]{1,20}[|][0-9]{1,20}$'");
    }

    private function doneToday(): int
    {
        $db = $this->resource->getConnection();
        return (int)$db->fetchOne($db->select()
            ->from($this->resource->getTableName(Store::SNAPSHOTS), new Expression('COUNT(*)'))
            ->where('snapshot_date = UTC_DATE()'));
    }

    private function headroomLeft(int $headroom): bool
    {
        $quota = $this->usage->quota(Usage::BROWSE);
        $left = $quota['refresh_remaining'] ?? null;
        return $left === null ? ($quota['remaining'] ?? 0) >= 2 * $headroom : $left >= $headroom;
    }

    private function apiEnabled(): bool
    {
        return $this->config->isSetFlag('ghostfrog_ebay/general/enabled')
            && $this->config->isSetFlag('ghostfrog_ebay/ebay_api/gf_allow_ebay_api');
    }

    private function setting(string $path, string $default): string
    {
        $value = $this->config->getValue(self::CONFIG . $path);
        return $value === null || $value === '' ? $default : (string)$value;
    }
}
