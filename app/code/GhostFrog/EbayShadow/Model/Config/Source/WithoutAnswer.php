<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class WithoutAnswer implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'skip', 'label' => __('Do not bid')],
            ['value' => 'bid', 'label' => __('Bid on shadow\'s view alone')],
        ];
    }
}
