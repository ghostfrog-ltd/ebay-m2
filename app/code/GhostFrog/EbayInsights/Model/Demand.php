<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model;

use Magento\Framework\Model\AbstractModel;

/** One Repeat Demand report row: a model key and working condition grade. Read-only outside the rebuild. */
class Demand extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(ResourceModel\Demand::class);
    }
}
