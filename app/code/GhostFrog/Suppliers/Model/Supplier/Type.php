<?php

declare(strict_types=1);

namespace GhostFrog\Suppliers\Model\Supplier;

use Magento\Framework\Data\OptionSourceInterface;

class Type implements OptionSourceInterface
{
    public const LABELS = [
        'returns_pallets' => 'Returns pallets',
        'auction' => 'Auction',
        'wholesale' => 'Wholesale',
        'trade_in' => 'Trade-in or refurb stock',
        'other' => 'Other',
    ];

    public function toOptionArray(): array
    {
        $options = [];
        foreach (self::LABELS as $value => $label) {
            $options[] = ['value' => $value, 'label' => __($label)];
        }
        return $options;
    }
}
