<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Controller\Adminhtml\Episodes;

use GhostFrog\YoutubeStudio\Model\Rendering\Takes;
use InvalidArgumentException;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/** Asks for somebody's lines in another voice, and answers with them once they are recorded. */
class Say extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_YoutubeStudio::episodes';

    public function __construct(Context $context, private readonly JsonFactory $jsonFactory, private readonly Takes $takes)
    {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $request = $this->getRequest();
        try {
            $answer = $this->takes->get((int)$request->getParam('id'), (string)$request->getParam('person'),
                ['voice' => $request->getParam('voice'), 'speed' => $request->getParam('speed'), 'depth' => $request->getParam('depth')]);
        } catch (InvalidArgumentException $error) {
            $answer = ['says' => $error->getMessage()];
        }
        return $this->jsonFactory->create()->setData($answer);
    }
}
