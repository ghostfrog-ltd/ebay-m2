<?php

declare(strict_types=1);

namespace GhostFrog\Suppliers\Controller\Adminhtml\Supplier;

use GhostFrog\Suppliers\Model\ResourceModel\Supplier as Resource;
use GhostFrog\Suppliers\Model\SupplierFactory;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;

class Delete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_Suppliers::suppliers';

    public function __construct(
        Context $context,
        private readonly SupplierFactory $suppliers,
        private readonly Resource $resource
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $supplier = $this->suppliers->create();
        $this->resource->load($supplier, (int)$this->getRequest()->getParam('supplier_id'));
        if ($supplier->getId()) {
            $this->resource->delete($supplier);
            $this->messageManager->addSuccessMessage(__('The supplier was deleted.'));
        } else {
            $this->messageManager->addErrorMessage(__('That supplier no longer exists.'));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
