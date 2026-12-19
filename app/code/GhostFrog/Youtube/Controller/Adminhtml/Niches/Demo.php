<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Controller\Adminhtml\Niches;

use GhostFrog\Youtube\Controller\Adminhtml\Change;
use GhostFrog\Youtube\Model\Demo as DemoData;
use Magento\Backend\App\Action\Context;

class Demo extends Change
{
    public function __construct(Context $context, private readonly DemoData $demo)
    {
        parent::__construct($context);
    }

    protected function change(): array
    {
        if ($this->getRequest()->getParam('remove')) {
            $this->demo->remove();
            $this->messageManager->addSuccessMessage(__('The demo channels are gone.'));
        } else {
            $this->demo->load();
            $this->messageManager->addSuccessMessage(__('Demo channels loaded. Nothing in them is real.'));
        }
        return [];
    }
}
