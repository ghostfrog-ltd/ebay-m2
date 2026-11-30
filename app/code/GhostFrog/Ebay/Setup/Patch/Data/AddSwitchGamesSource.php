<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Setup\Patch\Data;

use GhostFrog\Ebay\Model\ResourceModel\Source;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Registers the Switch games source. Its search moved here from ebay-consoles, so it starts enabled:
 * it uses the Browse calls consoles no longer makes. Postage and minimum profit suit a game, not a console.
 */
class AddSwitchGamesSource implements DataPatchInterface
{
    private const DOMAIN = 'ebay-switch-games';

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
            'base_url' => 'https://www.ebay.co.uk/b/Video-Games/139973',
            'enabled' => 1,
            'created_at_utc' => $now,
            'updated_at_utc' => $now,
            'niche' => 'gaming',
            'scrape_interval_seconds' => 3600,
            'last_scraped_at' => null,
            'domain' => self::DOMAIN,
            'colour' => '#e60012',
            'shipping' => 3,
            'min_profit' => 8,
        ]);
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
