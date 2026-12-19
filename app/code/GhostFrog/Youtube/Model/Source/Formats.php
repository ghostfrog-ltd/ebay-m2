<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Formats implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [['value' => '0', 'label' => __('Long')], ['value' => '1', 'label' => __('Short')]];
    }
}
