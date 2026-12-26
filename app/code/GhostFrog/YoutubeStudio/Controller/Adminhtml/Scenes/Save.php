<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Controller\Adminhtml\Scenes;

use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Scene\Scenes;
use GhostFrog\YoutubeStudio\Model\Scene\Spec;
use InvalidArgumentException;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use RuntimeException;

/** Puts a scene back to how it was, or keeps its clip, without leaving the page. */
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
            $file = (array)$request->getFiles('clip');
            if ($file !== []) {
                $clip = $this->scenes->clip($id, $file);
                $answer = ['clip' => $this->folder->url($clip['path']), 'used' => $clip['used']];
            } else {
                $scene = json_decode((string)$request->getParam('scene'), true);
                if (!is_array($scene)) {
                    throw new InvalidArgumentException('The scene did not arrive.');
                }
                // What was undone is forgotten, or Claude would think it still counts.
                $talk = array_slice($this->scenes->get($id)['talk'], 0, -2);
                $this->scenes->change($id, ['scene' => Spec::clean($scene), 'talk' => $talk]);
                $answer = ['talk' => $talk];
            }
        } catch (InvalidArgumentException | RuntimeException $error) {
            $answer = ['error' => $error->getMessage()];
        }
        return $this->jsonFactory->create()->setData($answer);
    }
}
