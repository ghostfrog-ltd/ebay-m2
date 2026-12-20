<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\ResourceModel\Grid;

use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;

/** Popular videos, the most watched first unless another order is chosen. */
class PopularCollection extends SearchResult
{
    protected function _renderOrders()
    {
        $this->_orders += ['views' => self::SORT_ORDER_DESC];
        return parent::_renderOrders();
    }
}
