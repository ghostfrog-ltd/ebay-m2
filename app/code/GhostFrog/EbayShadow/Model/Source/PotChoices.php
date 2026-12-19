<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Source;

use GhostFrog\EbayShadow\Model\Pots as PotStore;
use Magento\Framework\Data\OptionSourceInterface;

/** Pots to choose from for a Shadow, saying which are taken. */
class PotChoices implements OptionSourceInterface
{
    public function __construct(private readonly PotStore $pots)
    {
    }

    public function toOptionArray(): array
    {
        return [['value' => '', 'label' => __('No pot')], ...array_map(static fn(array $pot): array => [
            'value' => $pot['pot_id'],
            'label' => $pot['shadow_name'] === null ? $pot['name']
                : __('%1 (used by %2)', $pot['name'], $pot['shadow_name']),
        ], $this->pots->all())];
    }
}
