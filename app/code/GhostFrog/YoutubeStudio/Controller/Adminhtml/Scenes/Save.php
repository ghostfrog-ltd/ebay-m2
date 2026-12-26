<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Controller\Adminhtml\Scenes;

use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Scene\Scenes;
use InvalidArgumentException;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use RuntimeException;

/** Saves the scene, and its clip when one is sent, without leaving the page. */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_YoutubeStudio::episodes';

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly Scenes $scenes,
        private readonly Folder $folder
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $request = $this->getRequest();
        $id = (int)$request->getParam('id');
        try {
            $scene = json_decode((string)$request->getParam('scene'), true);
            if (!is_array($scene)) {
                throw new InvalidArgumentException('The scene did not arrive.');
            }
            $this->scenes->save($id, (string)$request->getParam('name'), $scene);
            $file = (array)$request->getFiles('clip');
            $answer = ['saved' => true] + ($file === [] ? [] : ['clip' => $this->folder->url($this->scenes->clip($id, $file))]);
        } catch (InvalidArgumentException | RuntimeException $error) {
            $answer = ['error' => $error->getMessage()];
        }
        return $this->jsonFactory->create()->setData($answer);
    }
}
