<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Controller\Adminhtml\Channels;

use GhostFrog\Youtube\Controller\Adminhtml\Change;
use GhostFrog\Youtube\Model\Collect\Channels;
use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Niches;
use InvalidArgumentException;
use Magento\Backend\App\Action\Context;

class Add extends Change
{
    public function __construct(Context $context, private readonly Channels $channels,
        private readonly Niches $niches, private readonly Config $config)
    {
        parent::__construct($context);
    }

    protected function change(): array
    {
        $nicheId = (int)$this->getRequest()->getParam('niche_id');
        if ($this->niches->get($nicheId) === null) {
            throw new InvalidArgumentException('Choose a niche.');
        }
        if (!$this->config->canCollect()) {
            throw new InvalidArgumentException('Add your YouTube API key in Configuration first.');
        }
        $title = $this->channels->add((string)$this->getRequest()->getParam('channel'), $nicheId);
        $this->messageManager->addSuccessMessage(__('%1 added. Its videos are read at the next collection.', $title));
        return [];
    }
}
