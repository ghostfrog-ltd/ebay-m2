<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Block\Adminhtml\Demand;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

class RebuildButton implements ButtonProviderInterface
{
    public function __construct(
        private readonly UrlInterface $url,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function getButtonData(): array
    {
        if (!$this->authorization->isAllowed('GhostFrog_EbayInsights::demand_rebuild')) {
            return [];
        }
        return [
            'label' => __('Rebuild now'),
            'class' => 'primary',
            'on_click' => sprintf("deleteConfirm('%s', '%s', {data: {}})",
                __('Queue a full rebuild of the Repeat Demand report? It runs in the background.'),
                $this->url->getUrl('ghostfrog_insights/demand/rebuild')),
            'sort_order' => 10,
        ];
    }
}
