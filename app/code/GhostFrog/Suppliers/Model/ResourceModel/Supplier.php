<?php

declare(strict_types=1);

namespace GhostFrog\Suppliers\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Supplier extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('ghostfrog_suppliers_supplier', 'supplier_id');
    }
}
