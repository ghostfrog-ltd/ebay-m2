<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Ui\Component\Column;

use GhostFrog\EbayShadow\Model\Config\OwnSettings;
use GhostFrog\EbayShadow\Model\Config\Settings;
use Magento\Ui\Component\Listing\Columns\Column;

/** The settings a Shadow changes, in words. */
class ShadowSettings extends Column
{
    public function prepareDataSource(array $dataSource): array
    {
        $name = $this->getData('name');
        foreach ($dataSource['data']['items'] ?? [] as $index => $item) {
            $dataSource['data']['items'][$index][$name] = OwnSettings::describe(Settings::decode($item[$name] ?? null));
        }
        return $dataSource;
    }
}
