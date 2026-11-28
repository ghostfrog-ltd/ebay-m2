<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Demand extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('ghostfrog_ebay_insights_demand', 'id');
    }
}
