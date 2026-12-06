<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\ResourceModel\Opportunities\Grid;

use GhostFrog\Ebay\Model\Comps\FinishingPrice;
use GhostFrog\Ebay\Model\Comps\Pricing;
use GhostFrog\Ebay\Model\Opportunities\ListingUrl;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Data\Collection\Db\FetchStrategyInterface as FetchStrategy;
use Magento\Framework\Data\Collection\EntityFactoryInterface as EntityFactory;
use Magento\Framework\DataObject;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;
use Psr\Log\LoggerInterface as Logger;

/**
 * Bid List: plain auctions ending within a day whose bid is still below the max safe buy. Bid the max safe buy
 * on each; most will be outbid, and the ones that are not are won at the profit target or better.
 */
class BidListCollection extends SearchResult
{
    public const HOURS_AHEAD = 24;

    private ResourceConnection $resourceConnection;

    public function __construct(
        EntityFactory $entityFactory,
        Logger $logger,
        FetchStrategy $fetchStrategy,
        EventManager $eventManager,
        ResourceConnection $resourceConnection,
        $mainTable,
        $resourceModel = null,
        $identifierName = null,
        $connectionName = null
    ) {
        // Set before the parent constructor, which runs _initSelect().
        $this->resourceConnection = $resourceConnection;
        parent::__construct(
            $entityFactory, $logger, $fetchStrategy, $eventManager,
            $mainTable, $resourceModel, $identifierName, $connectionName
        );
    }

    protected function _initSelect()
    {
        parent::_initSelect();
        $this->getSelect()
            ->where("main_table.sale_type = 'auction'")
            ->where('main_table.eligible_until > UTC_TIMESTAMP()')
            ->where('main_table.end_time > UTC_TIMESTAMP()')
            ->where('main_table.end_time <= UTC_TIMESTAMP() + INTERVAL ? HOUR', self::HOURS_AHEAD)
            ->where('main_table.current_price < main_table.max_safe_buy');
        $finish = FinishingPrice::sql($this->resourceConnection, 'main_table', 'current_price');
        $this->getSelect()->columns(['typical_finish' => $finish]);
        $this->addFilterToMap('typical_finish', $finish);
        return $this;
    }

    protected function _renderOrders()
    {
        if ($this->_orders === []) {
            $this->_orders = ['end_time' => self::SORT_ORDER_ASC];
        }
        $this->_orders += ['listing_id' => self::SORT_ORDER_ASC];
        return parent::_renderOrders();
    }

    /**
     * Profit if won at the max bid: the expected profit at the current bid less the extra paid, including the
     * extra Buyer Protection fee, since the resale side does not change with the price paid.
     */
    protected function beforeAddLoadedItem(DataObject $item): DataObject
    {
        $item->setData('ebay_listing_url', ListingUrl::resolve(
            $item->getData('url'),
            (string)$item->getData('external_id')
        ));
        $bid = (float)$item->getData('current_price');
        $max = (float)$item->getData('max_safe_buy');
        $item->setData('profit_if_won', number_format(
            (float)$item->getData('expected_profit') - ($max - $bid)
                - (Pricing::buyerProtection($max) - Pricing::buyerProtection($bid)),
            2,
            '.',
            ''
        ));
        return parent::beforeAddLoadedItem($item);
    }
}
