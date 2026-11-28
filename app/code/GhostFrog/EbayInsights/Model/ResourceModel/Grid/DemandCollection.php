<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model\ResourceModel\Grid;

use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;

/**
 * Repeat Demand grid rows, highest score first unless the grid asks for another order. Only rows whose
 * source is enabled in GhostFrog_Ebay's sources, checked when read, so enabling or pausing a source shows
 * at once without a rebuild. Export uses the same collection.
 */
class DemandCollection extends SearchResult
{
    protected function _initSelect()
    {
        parent::_initSelect();
        $this->getSelect()->join(['source' => $this->getTable('ghostfrog_ebay_sources')],
            'source.domain = main_table.category AND source.enabled = 1', []);
        $this->addFilterToMap('id', 'main_table.id');
        $this->addFilterToMap('category', 'main_table.category');
        return $this;
    }

    protected function _renderOrders()
    {
        $this->_orders += ['score' => self::SORT_ORDER_DESC, 'sales_count' => self::SORT_ORDER_DESC];
        return parent::_renderOrders();
    }
}
