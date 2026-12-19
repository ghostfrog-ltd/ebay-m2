<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Ui\Component\Column;

use Magento\Ui\Component\Listing\Columns\Column;

/** A readable number: thousands separated, with the column's decimals, multiplier and ending. */
class Number extends Column
{
    public function prepareDataSource(array $dataSource): array
    {
        $name = $this->getData('name');
        $config = (array)$this->getData('config');
        foreach ($dataSource['data']['items'] ?? [] as $index => $item) {
            $value = $item[$name] ?? null;
            $dataSource['data']['items'][$index][$name] = $value === null ? '-'
                : number_format((float)$value * (float)($config['times'] ?? 1), (int)($config['decimals'] ?? 0))
                    . ($config['ending'] ?? '');
        }
        return $dataSource;
    }
}
