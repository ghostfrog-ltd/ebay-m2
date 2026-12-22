<?php

declare(strict_types=1);

namespace GhostFrog\Suppliers\Ui\Component\Column;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Ui\Component\Listing\Columns\Column;

class SupplierActions extends Column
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
            $params = ['supplier_id' => $item['supplier_id']];
            $dataSource['data']['items'][$index][$name] = [
                'edit' => [
                    'href' => $this->urlBuilder->getUrl('ghostfrog_suppliers/supplier/edit', $params),
                    'label' => __('Edit'),
                ],
                'delete' => [
                    'href' => $this->urlBuilder->getUrl('ghostfrog_suppliers/supplier/delete', $params),
                    'label' => __('Delete'),
                    'confirm' => ['title' => __('Delete supplier'), 'message' => __('Delete this supplier?')],
                    'post' => true,
                ],
            ];
        }
        return $dataSource;
    }
}
