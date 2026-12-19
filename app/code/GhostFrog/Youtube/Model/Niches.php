<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model;

use InvalidArgumentException;
use Magento\Framework\App\ResourceConnection;

/** The niches being compared, each with the searches used to find its channels. */
class Niches
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** @return array<int, array{niche_id: int, name: string, queries: string[], brief: string, active: bool}> */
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

    /** @param string[] $queries */
    public function save(?int $id, string $name, array $queries, string $brief, bool $active): int
    {
        $name = mb_substr(trim($name), 0, 128);
        if ($name === '') {
            throw new InvalidArgumentException('Give the niche a name.');
        }
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(Tables::NICHE);
        $taken = $db->fetchOne($db->select()->from($table, ['niche_id'])->where('name = ?', $name)
            ->where('niche_id <> ?', (int)$id));
        if ($taken !== false) {
            throw new InvalidArgumentException('Another niche already has that name.');
        }
        $queries = array_values(array_unique(array_filter(array_map('trim', $queries), static fn($q) => $q !== '')));
        $row = ['name' => $name, 'seed_queries' => json_encode($queries, JSON_UNESCAPED_UNICODE),
            'brief' => trim($brief), 'active' => (int)$active];
        if ($id) {
            $db->update($table, $row, ['niche_id = ?' => $id]);
            return $id;
        }
        $db->insert($table, $row);
        return (int)$db->lastInsertId($table);
    }
}
