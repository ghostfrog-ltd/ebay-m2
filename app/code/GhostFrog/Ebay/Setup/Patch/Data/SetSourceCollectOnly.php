<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Setup\Patch\Data;

use GhostFrog\Ebay\Model\ResourceModel\Source;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Marks the sources that were collect-only in code when the option moved to Admin, so the upgrade changes
 * nothing. It runs once: a source added later sets collect_only in its own patch.
 */
class SetSourceCollectOnly implements DataPatchInterface
{
    private const DOMAINS = ['motomine', 'ebay-motorcycles', 'ebay-rc-3d', 'ebay-pedals', 'ebay-vr'];

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function apply(): void
    {
        $connection = $this->resource->getConnection();
        $connection->update(
            $this->resource->getTableName(Source::TABLE),
            ['collect_only' => 1],
            ['domain IN (?)' => self::DOMAINS]
        );
    }

    public static function getDependencies(): array
    {
        return [
            AddMotorcyclesSource::class, AddRc3dResearchSource::class, AddPedalsSource::class, AddVrSource::class,
        ];
    }

    public function getAliases(): array
    {
        return [];
    }
}
