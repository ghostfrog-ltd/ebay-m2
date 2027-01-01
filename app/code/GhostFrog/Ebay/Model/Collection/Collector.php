<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Collection;

use DateTimeImmutable;
use DateTimeZone;
use GhostFrog\Ebay\Model\Api\QuotaUnavailable;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

final class Collector
{
    private const CONFIG = 'ghostfrog_ebay/';

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly MysqlListings $listings,
        private readonly BrowseClient $browse,
        private readonly ListingSummary $summary,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * CLI previews return a reason per source. Successful collection returns the
     * count of listings committed per source and marks failures separately.
     * With $force, a source still waiting for its interval runs now; off-hours sources stay skipped.
     */
    public function run(?string $domain = null, bool $preview = false, bool $force = false): array
    {
        if ($domain !== null && !isset(SourceSearches::DEFINITIONS[$domain])) {
            throw new RuntimeException('Unknown eBay source domain.');
        }
        if (!$preview && !$this->isEnabled()) {
            return ['collector' => ['status' => 'disabled']];
        }
        if (!$preview && !$this->listings->tryLock()) {
            return ['collector' => ['status' => 'already_running']];
        }

        try {
            $results = [];
            $sources = $this->listings->enabledSources();
            foreach ($sources as $source) {
                $key = $source['domain'];
                if (!isset(SourceSearches::DEFINITIONS[$key]) || ($domain !== null && $key !== $domain)
                    || isset($results[$key])
                ) {
                    continue;
                }

                $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
                $results[$key] = $this->schedule($source, $now);
                if ($force && $results[$key]['status'] === 'waiting') {
                    $results[$key]['status'] = 'due';
                }
                if ($preview || $results[$key]['status'] !== 'due') {
                    continue;
                }
                try {
                    $results[$key] = ['status' => 'collected'] + $this->collect($source, $now);
                } catch (QuotaUnavailable $exception) {
                    $results[$key] = [
                        'status' => 'deferred_api_quota',
                        'bucket' => $exception->bucket,
                        'retry_at' => gmdate(DATE_ATOM, $exception->retryAt),
                    ];
                    break;
                } catch (Throwable $exception) {
                    // Exceptions from HTTP clients or the database can contain credentials or listing data.
                    $message = get_class($exception) === RuntimeException::class
                        ? $exception->getMessage() : get_class($exception);
                    $this->logger->error('GhostFrog collection failed for {source}. {reason}', [
                        'source' => $key,
                        'reason' => $message,
                    ]);
                    $results[$key] = ['status' => 'failed', 'reason' => $message];
                }
            }

            if ($domain !== null && $results === []) {
                return [$domain => ['status' => 'missing_or_disabled']];
            }
            return $results;
        } finally {
            if (!$preview) {
                $this->listings->unlock();
            }
        }
    }

    private function isEnabled(): bool
    {
        return $this->config->isSetFlag(self::CONFIG . 'general/enabled')
            && $this->config->isSetFlag(self::CONFIG . 'heartbeat/gf_heartbeat_enable_scrape')
            && $this->config->isSetFlag(self::CONFIG . 'ebay_api/gf_allow_ebay_api');
    }

    private function schedule(array $source, DateTimeImmutable $now): array
    {
        $tz = $this->setting('scraping/gf_scrape_tz', 'Europe/London');
        $start = (int)$this->setting('scraping/gf_scrape_start_hour', '7');
        $end = (int)$this->setting('scraping/gf_scrape_end_hour', '23');
        if ($start < 0 || $start > 23 || $end < 0 || $end > 24) {
            throw new RuntimeException('Invalid GhostFrog scrape window.');
        }
        try {
            $local = $now->setTimezone(new DateTimeZone($tz));
        } catch (\Exception) {
            throw new RuntimeException('Invalid GhostFrog scrape time zone.');
        }
        $hour = (int)$local->format('G');
        $allowed = $start < $end ? $start <= $hour && $hour < $end : $hour >= $start || $hour < $end;
        $last = $source['last_scraped_at'] === null
            ? null : new DateTimeImmutable($source['last_scraped_at'], new DateTimeZone('UTC'));
        $interval = max(0, (int)$source['scrape_interval_seconds']);
        $next = $last?->modify("+$interval seconds");
        $auctionsDue = $this->auctionsDueAt($source);
        $status = match (true) {
            !$allowed => 'off_hours',
            $next !== null && $next > $now => 'waiting',
            default => 'due',
        };

        return [
            'status' => $status,
            'interval_seconds' => $interval,
            'last_scraped_at' => $last?->format(DATE_ATOM),
            'interval_due_at' => $next?->format(DATE_ATOM),
            'auctions_due_at' => $auctionsDue?->format(DATE_ATOM),
        ];
    }

    /** Seconds between auction searches. Auctions only feed sold prices and Shadow, so they run less often. */
    private function auctionInterval(): int
    {
        return 60 * min(1440, max(15, (int)$this->setting('scraping/gf_auction_interval_minutes', '240')));
    }

    /** When the auction searches are next due, or null when they have never run. */
    private function auctionsDueAt(array $source): ?DateTimeImmutable
    {
        $last = $source['last_auction_scraped_at'] ?? null;
        return $last === null ? null
            : (new DateTimeImmutable($last, new DateTimeZone('UTC')))->modify('+' . $this->auctionInterval() . ' seconds');
    }

    private function collect(array $source, DateTimeImmutable $now): array
    {
        $definition = SourceSearches::DEFINITIONS[$source['domain']];
        $sellerMode = isset($definition['seller']);
        $rows = [];
        $unavailable = [];
        $lastRun = $source['last_scraped_at'] === null
            ? null : new DateTimeImmutable($source['last_scraped_at'], new DateTimeZone('UTC'));
        $excludedLeaves = array_map('strval', $definition['exclude_leaf_categories'] ?? []);
        $keepVariations = !empty($definition['keep_variations']);
        $excludedTitles = $definition['exclude_titles'] ?? null;
        // Buy It Now runs at the source's interval; auctions only when their own interval has passed.
        $auctionsDue = $this->auctionsDueAt($source);
        $auctionsDue = $auctionsDue === null || $auctionsDue <= $now;
        $saleTypes = $definition['sale_types'] ?? ['bin', 'auction'];
        $auctionsSearched = $auctionsDue && in_array('auction', $saleTypes, true);
        if (!$auctionsDue) {
            $definition['sale_types'] = array_values(array_diff($saleTypes, ['auction']));
        }
        $auctionLastRun = ($source['last_auction_scraped_at'] ?? null) === null
            ? null : new DateTimeImmutable($source['last_auction_scraped_at'], new DateTimeZone('UTC'));
        $search = $this->browse->search(
            $definition,
            $now,
            $lastRun,
            (int)$source['scrape_interval_seconds'],
            $auctionLastRun,
            $this->auctionInterval()
        );
        foreach ($search as [$saleType, $item]) {
            $id = $this->summary->externalId($item, $sellerMode);
            $group = $keepVariations ? $this->summary->variationGroup($item) : null;
            if ($group !== null) {
                // Searches return one variation of the listing; every variation is the same listing here.
                $id = "v1|$group|0";
            }
            if ($id === '') {
                continue;
            }
            $leaf = $item['leafCategoryIds'][0] ?? null;
            if ($excludedLeaves !== [] && is_scalar($leaf) && in_array((string)$leaf, $excludedLeaves, true)) {
                continue;
            }
            if ($excludedTitles !== null && preg_match($excludedTitles, (string)($item['title'] ?? ''))) {
                continue;
            }
            // One sold-out variation says nothing about the others; the snapshot reads the whole listing.
            if ($group === null && $this->summary->unavailable($item, $now)) {
                $unavailable[$id] = true;
                continue;
            }
            $row = $this->summary->normalize($item, $saleType, $now, $keepVariations);
            if ($row !== null) {
                $rows[$id] = $row;
            }
        }

        // Overlapping searches may return both an unavailable and a live observation.
        $unavailable = array_keys(array_diff_key($unavailable, $rows));
        $staleMinutes = max(1, (int)$this->setting('listings/gf_listing_stale_minutes', '180'));
        $saved = $this->listings->save(
            $source,
            $rows,
            $unavailable,
            $now,
            $now->modify("-$staleMinutes minutes"),
            $auctionsSearched
        );
        return ['listings' => $saved] + $this->searchReport($source['domain'], $search->getReturn() ?? []);
    }

    /**
     * Logs each category search's pages and stop reason. A capped search still had
     * unseen listings, and a high repeat share means its pages mostly re-read old ones.
     */
    private function searchReport(string $domain, array $stats): array
    {
        if ($stats === []) {
            return [];
        }
        $calls = 0;
        $items = 0;
        $repeats = 0;
        $capped = [];
        foreach ($stats as $row) {
            $calls += $row['pages'];
            $items += $row['items'];
            $repeats += $row['repeats'];
            if (in_array($row['stop'], [SearchPaging::CAPPED, SearchPaging::QUOTA], true)) {
                $capped[] = sprintf('%s %s "%s" (%s)', $row['sale_type'], $row['category'], $row['query'], $row['stop']);
            }
            $this->logger->info('GhostFrog search {source} {sale_type} {category} "{query}": '
                . '{pages} pages, {items} listings, {repeats} repeats, stopped {stop}.', ['source' => $domain] + $row);
        }
        return [
            'searches' => count($stats),
            'search_calls' => $calls,
            'results' => $items,
            'bin_repeats' => $repeats,
            'incomplete' => $capped,
        ];
    }

    private function setting(string $path, string $default): string
    {
        $value = $this->config->getValue(self::CONFIG . $path);
        return $value === null || $value === '' ? $default : (string)$value;
    }
}
