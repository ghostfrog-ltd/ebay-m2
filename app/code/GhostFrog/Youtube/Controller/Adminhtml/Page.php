<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Controller\Adminhtml;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Page as ResultPage;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\PageFactory;

/** A page under GhostFrog → YouTube. */
abstract class Page extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_Youtube::data';
    protected const MENU = '';
    protected const TITLE = '';

    public function __construct(Context $context, private readonly PageFactory $pageFactory)
    {
        parent::__construct($context);
    }

    public function execute(): ResultPage
    {
        $page = $this->pageFactory->create();
        $page->setActiveMenu(static::MENU);
        $page->getConfig()->getTitle()->prepend(__(static::TITLE));
        return $page;
    }
}
