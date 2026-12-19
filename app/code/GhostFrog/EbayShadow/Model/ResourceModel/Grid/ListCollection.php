<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\ResourceModel\Grid;

use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;

/** Shadow List: one row per Shadow and auction on its list, with its latest decision and Claude's answer, if any. */
class ListCollection extends SearchResult
{
    protected function _initSelect()
    {
        $decisions = $this->getTable('ghostfrog_ebayshadow_decision');
        $reviews = $this->getTable('ghostfrog_ebayshadow_review');
        $latestReview = $this->getConnection()->select()->from($reviews,
            ['decision_id', 'review_id' => new Expression('MAX(review_id)')])->group('decision_id');
        $blocker = new Expression("COALESCE(main_table.blocker, 'ready')");

        $this->getSelect()->from(['main_table' => $this->getMainTable()], [
            'row_id' => new Expression("CONCAT(main_table.shadow_id, '-', main_table.listing_id)"), 'shadow_id',
            'listing_id', 'external_id', 'title', 'url', 'category', 'model_key', 'condition_grade', 'repair',
            'current_price', 'bids_count', 'end_time', 'price_checked_at', 'comp_count', 'predicted_resale',
            'expected_price', 'max_bid', 'cautious_profit', 'roi_percent', 'blocker' => $blocker, 'added_at',
            'updated_at',
        ])
            ->joinLeft(['w' => $this->getTable('ghostfrog_ebayshadow_shadow')], 'w.shadow_id = main_table.shadow_id',
                [])
            ->joinLeft(['d' => $decisions], 'd.pot_id = w.pot_id AND d.listing_id = main_table.listing_id',
                ['decision' => 'reason'])
            ->joinLeft(['lr' => $latestReview], 'lr.decision_id = d.decision_id', [])
            ->joinLeft(['r' => $reviews], 'r.review_id = lr.review_id', ['verdict', 'claude_max_bid']);
        foreach (['shadow_id', 'listing_id', 'title', 'category', 'model_key', 'condition_grade', 'repair', 'current_price',
            'bids_count', 'end_time', 'price_checked_at', 'comp_count', 'predicted_resale', 'expected_price',
            'max_bid', 'cautious_profit', 'roi_percent', 'added_at', 'updated_at'] as $field) {
            $this->addFilterToMap($field, 'main_table.' . $field);
        }
        $this->addFilterToMap('blocker', $blocker);
        $this->addFilterToMap('decision', 'd.reason');
        $this->addFilterToMap('verdict', 'r.verdict');
        $this->addFilterToMap('claude_max_bid', 'r.claude_max_bid');
        return $this;
    }

    protected function _renderOrders()
    {
        $this->_orders += ['end_time' => self::SORT_ORDER_ASC];
        return parent::_renderOrders();
    }
}
