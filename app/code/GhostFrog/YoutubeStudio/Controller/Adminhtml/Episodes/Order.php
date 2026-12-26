<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Controller\Adminhtml\Episodes;

use GhostFrog\YoutubeStudio\Model\Actions;
use InvalidArgumentException;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/** Keeps the order the scenes were dragged into. */
class Order extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_YoutubeStudio::episodes';

    public function __construct(Context $context, private readonly JsonFactory $jsonFactory, private readonly Actions $actions)
    {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        try {
            $this->actions->order((int)$this->getRequest()->getParam('id'), explode(',', (string)$this->getRequest()->getParam('order')));
            $answer = ['saved' => true];
        } catch (InvalidArgumentException $error) {
            $answer = ['error' => $error->getMessage()];
        }
        return $this->jsonFactory->create()->setData($answer);
    }
}
