<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Setup\Patch\Data;

use GhostFrog\Ebay\Model\ResourceModel\Source;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Registers the whole-bike source: every complete motorcycle from UK sellers other than MotoMine. It starts
 * enabled because SetSourceCollectOnly marks it collect-only: it builds price history without opportunities or
 * alerts until that is changed in Admin. Bike models are spread thin, so it needs fewer comps than the default.
 * Shipping is a rough collection cost, editable on the source.
 */
class AddMotorcyclesSource implements DataPatchInterface
{
    private const DOMAIN = 'ebay-motorcycles';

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
            'base_url' => 'https://www.ebay.co.uk/b/Motorcycles-Scooters/422',
            'enabled' => 1,
            'created_at_utc' => $now,
            'updated_at_utc' => $now,
            'niche' => 'motorcycles',
            'scrape_interval_seconds' => 3600,
            'last_scraped_at' => null,
            'domain' => self::DOMAIN,
            'colour' => '#00897b',
            'shipping' => 150,
            'min_profit' => 150,
            'min_comps' => 5,
            'max_buy_price' => 20000,
        ]);
    }

    public static function getDependencies(): array
    {
        return [SetSourceShipping::class];
    }

    public function getAliases(): array
    {
        return [];
    }
}
