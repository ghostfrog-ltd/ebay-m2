<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Controller\Adminhtml\Shadows;

use GhostFrog\EbayShadow\Model\Config\Settings;
use GhostFrog\EbayShadow\Model\ResourceModel\Shadow as ShadowResource;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Controller\Result\Redirect;

/** Switches the selected Shadows on or off. */
class MassMode extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_EbayShadow::shadows';

    public function __construct(Context $context, private readonly ResourceConnection $resource)
    {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $mode = (string)$this->getRequest()->getParam('mode');
        $ids = array_filter(array_map('intval', (array)$this->getRequest()->getParam('selected', [])));
        // "Select all" in the grid sends excluded=false instead of a list of IDs.
        $all = $this->getRequest()->getParam('excluded') === 'false';
        if (in_array($mode, [Settings::MODE_OFF, Settings::MODE_SHADOW], true) && ($ids !== [] || $all)) {
            $count = $this->resource->getConnection()->update($this->resource->getTableName(ShadowResource::TABLE),
                ['mode' => $mode], $all ? [] : ['shadow_id IN (?)' => $ids]);
            $this->messageManager->addSuccessMessage(__('%1 Shadow(s) updated.', $count));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
