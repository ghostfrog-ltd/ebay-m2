<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Review;

use Magento\Framework\App\ResourceConnection;

/** What Claude's checks cost in US dollars, worked out from the tokens and web searches of each question. */
class Spend
{
    /** USD per million input, output and cache-read tokens. A model not here is counted at the dearest. */
    private const PRICES = [
        'claude-opus-5-5' => [4.0, 20.0, 0.2], 'claude-opus-5' => [5.0, 25.0, 0.5], 'claude-opus-4-8' => [5.0, 25.0, 0.5],
        'claude-sonnet-5-5' => [2.0, 10.0, 0.1], 'claude-sonnet-5' => [2.0, 10.0, 0.2],
        'claude-haiku-5-5' => [0.1, 0.5, 0.01], 'claude-fable-5-2' => [8.0, 40.0, 0.2],
    ];
    private const UNKNOWN = [10.0, 50.0, 1.0];
    /** ClaudeClient caches for an hour, which costs this much times the input price to write. */
    private const CACHE_WRITE = 2.0;
    private const SEARCH = 0.01;

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * Pure, for tests.
     *
     * @param int $input All input tokens, of which $read came from the prompt cache and $written went into it.
     */
    public static function cost(string $model, int $input, int $output, int $read, int $written, int $searches): float
    {
        [$in, $out, $cached] = self::PRICES[$model] ?? self::UNKNOWN;
        return (($input - $read - $written) * $in + $read * $cached + $written * $in * self::CACHE_WRITE
            + $output * $out) / 1e6 + $searches * self::SEARCH;
    }

    /**
     * What it cost to check these listings, whoever asked: an answer is shared, so each question counts once.
     *
     * @param int[] $listingIds
     * @return array{listings: int, usd: float} How many of them Claude was paid to check, and for how much.
     */
    public function forListings(array $listingIds): array
    {
        if ($listingIds === []) {
            return ['listings' => 0, 'usd' => 0.0];
        }
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll($db->select()->from($this->resource->getTableName(Reviewer::TABLE), ['listing_id', 'model',
            'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens', 'web_searches'])
            ->where('listing_id IN (?)', $listingIds)->where('reused_from IS NULL')->where('input_tokens IS NOT NULL'));
        $usd = 0.0;
        foreach ($rows as $row) {
            $usd += self::cost((string)$row['model'], (int)$row['input_tokens'], (int)$row['output_tokens'],
                (int)$row['cache_read_tokens'], (int)$row['cache_write_tokens'], (int)$row['web_searches']);
        }
        return ['listings' => count(array_unique(array_column($rows, 'listing_id'))), 'usd' => round($usd, 4)];
    }
}
