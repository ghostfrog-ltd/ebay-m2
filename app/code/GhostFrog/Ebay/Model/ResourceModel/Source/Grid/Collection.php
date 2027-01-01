<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\ResourceModel\Source\Grid;

use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;

class Collection extends SearchResult
{
    protected function _initSelect()
    {
        $enabled = new Expression('COALESCE(main_table.enabled, 0)');
        $collectOnly = new Expression('COALESCE(main_table.collect_only, 0)');
        $minutes = new Expression('ROUND(main_table.scrape_interval_seconds / 60)');
        $this->getSelect()->from(['main_table' => $this->getMainTable()], [
            'id', 'name', 'domain', 'niche', 'enabled' => $enabled, 'collect_only' => $collectOnly, 'interval_minutes' => $minutes,
            'min_profit', 'min_roi_percent', 'shipping', 'selling_fee_percent', 'max_buy_price', 'min_comps', 'last_scraped_at', 'updated_at_utc',
        ]);
        // A NULL flag means collection skips the source, so filter it as disabled.
        $this->addFilterToMap('enabled', $enabled);
        $this->addFilterToMap('collect_only', $collectOnly);
        $this->addFilterToMap('interval_minutes', $minutes);
        $this->addFilterToMap('id', 'main_table.id');
        return $this;
    }

    protected function _renderOrders()
    {
        $this->_orders += ['id' => self::SORT_ORDER_ASC];
        return parent::_renderOrders();
    }
}
