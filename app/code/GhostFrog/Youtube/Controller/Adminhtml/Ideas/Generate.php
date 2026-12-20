<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Controller\Adminhtml\Ideas;

use GhostFrog\Youtube\Controller\Adminhtml\Change;
use GhostFrog\Youtube\Model\Ideas\Reports;
use GhostFrog\Youtube\Model\Niches;
use InvalidArgumentException;
use Magento\Backend\App\Action\Context;

class Generate extends Change
{
    public function __construct(Context $context, private readonly Reports $reports, private readonly Niches $niches)
    {
        parent::__construct($context);
    }

    protected function change(): array
    {
        $nicheId = (int)$this->getRequest()->getParam('niche_id');
        if ($this->niches->get($nicheId) === null) {
            throw new InvalidArgumentException('Choose an area.');
        }
        if ($this->reports->needApproval()) {
            throw new InvalidArgumentException('Ideas start once Google approves the analytics form.');
        }
        if ($this->reports->request($nicheId)) {
            $this->messageManager->addSuccessMessage(__('Claude has been asked. It takes a few minutes; refresh this page.'));
        } else {
            $this->messageManager->addNoticeMessage(__('Ideas for that area are already on their way.'));
        }
        return [];
    }
}
