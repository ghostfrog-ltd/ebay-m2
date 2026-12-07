<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Ui\Component\Column;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;

class ReviewActions extends Column
{
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly UrlInterface $urlBuilder,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    public function prepareDataSource(array $dataSource): array
    {
        $name = $this->getData('name');
        foreach ($dataSource['data']['items'] ?? [] as $index => $item) {
            $dataSource['data']['items'][$index][$name] = [
                'view' => [
                    'href' => $this->urlBuilder->getUrl('ghostfrog_shadow/reviews/view', ['id' => $item['review_id']]),
                    'label' => __('Question & Answer'),
                ],
                'buy' => [
                    'href' => $this->urlBuilder->getUrl('ghostfrog_shadow/buys/view', ['id' => $item['decision_id']]),
                    'label' => __('Shadow Evidence'),
                ],
            ];
        }
        return $dataSource;
    }
}
