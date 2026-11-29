<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Research;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;

/**
 * Research listing rows (ghostfrog_ebay_research_listings) and their daily snapshots
 * (ghostfrog_ebay_listing_snapshots).
 */
final class Store
{
    public const LISTINGS = 'ghostfrog_ebay_research_listings';
    public const SNAPSHOTS = 'ghostfrog_ebay_listing_snapshots';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * Records the listings a research search returned, inside the collection transaction. $rows are
     * normalised summaries keyed by external ID; the seller, location and start date come from their
     * search evidence. A listing the search sees again keeps its first_found_at and snapshot state.
     */
    public function record(AdapterInterface $db, string $domain, array $rows, string $seen): void
    {
        $ids = $db->fetchPairs($db->select()
            ->from($this->resource->getTableName('ghostfrog_ebay_auction_listings'), ['external_id', 'id'])
            ->where('external_id IN (?)', array_map('strval', array_keys($rows))));
        $records = [];
        foreach ($rows as $externalId => $row) {
            $listingId = $ids[(string)$externalId] ?? null;
            if ($listingId === null) {
                continue;
            }
            $attrs = json_decode((string)($row['raw_attrs'] ?? ''), true) ?: [];
            $records[] = [
                'listing_id' => (int)$listingId,
                'research_source' => $domain,
                'first_found_at' => $seen,
                'last_found_at' => $seen,
            ] + self::details((string)($row['title'] ?? ''), [
                'seller' => $attrs['Browse seller username'] ?? null,
                'country' => $attrs['Browse itemLocation country'] ?? null,
                'city' => $attrs['Browse itemLocation city'] ?? null,
                'started' => $attrs['Browse itemCreationDate'] ?? null,
            ]);
        }
        foreach (array_chunk($records, 500) as $chunk) {
            $db->insertOnDuplicate($this->resource->getTableName(self::LISTINGS), $chunk, [
                'last_found_at', 'seller', 'ships_from_country', 'ships_from_city', 'listing_started_at',
                'chassis', 'part_type',
            ]);
        }
    }

    /** Research columns read from a title and the seller, location and start date eBay reported. */
    public static function details(string $title, array $evidence): array
    {
        $country = strtoupper(trim((string)($evidence['country'] ?? '')));
        return [
            'seller' => self::text($evidence['seller'] ?? null),
            'ships_from_country' => preg_match('/\A[A-Z]{2}\z/', $country) ? $country : null,
            'ships_from_city' => self::text($evidence['city'] ?? null),
            'listing_started_at' => self::utc($evidence['started'] ?? null),
            'chassis' => RcPrintParser::chassis($title),
            'part_type' => RcPrintParser::partType($title),
        ];
    }

    private static function text(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string)$value) : '';
        return $value === '' ? null : mb_substr($value, 0, 255);
    }

    private static function utc(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        try {
            return (new DateTimeImmutable($value, new DateTimeZone('UTC')))
                ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (Exception) {
            return null;
        }
    }
}
