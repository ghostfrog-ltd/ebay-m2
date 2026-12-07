<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Source;

use GhostFrog\EbayShadow\Model\Review\Reviewer;
use Magento\Framework\Data\OptionSourceInterface;

class ReviewStatus implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => Reviewer::OK, 'label' => __('Answered')],
            ['value' => Reviewer::ERROR, 'label' => __('Error')],
            ['value' => Reviewer::NO_CREDIT, 'label' => __('No credit')],
            ['value' => Reviewer::BAD_KEY, 'label' => __('Key rejected')],
        ];
    }
}
