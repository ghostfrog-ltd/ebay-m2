<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model;

use Magento\Framework\App\ResourceConnection;

/** The areas videos and channels are grouped by: YouTube's own video categories. */
class Niches
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** @return array<int, array{niche_id: int, name: string, category: ?int, brief: string, active: bool}> */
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
