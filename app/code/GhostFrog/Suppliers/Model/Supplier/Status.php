<?php

declare(strict_types=1);

namespace GhostFrog\Suppliers\Model\Supplier;

use Magento\Framework\Data\OptionSourceInterface;

class Status implements OptionSourceInterface
{
    public const LABELS = [
        'to_check' => 'To check',
        'worth_trying' => 'Worth trying',
        'used' => 'Used',
        'avoid' => 'Avoid',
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
