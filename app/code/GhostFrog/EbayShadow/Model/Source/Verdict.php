<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Verdict implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [['value' => 'bid', 'label' => __('Bid')], ['value' => 'skip', 'label' => __('Skip')]];
    }
}
