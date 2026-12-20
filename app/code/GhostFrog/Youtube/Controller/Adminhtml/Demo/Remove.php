<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Controller\Adminhtml\Demo;

use GhostFrog\Youtube\Controller\Adminhtml\Change;
use GhostFrog\Youtube\Model\Demo;
use Magento\Backend\App\Action\Context;

class Remove extends Change
{
    protected const BACK = '*/popular/index';

    public function __construct(Context $context, private readonly Demo $demo)
    {
        parent::__construct($context);
    }

    protected function change(): array
    {
        $this->demo->remove();
        $this->messageManager->addSuccessMessage(__('The demo channels are gone.'));
        return [];
    }
}
