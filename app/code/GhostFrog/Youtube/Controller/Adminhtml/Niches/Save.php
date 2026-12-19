<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Controller\Adminhtml\Niches;

use GhostFrog\Youtube\Controller\Adminhtml\Change;
use GhostFrog\Youtube\Model\Niches;
use Magento\Backend\App\Action\Context;

class Save extends Change
{
    public function __construct(Context $context, private readonly Niches $niches)
    {
        parent::__construct($context);
    }

    protected function change(): array
    {
        $request = $this->getRequest();
        $id = (int)$request->getParam('niche_id') ?: null;
        $this->niches->save($id, (string)$request->getParam('name'),
            explode("\n", (string)$request->getParam('queries')), (string)$request->getParam('brief'),
            (bool)$request->getParam('active'));
        $this->messageManager->addSuccessMessage(__('Niche saved.'));
        return [];
    }
}
