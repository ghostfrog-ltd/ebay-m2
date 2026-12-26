<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Controller\Adminhtml\Scenes;

use GhostFrog\Youtube\Controller\Adminhtml\Change;
use GhostFrog\YoutubeStudio\Model\Scene\Scenes;
use Magento\Backend\App\Action\Context;

/** Removes a scene and its clips. */
class Delete extends Change
{
    public const ADMIN_RESOURCE = 'GhostFrog_YoutubeStudio::episodes';

    public function __construct(Context $context, private readonly Scenes $scenes)
    {
        parent::__construct($context);
    }

    protected function change(): array
    {
        $this->scenes->delete((int)$this->getRequest()->getParam('id'));
        $this->messageManager->addSuccessMessage(__('Scene deleted.'));
        return [];
    }
}
