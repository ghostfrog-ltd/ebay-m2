<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\ResourceModel\Grid;

use GhostFrog\Youtube\Model\Tables;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;

/** Channels with how many videos we hold and their usual views. */
class ChannelCollection extends SearchResult
{
    protected function _initSelect()
    {
        $db = $this->getConnection();
        $videos = $db->select()->from(['v' => $this->getTable(Tables::VIDEO)], [new Expression('COUNT(*)')])
            ->where('v.channel_id = main_table.channel_id');
        $this->getSelect()->from(['main_table' => $this->getMainTable()], ['*', 'videos' => new Expression("($videos)")]);
        foreach (['long', 'short'] as $format) {
            $this->getSelect()->joinLeft([$format . '_usual' => $this->getTable(Tables::BASELINE)],
                $db->quoteInto("{$format}_usual.channel_id = main_table.channel_id AND {$format}_usual.format = ?", $format),
                [$format . '_median' => 'median_views']);
            $this->addFilterToMap($format . '_median', $format . '_usual.median_views');
        }
        foreach (['channel_id', 'title', 'niche_id', 'subscribers', 'source', 'status', 'last_polled_at'] as $field) {
            $this->addFilterToMap($field, 'main_table.' . $field);
        }
        return $this;
    }
}
