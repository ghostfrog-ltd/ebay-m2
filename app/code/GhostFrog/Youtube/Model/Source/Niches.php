<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Source;

use GhostFrog\Youtube\Model\Niches as NicheList;
use Magento\Framework\Data\OptionSourceInterface;

class Niches implements OptionSourceInterface
{
    public function __construct(private readonly NicheList $niches)
    {
    }

    public function toOptionArray(): array
    {
        return array_map(static fn(array $niche): array => ['value' => $niche['niche_id'], 'label' => $niche['name']],
            array_values($this->niches->all()));
    }
}
