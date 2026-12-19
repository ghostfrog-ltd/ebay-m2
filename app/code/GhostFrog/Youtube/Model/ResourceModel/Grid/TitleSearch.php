<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\ResourceModel\Grid;

use Magento\Framework\Api\Filter;
use Magento\Framework\Data\Collection;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\View\Element\UiComponent\DataProvider\FilterApplierInterface;

/** Keyword search: every word must be in the title. */
class TitleSearch implements FilterApplierInterface
{
    public function apply(Collection $collection, Filter $filter)
    {
        if (!$collection instanceof AbstractDb) {
            throw new \InvalidArgumentException('Database collection required.');
        }
        $words = preg_split('/\s+/', trim((string)$filter->getValue()), -1, PREG_SPLIT_NO_EMPTY);
        if ($words === []) {
            return;
        }
        // One condition: filter appliers' separate where() calls can end up joined with OR.
        $db = $collection->getConnection();
        $collection->getSelect()->where(implode(' AND ', array_map(static fn(string $word): string =>
            $db->quoteInto('main_table.title LIKE ?', '%' . addcslashes($word, '%_\\') . '%'), $words)));
    }
}
