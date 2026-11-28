<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Controller\Adminhtml\Demand;

use GhostFrog\EbayInsights\Model\Queue\RebuildConsumer;
use GhostFrog\EbayInsights\Model\State;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\MessageQueue\PublisherInterface;

/** Queues a full rebuild. The rebuild itself runs in the queue consumer, never in this request. */
class Rebuild extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_EbayInsights::demand_rebuild';

    public function __construct(
        Context $context,
        private readonly PublisherInterface $publisher,
        private readonly State $state
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        if ($this->state->rebuildPending()) {
            $this->messageManager->addNoticeMessage(__('A rebuild is already queued.'));
        } else {
            $requestedAt = gmdate('Y-m-d H:i:s');
            $this->state->set(State::REQUESTED_AT, $requestedAt);
            $this->publisher->publish(RebuildConsumer::TOPIC, $requestedAt);
            $this->messageManager->addSuccessMessage(
                __('Rebuild queued. It runs in the background; refresh this page in a few minutes.'));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
