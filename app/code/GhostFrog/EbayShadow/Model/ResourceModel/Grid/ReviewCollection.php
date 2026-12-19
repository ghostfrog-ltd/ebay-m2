<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\ResourceModel\Grid;

use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;

/**
 * Claude Reviews: Claude's answer for each bid a Shadow wanted to place, and how the buy went. An answer two
 * Shadows used has a row for each; only the one that asked has tokens. A question Live Trading asked first has no
 * Shadow decision, so it is not listed here.
 */
class ReviewCollection extends SearchResult
{
    protected function _initSelect()
    {
        $this->getSelect()->from(['main_table' => $this->getMainTable()], [
            'review_id', 'shadow_id', 'decision_id', 'pot_id', 'listing_id', 'status', 'verdict', 'price_at_review',
            'shadow_max_bid', 'claude_max_bid', 'shadow_resale', 'claude_resale', 'confidence', 'reason',
            'red_flags', 'model', 'input_tokens', 'output_tokens', 'error', 'reviewed_at', 'repair', 'fixable',
            'fault', 'part', 'part_cost', 'repair_days', 'success_chance',
        ])
            ->join(['d' => $this->getTable('ghostfrog_ebayshadow_decision')], 'd.decision_id = main_table.decision_id',
                ['title', 'url', 'external_id', 'category', 'condition_grade'])
            ->joinLeft(['i' => $this->getTable('ghostfrog_ebayshadow_item')], 'i.decision_id = main_table.decision_id',
                ['stage', 'price_paid', 'final_price'])
            ->joinLeft(['s' => $this->getTable('ghostfrog_ebayshadow_sale')],
                "s.item_id = i.item_id AND s.part_key = 'whole'", ['realised_profit']);
        foreach (['review_id', 'shadow_id', 'decision_id', 'pot_id', 'status', 'verdict', 'shadow_max_bid', 'claude_max_bid',
            'shadow_resale', 'claude_resale', 'confidence', 'reason', 'red_flags', 'model', 'reviewed_at', 'repair',
            'fixable', 'fault', 'part', 'part_cost'] as $field) {
            $this->addFilterToMap($field, 'main_table.' . $field);
        }
        foreach (['title', 'category', 'condition_grade'] as $field) {
            $this->addFilterToMap($field, 'd.' . $field);
        }
        $this->addFilterToMap('stage', 'i.stage');
        $this->addFilterToMap('realised_profit', 's.realised_profit');
        return $this;
    }

    protected function _renderOrders()
    {
        $this->_orders += ['review_id' => self::SORT_ORDER_DESC];
        return parent::_renderOrders();
    }
}
