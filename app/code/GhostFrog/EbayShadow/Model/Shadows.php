<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model;

use GhostFrog\EbayShadow\Model\Config\Settings;
use GhostFrog\EbayShadow\Model\Config\Source\PotStatus;
use GhostFrog\EbayShadow\Model\ResourceModel\Pot as PotResource;
use GhostFrog\EbayShadow\Model\ResourceModel\Shadow as ShadowResource;
use Magento\Framework\App\ResourceConnection;

/**
 * Reads the Shadows. Each is an independent trader: its own pot, its own settings on top of the main ones, and no
 * knowledge of the others. A pot belongs to one Shadow at most, so two never spend the same cash.
 */
class Shadows
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * The Shadows that may trade now: switched on, with a running pot whose start date has passed. Lowest ID first.
     *
     * @return list<array{shadow_id: int, name: string, settings: array<string, mixed>, pot_id: int,
     *     pot_name: string, starting_capital: float, start_date: string}>
     */
    public function active(string $nowUtc): array
    {
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll($db->select()
            ->from(['s' => $this->resource->getTableName(ShadowResource::TABLE)], ['shadow_id', 'name', 'settings'])
            ->join(['p' => $this->resource->getTableName(PotResource::TABLE)], 'p.pot_id = s.pot_id',
                ['pot_id', 'pot_name' => 'name', 'starting_capital', 'start_date'])
            ->where('s.mode = ?', Settings::MODE_SHADOW)
            ->where('p.status = ?', PotStatus::RUNNING)
            ->where('p.start_date <= ?', $nowUtc)
            ->order('s.shadow_id ASC'));
        return array_map(static fn(array $row): array => [
            'shadow_id' => (int)$row['shadow_id'],
            'name' => (string)$row['name'],
            'settings' => Settings::decode($row['settings']),
            'pot_id' => (int)$row['pot_id'],
            'pot_name' => (string)$row['pot_name'],
            'starting_capital' => (float)$row['starting_capital'],
            'start_date' => (string)$row['start_date'],
        ], $rows);
    }

    /** @return list<array> Every Shadow, whatever its mode, with its pot_name, pot_status and pot_start. */
    public function all(): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from(['s' => $this->resource->getTableName(ShadowResource::TABLE)])
            ->joinLeft(['p' => $this->resource->getTableName(PotResource::TABLE)], 'p.pot_id = s.pot_id',
                ['pot_name' => 'name', 'pot_status' => 'status', 'pot_start' => 'start_date'])
            ->order('s.shadow_id ASC'));
    }

    /** The Shadow a pot belongs to, or null when none uses it. */
    public function usingPot(int $potId): ?array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()->from($this->resource->getTableName(ShadowResource::TABLE))
            ->where('pot_id = ?', $potId));
        return $row ?: null;
    }
}
