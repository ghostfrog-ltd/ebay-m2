<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Controller\Adminhtml\Episodes;

use GhostFrog\Youtube\Controller\Adminhtml\Change;
use GhostFrog\YoutubeStudio\Model\Episodes;
use Magento\Backend\App\Action\Context;

/** A new episode, typed in or from one of Claude's ideas. */
class Create extends Change
{
    public const ADMIN_RESOURCE = 'GhostFrog_YoutubeStudio::episodes';
    protected const BACK = '*/*/view';

    public function __construct(Context $context, private readonly Episodes $episodes)
    {
        parent::__construct($context);
    }

    protected function change(): array
    {
        $request = $this->getRequest();
        $reportId = (int)$request->getParam('report_id');
        $id = $reportId ? $this->episodes->createFromIdea($reportId, (int)$request->getParam('idea'))
            : $this->episodes->create((array)$request->getPostValue());
        $this->messageManager->addSuccessMessage(__('Episode added. Paste its script in on the Script tab.'));
        return ['id' => $id];
    }
}
