<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Setup\Patch\Data;

use GhostFrog\Ebay\Model\ResourceModel\Source;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Registers the guitar effects pedals source. It starts enabled because SetSourceCollectOnly marks it
 * collect-only: it builds price history without opportunities or alerts until that is changed in Admin.
 * Postage and profit suit a compact pedal, and with one key per model it needs fewer comps than the default.
 */
class AddPedalsSource implements DataPatchInterface
{
    private const DOMAIN = 'ebay-pedals';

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
            'base_url' => 'https://www.ebay.co.uk/b/Guitar-Effects-Pedals/181222',
            'enabled' => 1,
            'created_at_utc' => $now,
            'updated_at_utc' => $now,
            'niche' => 'music',
            'scrape_interval_seconds' => 3600,
            'last_scraped_at' => null,
            'domain' => self::DOMAIN,
            'colour' => '#c62828',
            'shipping' => 6,
            'min_profit' => 12,
            'min_comps' => 5,
        ]);
    }

    public static function getDependencies(): array
    {
        return [SetSourceCompMinimums::class];
    }

    public function getAliases(): array
    {
        return [];
    }
}
