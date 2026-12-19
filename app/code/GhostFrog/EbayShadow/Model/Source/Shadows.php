<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Source;

use GhostFrog\EbayShadow\Model\Shadows as ShadowStore;
use Magento\Framework\Data\OptionSourceInterface;

class Shadows implements OptionSourceInterface
{
    public function __construct(private readonly ShadowStore $shadows)
    {
    }

    public function toOptionArray(): array
    {
        return array_map(static fn(array $shadow): array => ['value' => $shadow['shadow_id'],
            'label' => $shadow['name']], $this->shadows->all());
    }
}
