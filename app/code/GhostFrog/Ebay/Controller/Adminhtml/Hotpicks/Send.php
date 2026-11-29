<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Controller\Adminhtml\Hotpicks;

use GhostFrog\Ebay\Model\HotPicks\Digest;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Throwable;

/** Emails every current hot pick now, ignoring the send rate and window. */
class Send extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_Ebay::opportunities';

    public function __construct(Context $context, private readonly Digest $digest)
    {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        try {
            $count = $this->digest->send(true);
            $count
                ? $this->messageManager->addSuccessMessage(__('Emailed %1 hot picks.', $count))
                : $this->messageManager->addNoticeMessage(__('There are no hot picks to email right now.'));
        } catch (Throwable $exception) {
            $this->messageManager->addErrorMessage(__('The email could not be sent: %1', $exception->getMessage()));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
