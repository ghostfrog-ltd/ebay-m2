<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\HotPicks;

use Magento\Framework\App\ResourceConnection;

/** Remembers which hot picks were emailed, and at what price, so each digest only carries what is new. */
final class Sent
{
    public const TABLE = 'ghostfrog_ebay_hot_pick_sent';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** @return array<int, array{price: ?float, last_sent_at: string}> keyed by listing ID */
    public function forListings(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll($db->select()
            ->from($this->table(), ['listing_id', 'price', 'last_sent_at'])
            ->where('listing_id IN (?)', $ids));
        $sent = [];
        foreach ($rows as $row) {
            $sent[(int)$row['listing_id']] = [
                'price' => $row['price'] === null ? null : (float)$row['price'],
                'last_sent_at' => (string)$row['last_sent_at'],
            ];
        }
        return $sent;
    }

    public function record(array $picks): void
    {
        if ($picks === []) {
            return;
        }
        $now = gmdate('Y-m-d H:i:s');
        $rows = array_map(static fn (array $pick): array => [
            'listing_id' => $pick['listing_id'],
            'list_code' => $pick['list'],
            'price' => $pick['price'],
            'profit' => $pick['profit'],
            'first_sent_at' => $now,
            'last_sent_at' => $now,
        ], $picks);
        $this->resource->getConnection()->insertOnDuplicate(
            $this->table(),
            $rows,
            ['list_code', 'price', 'profit', 'last_sent_at']
        );
    }

    public function lastSentAt(): ?string
    {
        $db = $this->resource->getConnection();
        $value = $db->fetchOne($db->select()->from($this->table(), ['MAX(last_sent_at)']));
        return $value ?: null;
    }

    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
