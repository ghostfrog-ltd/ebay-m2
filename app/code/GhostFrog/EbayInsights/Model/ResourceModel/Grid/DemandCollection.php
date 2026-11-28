<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model\ResourceModel\Grid;

use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;

/** Repeat Demand grid rows, highest score first unless the grid asks for another order. */
class DemandCollection extends SearchResult
{
    protected function _renderOrders()
    {
        $this->_orders += ['score' => self::SORT_ORDER_DESC, 'sales_count' => self::SORT_ORDER_DESC];
        return parent::_renderOrders();
    }
}
