<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model\Source;

use GhostFrog\EbayShadow\Model\Source\Shadows;
use Magento\Framework\Data\OptionSourceInterface;

/** The Shadows Live can choose like, or the main Shadow settings. */
class Follow implements OptionSourceInterface
{
    public function __construct(private readonly Shadows $shadows)
    {
    }

    public function toOptionArray(): array
    {
        return [['value' => 0, 'label' => __('The main Shadow settings')], ...$this->shadows->toOptionArray()];
    }
}
