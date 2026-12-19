<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Source;

use GhostFrog\Youtube\Model\Tables;
use Magento\Framework\Data\OptionSourceInterface;

class ChannelStatuses implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => Tables::ACTIVE, 'label' => __('Active')],
            ['value' => Tables::PAUSED, 'label' => __('Paused')],
            ['value' => Tables::EXCLUDED, 'label' => __('Excluded')],
            ['value' => Tables::GONE, 'label' => __('Gone from YouTube')],
        ];
    }
}
