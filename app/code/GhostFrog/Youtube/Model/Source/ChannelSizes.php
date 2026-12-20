<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Source;

use GhostFrog\Youtube\Model\Config;
use Magento\Framework\Data\OptionSourceInterface;

/** For hiding famous channels, or showing only them. */
class ChannelSizes implements OptionSourceInterface
{
    public const SMALL = 'small';
    public const BIG = 'big';

    public function __construct(private readonly Config $config)
    {
    }

    public function toOptionArray(): array
    {
        $limit = number_format($this->config->maxSubscribers());
        return [['value' => self::SMALL, 'label' => __('Up to %1 subscribers', $limit)],
            ['value' => self::BIG, 'label' => __('Over %1 subscribers', $limit)]];
    }
}
