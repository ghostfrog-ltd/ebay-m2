<?php

declare(strict_types=1);

namespace GhostFrog\Suppliers\Model;

use Magento\Framework\Model\AbstractModel;

class Supplier extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(ResourceModel\Supplier::class);
    }
}
