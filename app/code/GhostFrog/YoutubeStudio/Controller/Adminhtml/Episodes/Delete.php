<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Controller\Adminhtml\Episodes;

use GhostFrog\Youtube\Controller\Adminhtml\Change;
use GhostFrog\YoutubeStudio\Model\Removal;
use Magento\Backend\App\Action\Context;

/** Deletes an episode that was never published, with its files. */
class Delete extends Change
{
    public const ADMIN_RESOURCE = 'GhostFrog_YoutubeStudio::episodes';

    public function __construct(Context $context, private readonly Removal $removal)
    {
        parent::__construct($context);
    }

    protected function change(): array
    {
        $title = $this->removal->remove((int)$this->getRequest()->getParam('id'));
        $this->messageManager->addSuccessMessage(__('"%1" is deleted.', $title));
        return [];
    }
}
