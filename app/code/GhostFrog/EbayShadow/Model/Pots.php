<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model;

use GhostFrog\EbayShadow\Model\Config\Source\PotStatus;
use GhostFrog\EbayShadow\Model\ResourceModel\Pot as PotResource;
use GhostFrog\EbayShadow\Model\ResourceModel\Shadow as ShadowResource;
use Magento\Framework\App\ResourceConnection;

/** Reads and creates pots. A pot is only money: it trades when a Shadow uses it. */
class Pots
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Cash $cash
    ) {
    }

    /** @return list<array> Every pot, with the Shadow that uses it (shadow_id and shadow_name, null when none). */
    public function all(): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from(['p' => $this->resource->getTableName(PotResource::TABLE)])
            ->joinLeft(['s' => $this->resource->getTableName(ShadowResource::TABLE)], 's.pot_id = p.pot_id',
                ['shadow_id', 'shadow_name' => 'name'])
            ->order('p.pot_id ASC'));
    }

    /** A pot from all() in words: the Shadow trading it, then the pot. */
    public static function label(array $pot): string
    {
        return isset($pot['shadow_name']) ? sprintf('%s (%s)', $pot['shadow_name'], $pot['name'])
            : sprintf('%s (no Shadow)', $pot['name']);
    }

    public function get(int $potId): ?array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()->from($this->resource->getTableName(PotResource::TABLE))
            ->where('pot_id = ?', $potId));
        return $row ?: null;
    }

    public function create(string $name, float $capital, string $startDate): int
    {
        $db = $this->resource->getConnection();
        $db->insert($this->resource->getTableName(PotResource::TABLE), [
            'name' => $name,
            'starting_capital' => round($capital, 2),
            'start_date' => $startDate,
            'status' => PotStatus::RUNNING,
        ]);
        $id = (int)$db->lastInsertId();
        $this->cash->ensureCapital($id, $capital, $startDate);
        return $id;
    }
}
