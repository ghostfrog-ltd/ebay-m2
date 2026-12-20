<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\ResourceModel\Grid;

use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Source\ChannelSizes;
use Magento\Framework\Data\Collection\Db\FetchStrategyInterface;
use Magento\Framework\Data\Collection\EntityFactoryInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;
use Psr\Log\LoggerInterface;

/** Popular videos, the most watched first unless another order is chosen. */
class PopularCollection extends SearchResult
{
    public function __construct(
        EntityFactoryInterface $entityFactory,
        LoggerInterface $logger,
        FetchStrategyInterface $fetchStrategy,
        ManagerInterface $eventManager,
        private readonly Config $config,
        $mainTable,
        $resourceModel = null,
        $identifierName = null,
        $connectionName = null
    ) {
        parent::__construct($entityFactory, $logger, $fetchStrategy, $eventManager, $mainTable, $resourceModel,
            $identifierName, $connectionName);
    }

    /** Channel size is not a column of its own. A channel that hides its subscribers is neither big nor small. */
    public function addFieldToFilter($field, $condition = null)
    {
        if ($field !== 'channel_size') {
            return parent::addFieldToFilter($field, $condition);
        }
        $size = is_array($condition) ? reset($condition) : $condition;
        return parent::addFieldToFilter('subscribers',
            [$size === ChannelSizes::SMALL ? 'lteq' : 'gt' => $this->config->maxSubscribers()]);
    }

    protected function _renderOrders()
    {
        $this->_orders += ['views' => self::SORT_ORDER_DESC];
        return parent::_renderOrders();
    }
}
