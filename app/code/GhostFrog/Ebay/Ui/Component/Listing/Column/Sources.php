<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Ui\Component\Listing\Column;

use GhostFrog\Ebay\Model\ResourceModel\Source;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Source filter options: only sources that are switched on.
 */
class Sources implements OptionSourceInterface
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function toOptionArray(): array
    {
        $db = $this->resource->getConnection();
        $enabled = $db->fetchAll($db->select()->from(
            $this->resource->getTableName(Source::TABLE),
            ['domain', 'name']
        )->where('COALESCE(enabled, 0) = 1'));
        $codes = array_map(static fn (array $source): string => (string) ($source['domain'] ?: $source['name']), $enabled);
        $codes = array_unique(array_filter($codes, static fn (string $code): bool => $code !== ''));
        natcasesort($codes);

        return array_values(array_map(static fn (string $code): array => ['value' => $code, 'label' => $code], $codes));
    }
}
