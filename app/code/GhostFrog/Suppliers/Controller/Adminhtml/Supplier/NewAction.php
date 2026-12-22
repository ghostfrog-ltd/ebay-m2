<?php

declare(strict_types=1);

namespace GhostFrog\Suppliers\Controller\Adminhtml\Supplier;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;

class NewAction extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_Suppliers::suppliers';

    public function execute(): Redirect
    {
        return $this->resultRedirectFactory->create()->setPath('*/*/edit');
    }
}
