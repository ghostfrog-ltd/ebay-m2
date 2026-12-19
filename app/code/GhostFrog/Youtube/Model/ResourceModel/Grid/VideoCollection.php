<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\ResourceModel\Grid;

use GhostFrog\Youtube\Model\Tables;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;

/** Videos of active channels with their channel and scores. */
class VideoCollection extends SearchResult
{
    protected const ORDER = 'outlier_score';

    protected function _initSelect()
    {
        $this->getSelect()->from(['main_table' => $this->getMainTable()])
            ->join(['c' => $this->getTable(Tables::CHANNEL)], 'c.channel_id = main_table.channel_id',
                ['niche_id', 'subscribers', 'source', 'channel_title' => 'title'])
            ->join(['s' => $this->getTable(Tables::SCORE)], 's.video_id = main_table.video_id',
                ['outlier_score', 'velocity_48h', 'engagement_rate'])
            ->where('c.status = ?', Tables::ACTIVE)->where('main_table.title IS NOT NULL');
        foreach (['video_id', 'title', 'published_at', 'is_short', 'views'] as $field) {
            $this->addFilterToMap($field, 'main_table.' . $field);
        }
        foreach (['niche_id' => 'niche_id', 'subscribers' => 'subscribers', 'channel_title' => 'title'] as $field => $column) {
            $this->addFilterToMap($field, 'c.' . $column);
        }
        foreach (['outlier_score', 'velocity_48h', 'engagement_rate'] as $field) {
            $this->addFilterToMap($field, 's.' . $field);
        }
        return $this;
    }

    protected function _renderOrders()
    {
        $this->_orders += [static::ORDER => self::SORT_ORDER_DESC];
        return parent::_renderOrders();
    }
}
