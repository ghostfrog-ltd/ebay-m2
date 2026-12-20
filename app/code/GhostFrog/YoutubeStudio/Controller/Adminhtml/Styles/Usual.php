<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Controller\Adminhtml\Styles;

use GhostFrog\Youtube\Controller\Adminhtml\Change;
use GhostFrog\YoutubeStudio\Model\Styles;
use Magento\Backend\App\Action\Context;

/** Makes a style the one new episodes start with. */
class Usual extends Change
{
    public const ADMIN_RESOURCE = 'GhostFrog_YoutubeStudio::episodes';

    public function __construct(Context $context, private readonly Styles $styles)
    {
        parent::__construct($context);
    }

    protected function change(): array
    {
        $name = $this->styles->makeUsual((string)$this->getRequest()->getParam('style'));
        $this->messageManager->addSuccessMessage(__('%1 is now your usual style. New episodes start with it.', $name));
        return [];
    }
}
