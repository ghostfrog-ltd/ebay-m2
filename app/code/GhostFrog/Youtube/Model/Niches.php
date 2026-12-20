<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model;

use Magento\Framework\App\ResourceConnection;

/** The broad areas watched for popular videos, each with its searches. The pages call them areas. */
class Niches
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** @return array<int, array{niche_id: int, name: string, category: ?int, queries: string[], brief: string, active: bool}> */
    public function all(bool $activeOnly = false): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->resource->getTableName(Tables::NICHE))->order('niche_id ASC');
        if ($activeOnly) {
            $select->where('active = 1');
        }
        $niches = [];
        foreach ($db->fetchAll($select) as $row) {
            $niches[(int)$row['niche_id']] = [
                'niche_id' => (int)$row['niche_id'], 'name' => (string)$row['name'],
                'category' => $row['category_id'] === null ? null : (int)$row['category_id'],
                'queries' => array_values(array_filter(json_decode((string)$row['seed_queries'], true) ?: [], 'is_string')),
                'brief' => (string)$row['brief'], 'active' => (bool)$row['active'],
            ];
        }
        return $niches;
    }

    public function get(int $id): ?array
    {
        return $this->all()[$id] ?? null;
    }
}
