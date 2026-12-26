<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Controller\Adminhtml\Scenes;

use GhostFrog\YoutubeStudio\Model\Scene\Director;
use InvalidArgumentException;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use RuntimeException;

/** Tells Claude what a scene should be, or what to change in it. */
class Tell extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_YoutubeStudio::episodes';

    public function __construct(Context $context, private readonly JsonFactory $jsonFactory, private readonly Director $director)
    {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $request = $this->getRequest();
        // This can take a minute, and a held session would stop every other admin page from opening.
        $this->_session->writeClose();
        try {
            $scene = $this->director->tell((int)$request->getParam('id'), (string)$request->getParam('words'));
            $answer = ['name' => $scene['name'], 'scene' => $scene['scene'], 'talk' => $scene['talk']];
        } catch (InvalidArgumentException | RuntimeException $error) {
            $answer = ['error' => $error->getMessage()];
        }
        return $this->jsonFactory->create()->setData($answer);
    }
}
