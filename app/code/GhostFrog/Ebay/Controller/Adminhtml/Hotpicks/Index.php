<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Controller\Adminhtml\Hotpicks;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\PageFactory;

/** The best few picks from every opportunity list on one page. */
class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_Ebay::opportunities';

    public function __construct(Context $context, private readonly PageFactory $pageFactory)
    {
        parent::__construct($context);
    }

    public function execute(): Page
    {
        $page = $this->pageFactory->create();
        $page->setActiveMenu('GhostFrog_Ebay::hot_picks');
        $page->getConfig()->getTitle()->prepend(__('Hot Picks'));
        return $page;
    }
}
