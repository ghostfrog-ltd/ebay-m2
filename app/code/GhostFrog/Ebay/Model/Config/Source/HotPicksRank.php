<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Config\Source;

use GhostFrog\Ebay\Model\HotPicks\Settings;
use Magento\Framework\Data\OptionSourceInterface;

class HotPicksRank implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => Settings::RANK_PROFIT, 'label' => __('Highest profit')],
            ['value' => Settings::RANK_ROI, 'label' => __('Highest ROI')],
            ['value' => Settings::RANK_ENDING, 'label' => __('Ending soonest')],
        ];
    }
}
