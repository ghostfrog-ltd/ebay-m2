<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model\Source;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Data\OptionSourceInterface;

/** Categories in the report whose source is enabled. */
class Categories implements OptionSourceInterface
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function toOptionArray(): array
    {
        $db = $this->resource->getConnection();
        $values = $db->fetchCol($db->select()->distinct()
            ->from(['d' => $this->resource->getTableName('ghostfrog_ebay_insights_demand')], ['category'])
            ->join(['s' => $this->resource->getTableName('ghostfrog_ebay_sources')],
                's.domain = d.category AND s.enabled = 1', [])
            ->order('d.category'));
        return array_map(static fn(string $value): array => ['value' => $value, 'label' => $value], $values);
    }
}
