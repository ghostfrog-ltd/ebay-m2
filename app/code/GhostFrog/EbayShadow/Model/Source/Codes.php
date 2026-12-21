<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

/** Fixed code lists for grid filters, chosen by the "type" constructor argument in di.xml. */
class Codes implements OptionSourceInterface
{
    private const CODES = [
        'outcome' => ['bought', 'skipped'],
        'reason' => [
            'bought', 'no_cash', 'below_profit', 'below_roi', 'low_confidence', 'few_comparables', 'category_cap',
            'item_cap', 'stale_price', 'already_held', 'review_needed', 'extraction_pending', 'extracted_risk',
            'faulty_excluded', 'category_disabled', 'claude_skip', 'claude_price', 'claude_no_answer', 'claude_not_fixable', 'claude_limit', 'not_the_item',
            'details_pending',
        ],
        'stage' => [
            'bidding', 'lost', 'void', 'inbound', 'received', 'listed', 'outbound', 'paid_out', 'banked', 'written_off',
        ],
        'method' => ['forward', 'markdown', 'write_off'],
        'grade' => ['A', 'B', 'C', 'F'],
        // What stops shadow bidding on a Shadow List item now; "ready" when nothing does.
        'blocker' => [
            'ready', 'details_pending', 'awaiting_price_check', 'stale_price', 'low_confidence', 'review_needed', 'extraction_pending', 'extracted_risk',
            'below_profit', 'below_roi', 'item_cap', 'few_comparables',
        ],
    ];

    public function __construct(private readonly string $type = 'reason')
    {
    }

    public function toOptionArray(): array
    {
        return array_map(static fn(string $code): array => ['value' => $code, 'label' => $code],
            self::CODES[$this->type] ?? []);
    }
}
