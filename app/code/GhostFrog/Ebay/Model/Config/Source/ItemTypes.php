<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Config\Source;

use GhostFrog\Ebay\Model\ModelKey\Rules\Fpv;
use GhostFrog\Ebay\Model\ModelKey\Rules\RcCars;
use Magento\Framework\Data\OptionSourceInterface;

/** Every item type a source can give a listing, for the listings grid. */
class ItemTypes implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        $options = [];
        foreach (RcCars::TYPES + Fpv::TYPES as $value => $label) {
            $options[] = ['value' => $value, 'label' => __($label)];
        }
        return $options;
    }
}
