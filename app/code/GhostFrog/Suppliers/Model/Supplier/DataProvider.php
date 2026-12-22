<?php

declare(strict_types=1);

namespace GhostFrog\Suppliers\Model\Supplier;

use GhostFrog\Suppliers\Model\ResourceModel\Supplier as Resource;
use GhostFrog\Suppliers\Model\SupplierFactory;
use Magento\Framework\Api\Filter;
use Magento\Framework\App\RequestInterface;
use Magento\Ui\DataProvider\AbstractDataProvider;

class DataProvider extends AbstractDataProvider
{
    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        private readonly SupplierFactory $suppliers,
        private readonly Resource $resource,
        private readonly RequestInterface $request,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
    }

    public function getData(): array
    {
        $id = (int)$this->request->getParam('supplier_id');
        if ($id > 0) {
            $supplier = $this->suppliers->create();
            $this->resource->load($supplier, $id);
            if ($supplier->getId()) {
                return [$id => $supplier->getData()];
            }
        }
        return ['' => ['type' => 'returns_pallets', 'status' => 'to_check']];
    }

    public function addFilter(Filter $filter)
    {
        return null;
    }
}
