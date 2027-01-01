<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Setup\Patch\Data;

use GhostFrog\Ebay\Model\ResourceModel\Source;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Registers the FPV source: drones, controllers, goggles, cameras, boards, motors and the other parts. It starts
 * collect-only, so it builds price history without opportunities or alerts until that is changed in Admin.
 */
class AddFpvSource implements DataPatchInterface
{
    private const DOMAIN = 'ebay-fpv';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function apply(): void
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(Source::TABLE);
        $exists = $connection->fetchOne(
            $connection->select()->from($table, ['id'])->where('name = ? OR domain = ?', self::DOMAIN)
        );
        if ($exists !== false) {
            return;
        }
        $now = gmdate('Y-m-d H:i:s');
        $connection->insert($table, [
            'name' => self::DOMAIN,
            'type' => 'ebay',
            'base_url' => 'https://www.ebay.co.uk/b/Radio-Control-RC-Toys/2562',
            'enabled' => 1,
            'created_at_utc' => $now,
            'updated_at_utc' => $now,
            'niche' => 'fpv_drones',
            'scrape_interval_seconds' => 7200,
            'last_scraped_at' => null,
            'domain' => self::DOMAIN,
            'colour' => '#ef6c00',
            'shipping' => 6,
            'min_profit' => 20,
            'min_comps' => 5,
            'collect_only' => 1,
        ]);
    }

    public static function getDependencies(): array
    {
        return [SetSourceCollectOnly::class];
    }

    public function getAliases(): array
    {
        return [];
    }
}
