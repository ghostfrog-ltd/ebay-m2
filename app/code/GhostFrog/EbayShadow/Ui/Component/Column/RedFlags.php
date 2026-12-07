<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Ui\Component\Column;

use Magento\Ui\Component\Listing\Columns\Column;

/** Claude's red flags as a plain list. */
class RedFlags extends Column
{
    public function prepareDataSource(array $dataSource): array
    {
        $name = $this->getData('name');
        foreach ($dataSource['data']['items'] ?? [] as $index => $item) {
            $flags = json_decode((string)($item[$name] ?? ''), true);
            $dataSource['data']['items'][$index][$name] = is_array($flags) ? implode('; ', $flags) : '';
        }
        return $dataSource;
    }
}
