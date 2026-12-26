<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Controller\Adminhtml\Episodes;

use GhostFrog\YoutubeStudio\Model\Actions;
use GhostFrog\YoutubeStudio\Model\Scene\Films;
use InvalidArgumentException;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Response\Http\FileFactory;
use RuntimeException;

/** Downloads everything an AI needs to make the 3D scene, or to plan the clips, after saving what was typed. */
class Pack extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_YoutubeStudio::episodes';

    public function __construct(Context $context, private readonly FileFactory $files, private readonly Films $films, private readonly Actions $actions)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $id = (int)$this->getRequest()->getParam('id');
        try {
            $this->actions->run($id, 'save', (array)$this->getRequest()->getPostValue());
            ['name' => $name, 'zip' => $zip] = $this->getRequest()->getParam('for') === 'clips' ? $this->films->packClips($id) : $this->films->pack($id);
            return $this->files->create($name, $zip, contentType: 'application/zip');
        } catch (InvalidArgumentException | RuntimeException $error) {
            $this->messageManager->addErrorMessage($error->getMessage());
            return $this->resultRedirectFactory->create()->setPath('*/*/view', ['id' => $id]);
        }
    }
}
