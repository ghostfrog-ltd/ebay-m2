<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model\ResourceModel\Demand;

use GhostFrog\EbayInsights\Model\Demand;
use GhostFrog\EbayInsights\Model\ResourceModel\Demand as DemandResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'id';

    protected function _construct(): void
    {
        $this->_init(Demand::class, DemandResource::class);
    }
}
