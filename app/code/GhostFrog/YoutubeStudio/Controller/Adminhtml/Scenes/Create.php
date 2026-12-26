<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Controller\Adminhtml\Scenes;

use GhostFrog\Youtube\Controller\Adminhtml\Change;
use GhostFrog\YoutubeStudio\Model\Scene\Scenes;
use Magento\Backend\App\Action\Context;

/** A new scene for Claude to make. Its page asks Claude as soon as it opens. */
class Create extends Change
{
    public const ADMIN_RESOURCE = 'GhostFrog_YoutubeStudio::episodes';
    protected const BACK = '*/*/view';

    public function __construct(Context $context, private readonly Scenes $scenes)
    {
        parent::__construct($context);
    }

    protected function change(): array
    {
        return ['id' => $this->scenes->create((string)$this->getRequest()->getParam('words'),
            wide: $this->getRequest()->getParam('wide') === '1')];
    }
}
