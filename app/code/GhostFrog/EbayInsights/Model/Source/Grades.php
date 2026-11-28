<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Grades implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'A', 'label' => 'A'],
            ['value' => 'B', 'label' => 'B'],
            ['value' => 'C', 'label' => 'C'],
        ];
    }
}
