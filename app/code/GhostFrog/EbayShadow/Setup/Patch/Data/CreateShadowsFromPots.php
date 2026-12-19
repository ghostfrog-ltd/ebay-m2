<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Setup\Patch\Data;

use GhostFrog\EbayShadow\Model\Config\Settings;
use GhostFrog\EbayShadow\Model\Decisions;
use GhostFrog\EbayShadow\Model\ResourceModel\Pot;
use GhostFrog\EbayShadow\Model\ResourceModel\Shadow;
use GhostFrog\EbayShadow\Model\Review\Reviewer;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Each pot used to trade by itself. Gives every existing pot a Shadow that carries on trading it, and marks the
 * pot's past decisions, runs and Claude answers as that Shadow's.
 */
class CreateShadowsFromPots implements DataPatchInterface
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function apply(): self
    {
        $db = $this->resource->getConnection();
        $shadows = $this->resource->getTableName(Shadow::TABLE);
        $used = $db->fetchCol($db->select()->from($shadows, ['pot_id'])->where('pot_id IS NOT NULL'));
        $pots = $db->fetchCol($db->select()->from($this->resource->getTableName(Pot::TABLE), ['pot_id'])
            ->order('pot_id ASC'));
        $number = (int)$db->fetchOne("SELECT COUNT(*) FROM $shadows");
        foreach (array_diff($pots, $used) as $potId) {
            $db->insert($shadows, ['name' => 'Shadow ' . ++$number, 'mode' => Settings::MODE_SHADOW,
                'pot_id' => (int)$potId, 'settings' => '{}']);
            $shadowId = (int)$db->lastInsertId();
            foreach ([Decisions::TABLE, Decisions::RUNS, Reviewer::TABLE] as $table) {
                $db->update($this->resource->getTableName($table), ['shadow_id' => $shadowId],
                    ['pot_id = ?' => (int)$potId, 'shadow_id IS NULL']);
            }
        }
        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
