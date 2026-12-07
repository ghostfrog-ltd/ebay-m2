<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Effort implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'low', 'label' => __('Low')],
            ['value' => 'medium', 'label' => __('Medium')],
            ['value' => 'high', 'label' => __('High')],
        ];
    }
}
