<?php

declare(strict_types=1);

namespace GhostFrog\Suppliers\Ui\Component\Column;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Ui\Component\Listing\Columns\Column;

/** The website as a link that opens in a new tab. */
class Website extends Column
{
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly Escaper $escaper,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    public function prepareDataSource(array $dataSource): array
    {
        $name = $this->getData('name');
        foreach ($dataSource['data']['items'] ?? [] as $index => $item) {
            $url = (string)($item[$name] ?? '');
            if ($url === '') {
                continue;
            }
            $host = preg_replace('#^www\.#i', '', (string)parse_url($url, PHP_URL_HOST)) ?: $url;
            $dataSource['data']['items'][$index][$name] = sprintf(
                '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                $this->escaper->escapeUrl($url),
                $this->escaper->escapeHtml($host)
            );
        }
        return $dataSource;
    }
}
