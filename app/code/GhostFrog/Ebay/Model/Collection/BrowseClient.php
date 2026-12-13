<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Collection;

use DateTimeImmutable;
use GhostFrog\Ebay\Model\Api\ApplicationToken;
use GhostFrog\Ebay\Model\Api\DailyQuota;
use GhostFrog\Ebay\Model\Api\Usage;
use Magento\Framework\HTTP\Client\CurlFactory;
use RuntimeException;

final class BrowseClient
{
    private const API = 'https://api.ebay.com';
    private const BROWSE = '/buy/browse/v1/';
    private const PAGE_SIZE = 50;
    // Extra search pages stop when the Browse balance above the discovery reserve falls
    // below this, so they cannot use up item refreshes or later runs' first pages.
    private const FOLLOW_UP_HEADROOM = 500;

    public function __construct(
        private readonly CurlFactory $curlFactory,
        private readonly ApplicationToken $token,
        private readonly DailyQuota $quota,
        private readonly Usage $usage
    ) {
    }

    /**
     * Yield summaries with their requested sale type. Collection commits after the
     * entire source succeeds, so a failed query cannot count as a completed run.
     *
     * Category searches page until they reach what the previous run covered (see
     * SearchPaging). The generator returns one stats row per category search.
     *
     * Auction searches can run on their own schedule: pass the last run that included them and their interval.
     */
    public function search(
        array $definition,
        DateTimeImmutable $now,
        ?DateTimeImmutable $lastRun = null,
        int $intervalSeconds = 3600,
        ?DateTimeImmutable $auctionLastRun = null,
        ?int $auctionIntervalSeconds = null
    ): iterable {
        $stats = [];
        $maxPages = max(1, (int)($definition['max_pages'] ?? SearchPaging::DEFAULT_MAX_PAGES));
        $pageSize = min(200, max(1, (int)($definition['page_size'] ?? self::PAGE_SIZE)));
        // A full sweep reads every result each run instead of stopping at what the previous run covered.
        $fullSweep = !empty($definition['full_sweep']);
        $saleTypes = $definition['sale_types'] ?? ['bin', 'auction'];
        foreach ($saleTypes as $saleType) {
            $ownSchedule = $saleType === 'auction' && $auctionIntervalSeconds !== null;
            $runLast = $ownSchedule ? $auctionLastRun : $lastRun;
            $runInterval = $ownSchedule ? $auctionIntervalSeconds : $intervalSeconds;
            $params = [
                'limit' => $pageSize,
                'sort' => $saleType === 'bin' ? 'newlyListed' : 'endingSoon',
            ];
            $option = $saleType === 'bin' ? 'FIXED_PRICE' : 'AUCTION';
            $buyingFilter = 'buyingOptions:{' . $option . '}';
            if (isset($definition['seller'])) {
                yield from $this->sellerSearch($definition, $now, $saleType, $params, $buyingFilter);
                continue;
            }

            $extra = $definition['filters'][$saleType] ?? '';
            $categoryFilter = $extra === '' ? $buyingFilter : $buyingFilter . ',' . $extra;
            $boundary = SearchPaging::boundary($saleType, $now, $runLast, $runInterval);
            foreach ($definition['categories'] as $category) {
                $queries = $definition['category_queries'][$category] ?? $definition['queries'];
                foreach ($queries as $query) {
                    $row = [
                        'sale_type' => $saleType,
                        'category' => $category,
                        'query' => $query,
                        'pages' => 0,
                        'items' => 0,
                        'repeats' => 0,
                        'stop' => null,
                    ];
                    while ($row['stop'] === null) {
                        if ($row['pages'] > 0 && !$this->followUpAllowed()) {
                            $row['stop'] = SearchPaging::QUOTA;
                            break;
                        }
                        // An empty query searches the whole category: eBay matches a seed such as "a" as a word.
                        $payload = $this->get($params + array_filter([
                            'q' => $query,
                            'category_ids' => $category,
                            'filter' => $categoryFilter,
                            'offset' => $pageSize * $row['pages'],
                        ], static fn ($value): bool => $value !== ''), Usage::CATEGORY_SEARCH);
                        $items = $this->summaries($payload);
                        $row['pages']++;
                        $row['items'] += count($items);
                        $row['repeats'] += SearchPaging::repeats($saleType, $items, $runLast);
                        foreach ($items as $item) {
                            yield [$saleType, $item];
                        }
                        $row['stop'] = $fullSweep
                            ? SearchPaging::sweepStopReason($items, !empty($payload['next']), $row['pages'], $maxPages)
                            : SearchPaging::stopReason(
                                $saleType,
                                $items,
                                $boundary,
                                !empty($payload['next']),
                                $row['pages'],
                                $maxPages
                            );
                    }
                    $stats[] = $row;
                }
            }
        }
        return $stats;
    }

    private function followUpAllowed(): bool
    {
        $quota = $this->usage->quota(Usage::BROWSE);
        $headroom = $quota['refresh_remaining'] ?? null;
        return $headroom === null
            ? ($quota['remaining'] ?? 0) >= 2 * self::FOLLOW_UP_HEADROOM
            : $headroom >= self::FOLLOW_UP_HEADROOM;
    }

    private function sellerSearch(
        array $definition,
        DateTimeImmutable $now,
        string $saleType,
        array $params,
        string $buyingFilter
    ): iterable {
        $seller = $definition['seller'];
        foreach ([60, 14, 7] as $days) {
            $end = $now->modify("+$days days");
            $datePattern = 'Y-m-d\\TH:i:s\\Z';
            $filter = implode(',', [
                'sellers:{' . $seller . '}',
                'itemEndDate:[' . $now->format($datePattern) . '..' . $end->format($datePattern) . ']',
                'itemLocationCountry:GB',
                $buyingFilter,
            ]);
            $seen = [];
            for ($page = 0; $page < $definition['page_limit']; $page++) {
                $payload = $this->get($params + [
                    'q' => $definition['queries'][0],
                    'filter' => $filter,
                    'offset' => self::PAGE_SIZE * $page,
                ], Usage::SELLER_SEARCH, $page === 0);
                if ($payload === null) {
                    continue 2;
                }

                $before = count($seen);
                foreach ($this->summaries($payload) as $item) {
                    $id = $item['itemId'] ?? '';
                    if ($id === '' || isset($seen[$id])) {
                        continue;
                    }
                    $seen[$id] = true;
                    if (strcasecmp(trim((string)($item['seller']['username'] ?? '')), $seller) === 0) {
                        yield [$saleType, $item];
                    }
                    if (count($seen) >= $definition['listing_limit']) {
                        return;
                    }
                }
                if (count($seen) === $before || empty($payload['next'])) {
                    break;
                }
            }
            if ($seen !== []) {
                return;
            }
            $acceptedWindow = true;
        }

        if (!isset($acceptedWindow)) {
            throw new RuntimeException('eBay rejected all seller search windows.');
        }
    }

    public function getItem(
        string $externalId,
        ?int $candidateBudget = null,
        int $refreshHeadroom = 0,
        ?callable $onReservation = null
    ): ?array {
        $service = $candidateBudget === null ? Usage::ITEM_REFRESH : Usage::CANDIDATE_REFRESH;
        if (preg_match('/\A[0-9]{1,20}\z/', $externalId)) {
            return $this->get(
                ['legacy_item_id' => $externalId],
                $service,
                path: 'item/get_item_by_legacy_id',
                candidateBudget: $candidateBudget,
                refreshHeadroom: $refreshHeadroom,
                onReservation: $onReservation
            );
        }
        if (!preg_match('/\Av[12]\|[0-9]{1,20}\|[0-9]{1,20}\z/', $externalId)) {
            throw new RuntimeException('Unsupported eBay item identity.');
        }
        return $this->get(
            [], $service, path: 'item/' . rawurlencode($externalId), candidateBudget: $candidateBudget,
            refreshHeadroom: $refreshHeadroom, onReservation: $onReservation
        );
    }

    /** Browse getItem for the daily research snapshot, logged and budgeted as its own service. */
    public function researchItem(string $externalId): ?array
    {
        if (!preg_match('/\Av[12]\|[0-9]{1,20}\|[0-9]{1,20}\z/', $externalId)) {
            throw new RuntimeException('Unsupported eBay item identity.');
        }
        return $this->get([], Usage::RESEARCH_SNAPSHOT, path: 'item/' . rawurlencode($externalId));
    }

    /** Every variation of a multi-variation listing, for the daily research snapshot. Null when eBay has none. */
    public function researchItemGroup(string $groupId): ?array
    {
        if (!preg_match('/\A[0-9]{1,20}\z/', $groupId)) {
            throw new RuntimeException('Unsupported eBay item group.');
        }
        $payload = $this->get(['item_group_id' => $groupId], Usage::RESEARCH_SNAPSHOT,
            path: 'item/get_items_by_item_group');
        $items = $payload['items'] ?? null;
        return is_array($items) && $items !== [] ? array_values(array_filter($items, 'is_array')) : null;
    }

    private function get(
        array $params,
        string $service,
        bool $allowNarrowerWindow = false,
        string $path = 'item_summary/search',
        ?int $candidateBudget = null,
        int $refreshHeadroom = 0,
        ?callable $onReservation = null
    ): ?array
    {
        $itemRefresh = in_array($service, [Usage::ITEM_REFRESH, Usage::CANDIDATE_REFRESH, Usage::RESEARCH_SNAPSHOT], true);
        $this->quota->refreshIfDue(Usage::BROWSE, $itemRefresh);
        if ($candidateBudget === null) {
            $this->usage->requireAvailable(Usage::BROWSE, $itemRefresh);
        } else {
            $this->usage->requireCandidateAvailable($candidateBudget, $refreshHeadroom);
        }
        $token = $this->token->get();
        $client = $this->curlFactory->create();
        $client->setTimeout(10);
        $client->setHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
            'X-EBAY-C-MARKETPLACE-ID' => 'EBAY_GB',
        ]);
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $url = self::API . self::BROWSE . $path . ($query === '' ? '' : '?' . $query);
        $this->usage->send($service, static fn () => $client->get($url), $candidateBudget ?? 0, $refreshHeadroom, $onReservation);
        $status = (int)$client->getStatus();
        if ($status === 429) {
            throw $this->usage->recordThrottle(Usage::BROWSE, $client->getHeaders());
        }
        if ($status === 404 && $itemRefresh) {
            return null;
        }
        if ($allowNarrowerWindow && $status === 400 && preg_match('/too (?:large|many)/i', $client->getBody())) {
            return null;
        }
        if ($status !== 200) {
            throw new RuntimeException(sprintf('eBay Browse returned HTTP %d.', $status), $status);
        }

        return $this->decode($client->getBody());
    }

    private function decode(string $body): array
    {
        $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($payload)) {
            throw new RuntimeException('eBay returned an invalid response.');
        }
        return $payload;
    }

    private function summaries(array $payload): array
    {
        $items = $payload['itemSummaries'] ?? $payload['item_summary'] ?? null;
        if ($items === null && ($payload['total'] ?? null) === 0) {
            return [];
        }
        if (!is_array($items) || !array_is_list($items)) {
            throw new RuntimeException('eBay response is missing its listing summaries.');
        }
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new RuntimeException('eBay returned an invalid listing summary.');
            }
        }
        return $items;
    }
}
