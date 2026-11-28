<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model\ResourceModel\Grid;

use Magento\Framework\Api\Filter;
use Magento\Framework\Data\Collection;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\View\Element\UiComponent\DataProvider\FilterApplierInterface;

/**
 * Keyword search on the model key. Every word must appear in it; spaces and hyphens are the same, so
 * "iphone 13 128" finds iphone-13-128gb. MySQL full-text would drop words under three letters such as "13".
 */
class ModelSearch implements FilterApplierInterface
{
    public function apply(Collection $collection, Filter $filter)
    {
        if (!$collection instanceof AbstractDb) {
            throw new \InvalidArgumentException('Database collection required.');
        }
        $words = preg_split('/[\s\-_]+/', strtolower(trim((string)$filter->getValue())), -1, PREG_SPLIT_NO_EMPTY);
        if ($words === []) {
            return;
        }
        // One condition: filter appliers' separate where() calls can end up joined with OR.
        $db = $collection->getConnection();
        $conditions = array_map(static fn(string $word): string => $db->quoteInto('main_table.model_key LIKE ?',
            '%' . addcslashes($word, '%_\\') . '%'), $words);
        $collection->getSelect()->where(implode(' AND ', $conditions));
    }
}
